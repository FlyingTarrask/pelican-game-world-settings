<?php

declare(strict_types=1);

namespace FlyingTarrask\GameWorldSettings\Storage;

use FlyingTarrask\GameWorldSettings\Schema\StorageTarget;
use FlyingTarrask\GameWorldSettings\Support\PathGuard;

final class XmlPropertiesAdapter implements StorageAdapter
{
    public function __construct(
        private readonly StorageTarget $storage,
        private readonly XmlPropertyEditor $editor = new XmlPropertyEditor(),
    ) {
    }

    public function read(RemoteFileStore $files): StorageSnapshot
    {
        $path = $this->path();
        if (!$files->exists($path)) {
            return new StorageSnapshot($path, false, '', new MapDocument([]));
        }

        $raw = $files->getContent($path);

        return new StorageSnapshot($path, trim($raw) !== '', $raw, new MapDocument($this->editor->values(
            $raw,
            $this->storage->configString('element', 'property'),
            $this->storage->configString('nameAttribute', 'name'),
            $this->storage->configString('valueAttribute', 'value'),
        )));
    }

    public function render(
        StorageSnapshot $snapshot,
        array $logicalByKey,
        array $codecsByKey,
        array $lockedKeys,
        bool $strict,
    ): string {
        $updates = [];
        foreach ($logicalByKey as $key => $value) {
            $updates[(string) $key] = is_bool($value) ? ($value ? 'true' : 'false') : (string) $value;
        }

        return $this->editor->replace(
            $snapshot->raw,
            $updates,
            $lockedKeys,
            $this->storage->configString('element', 'property'),
            $this->storage->configString('nameAttribute', 'name'),
            $this->storage->configString('valueAttribute', 'value'),
        );
    }

    public function decode(StorageSnapshot $snapshot, string $key, string $codec): mixed
    {
        return $snapshot->document->rawFor($key);
    }

    public function write(RemoteFileStore $files, StorageSnapshot $snapshot, string $rendered): void
    {
        $files->putContent($snapshot->path, $rendered);
    }

    private function path(): string
    {
        $path = $this->storage->path !== '' ? $this->storage->path : $this->storage->configString('path');

        return PathGuard::assertRelative($path);
    }
}
