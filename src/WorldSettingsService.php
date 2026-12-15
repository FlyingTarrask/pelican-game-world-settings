<?php

declare(strict_types=1);

namespace FlyingTarrask\GameWorldSettings;

use FlyingTarrask\GameWorldSettings\Backup\BackupService;
use FlyingTarrask\GameWorldSettings\Env\ManagedByEnvResolver;
use FlyingTarrask\GameWorldSettings\Form\SliderScale;
use FlyingTarrask\GameWorldSettings\Exception\IniParseException;
use FlyingTarrask\GameWorldSettings\Exception\SchemaException;
use FlyingTarrask\GameWorldSettings\Runtime\LoadedWorldSettings;
use FlyingTarrask\GameWorldSettings\Runtime\SaveOutcome;
use FlyingTarrask\GameWorldSettings\Runtime\ServerRuntime;
use FlyingTarrask\GameWorldSettings\Schema\ConstraintChecker;
use FlyingTarrask\GameWorldSettings\Schema\Field;
use FlyingTarrask\GameWorldSettings\Schema\GameSchema;
use FlyingTarrask\GameWorldSettings\Schema\StorageTarget;
use FlyingTarrask\GameWorldSettings\Schema\ValueComparer;
use FlyingTarrask\GameWorldSettings\Storage\GuardedWriter;
use FlyingTarrask\GameWorldSettings\Storage\MapDocument;
use FlyingTarrask\GameWorldSettings\Storage\PalworldIniParser;
use FlyingTarrask\GameWorldSettings\Storage\RemoteFileStore;
use FlyingTarrask\GameWorldSettings\Storage\ServerVariableGateway;
use FlyingTarrask\GameWorldSettings\Storage\StorageAdapter;
use FlyingTarrask\GameWorldSettings\Storage\StorageAdapterFactory;
use FlyingTarrask\GameWorldSettings\Storage\StorageSnapshot;
use FlyingTarrask\GameWorldSettings\Support\OfflineGuard;
use FlyingTarrask\GameWorldSettings\Support\PathGuard;
use FlyingTarrask\GameWorldSettings\Support\PermissionChecker;
use FlyingTarrask\GameWorldSettings\Support\ServerAccess;

final class WorldSettingsService
{
    public function __construct(
        private readonly RemoteFileStore $files,
        private readonly BackupService $backups,
        private readonly bool $strict = false,
        private readonly ?ServerVariableGateway $variables = null,
        private readonly ?StorageAdapterFactory $adapters = null,
        private readonly ManagedByEnvResolver $env = new ManagedByEnvResolver(),
        private readonly PalworldIniParser $parser = new PalworldIniParser(),
    ) {
    }

    private function adapters(): StorageAdapterFactory
    {
        return $this->adapters ?? new StorageAdapterFactory($this->variables);
    }

    private function writer(): GuardedWriter
    {
        return new GuardedWriter($this->files, $this->backups);
    }

    /**
     * @param array<string, string|null> $env
     * @param list<string> $granted
     */
    public function load(GameSchema $schema, array $env, array $granted, string $locale): LoadedWorldSettings
    {
        $snapshots = $this->readSnapshots($schema, $granted);
        $features = $this->activeFeatures($schema, $snapshots);
        $values = [];
        $locked = [];
        $notices = [];
        $path = '';
        $existed = false;
        $missingVariables = [];
        $permissionDenied = [];

        foreach ($schema->fields() as $field) {
            $key = $field->storageKey();
            $snapshot = $snapshots[$field->storageId] ?? null;
            if ($snapshot === null || $key === null) {
                $values[$field->id] = $field->default;
                continue;
            }

            $path = $snapshot->path;
            $existed = $existed || $snapshot->existed;
            $values[$field->id] = $this->logicalValue($schema, $field, $snapshot);

            $notice = $this->env->notice($field, $env, $locale);
            if ($snapshot->readOnlyReason !== null) {
                $notice = $this->storageNotice($snapshot->readOnlyReason, $locale);
                if (str_starts_with($snapshot->readOnlyReason, 'missing:')) {
                    $missingVariables[] = substr($snapshot->readOnlyReason, 8);
                }
                if (str_starts_with($snapshot->readOnlyReason, 'permission:')) {
                    $permissionDenied[] = $field->id;
                }
            }
            if ($notice !== null) {
                $notices[$field->id] = $notice;
            }

            if ($snapshot->readOnlyReason !== null || $this->env->lockingVariable($field, $env) !== null) {
                $locked[] = $field->id;
            }
        }

        $missingVariables = array_values(array_unique($missingVariables));
        $serverVariables = array_values(array_filter(
            $schema->storage,
            static fn (StorageTarget $storage): bool => $storage->adapter === 'server_variable',
        ));

        return new LoadedWorldSettings(
            $values,
            $locked,
            $notices,
            $path,
            $existed,
            $features,
            $missingVariables,
            $serverVariables !== [] && count($missingVariables) === count($serverVariables),
            array_values(array_unique($permissionDenied)),
        );
    }

