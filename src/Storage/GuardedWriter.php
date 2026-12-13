<?php

declare(strict_types=1);

namespace FlyingTarrask\GameWorldSettings\Storage;

use FlyingTarrask\GameWorldSettings\Backup\BackupService;
use FlyingTarrask\GameWorldSettings\Exception\SchemaException;
use FlyingTarrask\GameWorldSettings\Runtime\ServerRuntime;
use FlyingTarrask\GameWorldSettings\Schema\StorageTarget;
use FlyingTarrask\GameWorldSettings\Support\OfflineGuard;
use FlyingTarrask\GameWorldSettings\Support\PathGuard;
use FlyingTarrask\GameWorldSettings\Support\PermissionChecker;
use Throwable;

/**
 * Re-checks that the server is still stopped before creating a backup and again
 * immediately before the write. A failed second check deletes the backup it just created.
 */
final class GuardedWriter
{
    public function __construct(
        private readonly RemoteFileStore $files,
        private readonly BackupService $backups,
    ) {
    }

    /** @param callable(): ServerRuntime $recheck */
    public function commit(
        StorageTarget $storage,
        StorageSnapshot $snapshot,
        string $rendered,
        callable $recheck,
        callable $write,
        bool $force = false,
    ): void {
        if (!$force && $snapshot->existed && $rendered === $snapshot->raw) {
            return;
        }

        $this->assertWritable($storage, $this->runtime($recheck));

        $backup = null;
        if ($snapshot->existed && $storage->backupEnabled && $snapshot->raw !== '') {
            $backup = $this->backups->create($storage, $snapshot->path, $snapshot->raw);
        }

        try {
            $this->assertWritable($storage, $this->runtime($recheck));
        } catch (Throwable $exception) {
            if ($backup !== null) {
                $this->backups->delete($storage, $snapshot->path, $backup);
            }

            throw $exception;
        }

        if (!$snapshot->existed) {
            $this->ensureParents($snapshot->path);
        }

        $write();

        if ($storage->backupEnabled && $snapshot->existed) {
            $this->backups->rotate($storage, $snapshot->path);
        }
    }

    /** @param callable(): ServerRuntime $recheck */
    private function runtime(callable $recheck): ServerRuntime
    {
        $runtime = $recheck();
        if (!$runtime instanceof ServerRuntime) {
            throw new SchemaException('Status re-check did not return a server runtime.');
        }

        return $runtime;
    }

    private function assertWritable(StorageTarget $storage, ServerRuntime $runtime): void
    {
        PermissionChecker::assert($storage->writePermissions, $runtime->granted);

        if ($storage->requiresOffline) {
            OfflineGuard::assert($runtime->status, $runtime->inConflict);
        }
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
