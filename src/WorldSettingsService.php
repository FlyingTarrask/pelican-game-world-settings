<?php

declare(strict_types=1);

namespace FlyingTarrask\GameWorldSettings;

use FlyingTarrask\GameWorldSettings\Backup\BackupService;
use FlyingTarrask\GameWorldSettings\Env\ManagedByEnvResolver;
use FlyingTarrask\GameWorldSettings\Exception\IniParseException;
use FlyingTarrask\GameWorldSettings\Exception\SchemaException;
use FlyingTarrask\GameWorldSettings\Runtime\LoadedWorldSettings;
use FlyingTarrask\GameWorldSettings\Runtime\ServerRuntime;
use FlyingTarrask\GameWorldSettings\Schema\ConstraintChecker;
use FlyingTarrask\GameWorldSettings\Schema\Field;
use FlyingTarrask\GameWorldSettings\Schema\GameSchema;
use FlyingTarrask\GameWorldSettings\Schema\StorageTarget;
use FlyingTarrask\GameWorldSettings\Schema\ValueComparer;
use FlyingTarrask\GameWorldSettings\Storage\PalworldCodec;
use FlyingTarrask\GameWorldSettings\Storage\PalworldIniParser;
use FlyingTarrask\GameWorldSettings\Storage\RemoteFileStore;
use FlyingTarrask\GameWorldSettings\Storage\StorageAdapterFactory;
use FlyingTarrask\GameWorldSettings\Storage\StorageSnapshot;
use FlyingTarrask\GameWorldSettings\Support\OfflineGuard;
use FlyingTarrask\GameWorldSettings\Support\PathGuard;

final class WorldSettingsService
{
    public function __construct(
        private readonly RemoteFileStore $files,
        private readonly BackupService $backups,
        private readonly bool $strict = false,
        private readonly StorageAdapterFactory $adapters = new StorageAdapterFactory(),
        private readonly ManagedByEnvResolver $env = new ManagedByEnvResolver(),
        private readonly PalworldIniParser $parser = new PalworldIniParser(),
    ) {
    }

    /**
     * @param array<string, string|null> $env
     * @param list<string> $granted
     */
    public function load(GameSchema $schema, array $env, array $granted, string $locale): LoadedWorldSettings
    {
        $snapshots = $this->readSnapshots($schema, $granted);
        $values = [];
        $locked = [];
        $notices = [];
        $path = '';
        $existed = false;

        foreach ($schema->fields() as $field) {
            $snapshot = $snapshots[$field->storageId] ?? null;
            if ($snapshot === null || $field->key === null) {
                $values[$field->id] = $field->default;
                continue;
            }

            $path = $snapshot->path;
            $existed = $existed || $snapshot->existed;
            $values[$field->id] = $this->logicalValue($field, $snapshot);

            $notice = $this->env->notice($field, $env, $locale);
            if ($notice !== null) {
                $notices[$field->id] = $notice;
            }

            if ($this->env->lockingVariable($field, $env) !== null) {
                $locked[] = $field->id;
            }
        }

        return new LoadedWorldSettings($values, $locked, $notices, $path, $existed);
    }

    /**
     * Writes every storage target. The offline/conflict check inside $recheck runs
     * immediately before putContent, after the backup has been stored.
     *
     * @param array<string, mixed> $submitted field id => value
     * @param callable(): ServerRuntime $recheck
     */
    public function save(GameSchema $schema, array $submitted, ServerRuntime $runtime, callable $recheck): void
    {
        foreach ($schema->storage as $storage) {
            $this->assertWritable($storage, $runtime);
            $snapshot = $this->adapters->make($storage)->read($this->files);
            [$logical, $codecs, $lockedKeys] = $this->changes($schema, $storage, $snapshot, $submitted, $runtime);
            $rendered = $this->adapters->make($storage)->render($snapshot, $logical, $codecs, $lockedKeys, $this->strict);

            if ($snapshot->existed) {
                $this->backups->create($storage, $snapshot->path, $snapshot->raw);
            }

            $fresh = $recheck();
            $this->assertWritable($storage, $fresh);

            if (!$snapshot->existed) {
                $this->ensureParents($snapshot->path);
            }

            $this->files->putContent($snapshot->path, $rendered);
            $this->backups->rotate($storage, $snapshot->path);
        }
    }