    /**
     * Writes every storage target. The offline/conflict check inside $recheck runs
     * immediately before putContent, after the backup has been stored.
     *
     * @param array<string, mixed> $submitted field id => value
     * @param callable(): ServerRuntime $recheck
     */
    public function save(GameSchema $schema, array $submitted, ServerRuntime $runtime, callable $recheck): SaveOutcome
    {
        $missing = [];
        $wrote = false;
        $storageCount = count($schema->storage);

        foreach ($schema->storage as $storage) {
            $this->assertWritable($storage, $runtime);
            $adapter = $this->adapters()->make($storage);
            $snapshot = $adapter->read($this->files);
            if ($snapshot->readOnlyReason !== null) {
                if (str_starts_with($snapshot->readOnlyReason, 'missing:')) {
                    $missing[] = substr($snapshot->readOnlyReason, 8);
                }
                continue;
            }

            [$logical, $codecs, $lockedKeys] = $this->changes($schema, $storage, $snapshot, $submitted, $runtime);
            $rendered = $adapter->render($snapshot, $logical, $codecs, $lockedKeys, $this->strict);
            if ($snapshot->existed && $rendered === $snapshot->raw) {
                continue;
            }

            $this->writer()->commit(
                $storage,
                $snapshot,
                $rendered,
                $recheck,
                fn () => $adapter->write($this->files, $snapshot, $rendered),
            );
            $wrote = true;
        }

        $missing = array_values(array_unique($missing));

        return new SaveOutcome(
            $wrote,
            $missing,
            $storageCount > 0 && count($missing) === $storageCount && !$wrote,
        );
    }

    /** @return list<string> */
    public function listBackups(GameSchema $schema, array $granted): array
    {
        $names = [];
        foreach ($schema->storage as $storage) {
            if (PermissionChecker::missing($storage->readPermissions, $granted) !== []) {
                continue;
            }
            $snapshot = $this->adapters()->make($storage)->read($this->files);
            foreach ($this->backups->list($storage, $snapshot->path) as $name) {
                $names[$name] = true;
            }
        }

        $list = array_keys($names);
        rsort($list);

        return $list;
    }

    /** @param callable(): ServerRuntime $recheck */
    public function restore(GameSchema $schema, string $backupName, ServerRuntime $runtime, callable $recheck): void
    {
        $storage = $this->storageForBackup($schema, $backupName);
        $this->assertWritable($storage, $runtime);
        $adapter = $this->adapters()->make($storage);
        $snapshot = $adapter->read($this->files);
        $contents = $this->backups->read($storage, $snapshot->path, $backupName);
        if ($storage->adapter === 'palworld_ini') {
            $this->parser->parse($contents, $storage->section, $storage->wrapper, $this->strict);
        }

        $this->writer()->commit(
            $storage,
            $snapshot,
            $contents,
            $recheck,
            fn () => $adapter->write($this->files, $snapshot, $contents),
            force: true,
        );
    }

    /** @param list<string> $granted
     *  @return array<string, StorageSnapshot>
     */
    private function readSnapshots(GameSchema $schema, array $granted): array
    {
        $snapshots = [];

        foreach ($schema->storage as $storage) {
            $missing = PermissionChecker::missing($storage->readPermissions, $granted);
            if ($missing !== []) {
                $snapshots[$storage->id] = new StorageSnapshot(
                    $storage->path !== '' ? $storage->path : $storage->id,
                    false,
                    '',
                    new MapDocument([]),
                    'permission:'.implode(', ', $missing),
                );
                continue;
            }

            $snapshots[$storage->id] = $this->adapters()->make($storage)->read($this->files);
        }

        return $snapshots;
    }

