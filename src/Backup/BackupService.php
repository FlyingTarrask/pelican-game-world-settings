<?php

declare(strict_types=1);

namespace FlyingTarrask\GameWorldSettings\Backup;

use DateTimeImmutable;
use DateTimeZone;
use FlyingTarrask\GameWorldSettings\Exception\FileMissingException;
use FlyingTarrask\GameWorldSettings\Exception\PathTraversalException;
use FlyingTarrask\GameWorldSettings\Schema\StorageTarget;
use FlyingTarrask\GameWorldSettings\Storage\RemoteFileStore;
use FlyingTarrask\GameWorldSettings\Support\PathGuard;

final class BackupService
{
    /** @param null|callable(): DateTimeImmutable $clock */
    public function __construct(
        private readonly RemoteFileStore $files,
        private readonly mixed $clock = null,
    ) {
    }

    public function create(StorageTarget $storage, string $sourcePath, string $contents): ?string
    {
        if (!$storage->backupEnabled) {
            return null;
        }

        $directory = PathGuard::assertRelative($storage->backupDirectory);
        $basename = basename(PathGuard::assertRelative($sourcePath));
        $this->ensureDirectory($directory);
        $name = BackupNames::allocate($basename, $this->now(), $this->names($directory));
        $this->files->putContent($directory.'/'.$name, $contents);

        return $name;
    }

    public function rotate(StorageTarget $storage, string $sourcePath): void
    {
        if (!$storage->backupEnabled) {
            return;
        }

        $directory = PathGuard::assertRelative($storage->backupDirectory);
        $basename = basename(PathGuard::assertRelative($sourcePath));

        foreach (BackupNames::expired($basename, $this->names($directory), $storage->maxKeep) as $name) {
            $this->files->deleteFiles($directory, [$name]);
        }
    }

    /** @return list<string> newest first */
    public function list(StorageTarget $storage, string $sourcePath): array
    {
        $directory = PathGuard::assertRelative($storage->backupDirectory);
        $basename = basename(PathGuard::assertRelative($sourcePath));

        return BackupNames::matching($basename, $this->names($directory));
    }

    public function delete(StorageTarget $storage, string $sourcePath, string $backupName): void
    {
        $directory = PathGuard::assertRelative($storage->backupDirectory);
        $basename = basename(PathGuard::assertRelative($sourcePath));

        if (!BackupNames::belongs($basename, $backupName)) {
            throw new PathTraversalException('Rejected backup name.');
        }

        $this->files->deleteFiles($directory, [$backupName]);
    }

    public function read(StorageTarget $storage, string $sourcePath, string $backupName): string
    {
        $directory = PathGuard::assertRelative($storage->backupDirectory);
        $basename = basename(PathGuard::assertRelative($sourcePath));

        if (!BackupNames::belongs($basename, $backupName)) {
            throw new PathTraversalException('Rejected backup name.');
        }

        return $this->files->getContent($directory.'/'.$backupName);
    }

    private function ensureDirectory(string $directory): void
    {
        $parent = '';

        foreach (explode('/', $directory) as $part) {
            $this->files->createDirectory($part, $parent === '' ? '/' : $parent);
            $parent = $parent === '' ? $part : $parent.'/'.$part;
        }
    }

    /** @return list<string> */
    private function names(string $directory): array
    {
        try {
            $rows = $this->files->listDirectory($directory);
        } catch (FileMissingException) {
            return [];
        }

        $names = [];

        foreach ($rows as $row) {
            if ($row['is_file'] ?? true) {
                $names[] = $row['name'];
            }
        }

        return $names;
    }

    private function now(): DateTimeImmutable
    {
        if (is_callable($this->clock)) {
            $value = ($this->clock)();
            if ($value instanceof DateTimeImmutable) {
                return $value;
            }
        }

        return new DateTimeImmutable('now', new DateTimeZone('UTC'));
    }
}