    /** @return list<string> */
    public function listBackups(GameSchema $schema, array $granted): array
    {
        $storage = $this->primary($schema);
        \FlyingTarrask\GameWorldSettings\Support\PermissionChecker::assert($storage->readPermissions, $granted);
        $snapshot = $this->adapters->make($storage)->read($this->files);

        return $this->backups->list($storage, $snapshot->path);
    }

    /** @param callable(): ServerRuntime $recheck */
    public function restore(GameSchema $schema, string $backupName, ServerRuntime $runtime, callable $recheck): void
    {
        $storage = $this->primary($schema);
        $this->assertWritable($storage, $runtime);
        $snapshot = $this->adapters->make($storage)->read($this->files);
        $contents = $this->backups->read($storage, $snapshot->path, $backupName);
        $this->parser->parse($contents, $storage->section, $storage->wrapper, $this->strict);

        if ($snapshot->existed) {
            $this->backups->create($storage, $snapshot->path, $snapshot->raw);
        }

        $fresh = $recheck();
        $this->assertWritable($storage, $fresh);

        if (!$snapshot->existed) {
            $this->ensureParents($snapshot->path);
        }

        $this->files->putContent($snapshot->path, $contents);
        $this->backups->rotate($storage, $snapshot->path);
    }

    /** @param list<string> $granted
     *  @return array<string, StorageSnapshot>
     */
    private function readSnapshots(GameSchema $schema, array $granted): array
    {
        $snapshots = [];

        foreach ($schema->storage as $storage) {
            \FlyingTarrask\GameWorldSettings\Support\PermissionChecker::assert($storage->readPermissions, $granted);
            $snapshots[$storage->id] = $this->adapters->make($storage)->read($this->files);
        }

        return $snapshots;
    }

    private function logicalValue(Field $field, StorageSnapshot $snapshot): mixed
    {
        if ($field->key === null || !$snapshot->document->has($field->key)) {
            return $field->default;
        }

        try {
            return PalworldCodec::decode($field->codec, (string) $snapshot->document->rawFor($field->key));
        } catch (IniParseException $exception) {
            if ($this->strict) {
                throw $exception;
            }

            return $snapshot->document->rawFor($field->key);
        }
    }

    /**
     * @param array<string, mixed> $submitted
     * @return array{0: array<string, mixed>, 1: array<string, string>, 2: list<string>}
     */
    private function changes(
        GameSchema $schema,
        StorageTarget $storage,
        StorageSnapshot $snapshot,
        array $submitted,
        ServerRuntime $runtime,
    ): array {
        $logical = [];
        $codecs = [];
        $locked = [];

        foreach ($schema->fields() as $field) {
            if ($field->storageId !== $storage->id || $field->key === null) {
                continue;
            }

            $codecs[$field->key] = $field->codec;

            if ($this->env->lockingVariable($field, $runtime->env) !== null) {
                $locked[] = $field->key;
                continue;
            }

            if (!array_key_exists($field->id, $submitted)) {
                continue;
            }

            $value = $submitted[$field->id];
            ConstraintChecker::assert($field, $value);

            if (!$snapshot->document->has($field->key) && ValueComparer::same($value, $field->default)) {
                continue;
            }

            $logical[$field->key] = $value;
        }

        return [$logical, $codecs, $locked];
    }

    private function assertWritable(StorageTarget $storage, ServerRuntime $runtime): void
    {
        \FlyingTarrask\GameWorldSettings\Support\PermissionChecker::assert($storage->writePermissions, $runtime->granted);

        if ($storage->requiresOffline) {
            OfflineGuard::assert($runtime->status, $runtime->inConflict);
        }
    }

    private function primary(GameSchema $schema): StorageTarget
    {
        $storage = $schema->storage[0] ?? null;
        if ($storage === null) {
            throw new SchemaException('Schema '.$schema->id.' has no storage target.');
        }

        return $storage;
    }

    private function ensureParents(string $path): void
    {
        $path = PathGuard::assertRelative($path);
        $directory = dirname($path);
        if ($directory === '.' || $directory === '') {
            return;
        }

        $parent = '';
        foreach (explode('/', $directory) as $part) {
            $this->files->createDirectory($part, $parent === '' ? '/' : $parent);
            $parent = $parent === '' ? $part : $parent.'/'.$part;
        }
    }
}