    private function logicalValue(GameSchema $schema, Field $field, StorageSnapshot $snapshot): mixed
    {
        $key = $field->storageKey();
        if ($key === null || !$snapshot->document->has($key)) {
            return $field->default;
        }

        try {
            $storage = $schema->storage($field->storageId);
            if ($storage === null) {
                return $field->default;
            }

            return $this->adapters()->make($storage)->decode($snapshot, $key, $field->codec);
        } catch (IniParseException $exception) {
            if ($this->strict) {
                throw $exception;
            }

            return $snapshot->document->rawFor($key);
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
            $key = $field->storageKey();
            if ($field->storageId !== $storage->id || $key === null) {
                continue;
            }

            $codecs[$key] = $field->codec;

            if ($this->env->lockingVariable($field, $runtime->env) !== null) {
                $locked[] = $key;
                continue;
            }

            if (!array_key_exists($field->id, $submitted)) {
                continue;
            }

            $value = $submitted[$field->id];
            if ($field->type === 'slider' && is_array($field->constraints['scale'] ?? null) && is_numeric($value) && !is_bool($value)) {
                $value = SliderScale::snap(
                    (float) $value,
                    $field->constraints['scale'],
                    isset($field->constraints['step']) ? (float) $field->constraints['step'] : null,
                    isset($field->constraints['precision']) ? (int) $field->constraints['precision'] : null,
                );
            }
            ConstraintChecker::assert($field, $value);

            if (!$snapshot->document->has($key) && ValueComparer::same($value, $field->default)) {
                continue;
            }

            $logical[$key] = $value;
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

    private function storageForBackup(GameSchema $schema, string $backupName): StorageTarget
    {
        foreach ($schema->storage as $storage) {
            $snapshot = $this->adapters()->make($storage)->read($this->files);
            $basename = basename(PathGuard::assertRelative($snapshot->path));
            if (\FlyingTarrask\GameWorldSettings\Backup\BackupNames::belongs($basename, $backupName)) {
                return $storage;
            }
        }

        throw new \FlyingTarrask\GameWorldSettings\Exception\PathTraversalException('Rejected backup name.');
    }

    /**
     * @param array<string, StorageSnapshot> $snapshots
     * @return array<string, bool>
     */
    private function activeFeatures(GameSchema $schema, array $snapshots): array
    {
        $active = [];

        foreach ($schema->features as $feature) {
            $id = (string) ($feature['id'] ?? '');
            $detect = is_array($feature['detect'] ?? null) ? $feature['detect'] : [];
            $present = $detect['propertyPresent'] ?? null;
            if ($id === '' || !is_array($present)) {
                continue;
            }

            $storageId = (string) ($present['storage'] ?? '');
            $key = (string) ($present['key'] ?? '');
            $snapshot = $snapshots[$storageId] ?? null;
            if ($snapshot !== null && $key !== '' && $snapshot->document->has($key)) {
                $active[$id] = true;
            }
        }

        return $active;
    }

    private function storageNotice(string $reason, string $locale): string
    {
        $portuguese = str_starts_with($locale, 'pt');
        if (str_starts_with($reason, 'permission:')) {
            $missing = array_values(array_filter(array_map(trim(...), explode(',', substr($reason, 11)))));

            return ServerAccess::message('permission_read_denied', $missing, $locale);
        }

        if (str_starts_with($reason, 'missing:')) {
            $name = substr($reason, 8);

            return $portuguese
                ? 'A variável '.$name.' não está configurada neste servidor. Adicione essa variável ao egg para editar o campo. Esta página não altera o comando de startup.'
                : 'The '.$name.' variable is not configured on this server. Add that egg variable to edit this field. This page does not change the startup command.';
        }

        if (str_starts_with($reason, 'locked:')) {
            $name = substr($reason, 7);

            return $portuguese
                ? 'A variável '.$name.' não pode ser editada por este usuário.'
                : 'The '.$name.' variable is not editable for this user.';
        }

        return $reason;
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
