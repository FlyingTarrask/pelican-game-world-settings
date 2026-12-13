<?php

declare(strict_types=1);

namespace FlyingTarrask\GameWorldSettings\Storage;

interface StorageAdapter
{
    public function read(RemoteFileStore $files): StorageSnapshot;

    /**
     * @param array<string, mixed> $logicalByKey ini key => logical value to write
     * @param array<string, string> $codecsByKey
     * @param list<string> $lockedKeys ini keys that must keep their current raw text
     */
    public function render(
        StorageSnapshot $snapshot,
        array $logicalByKey,
        array $codecsByKey,
        array $lockedKeys,
        bool $strict,
    ): string;

    public function decode(StorageSnapshot $snapshot, string $key, string $codec): mixed;

    public function write(RemoteFileStore $files, StorageSnapshot $snapshot, string $rendered): void;
}
