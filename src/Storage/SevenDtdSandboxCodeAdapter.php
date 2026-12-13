<?php

declare(strict_types=1);

namespace FlyingTarrask\GameWorldSettings\Storage;

use FlyingTarrask\GameWorldSettings\Schema\StorageTarget;
use FlyingTarrask\GameWorldSettings\Support\PathGuard;

final class SevenDtdSandboxCodeAdapter implements StorageAdapter
{
    private ?SevenDtdSandboxCodec $codec = null;

    public function __construct(
        private readonly StorageTarget $storage,
        private readonly XmlPropertyEditor $editor = new XmlPropertyEditor(),
    ) {
    }

    public function read(RemoteFileStore $files): StorageSnapshot
    {
        $path = PathGuard::assertRelative($this->storage->path !== '' ? $this->storage->path : $this->storage->configString('path'));
        if (!$files->exists($path)) {
            return new StorageSnapshot($path, false, '', new MapDocument([]));
        }

        $raw = $files->getContent($path);
        $values = $this->editor->values($raw);
        $property = $this->property();
        $entries = [];
        if (array_key_exists($property, $values)) {
            $entries = $this->codec()->values($values[$property]);
            $entries[$property] = $values[$property];
        }

        return new StorageSnapshot($path, trim($raw) !== '', $raw, new MapDocument($entries));
    }

    public function render(
        StorageSnapshot $snapshot,
        array $logicalByKey,
        array $codecsByKey,
        array $lockedKeys,
        bool $strict,
    ): string {
        $property = $this->property();
        $current = $this->editor->values($snapshot->raw)[$property] ?? '';
        $updates = [];
        foreach ($logicalByKey as $key => $value) {
            if ((string) $key === $property) {
                continue;
            }

            $updates[(string) $key] = is_bool($value) ? ($value ? 'True' : 'False') : (string) $value;
        }

        $preserve = ($this->storage->config['preserveUnknownBlocks'] ?? true) !== false;
        $code = $this->codec()->encode($current, $updates, $lockedKeys, $preserve);

        return $this->editor->replace($snapshot->raw, [$property => $code], [], 'property', 'name', 'value');
    }

    public function decode(StorageSnapshot $snapshot, string $key, string $codec): mixed
    {
        return $snapshot->document->rawFor($key);
    }

    public function write(RemoteFileStore $files, StorageSnapshot $snapshot, string $rendered): void
    {
        $files->putContent($snapshot->path, $rendered);
    }

    private function property(): string
    {
        $name = $this->storage->configString('sandboxProperty', 'SandboxCode');

        return $name !== '' ? $name : 'SandboxCode';
    }

    private function codec(): SevenDtdSandboxCodec
    {
        return $this->codec ??= SevenDtdSandboxCodec::fromCatalog($this->storage->configString('optionsCatalog'));
    }
}
