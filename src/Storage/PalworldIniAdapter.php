<?php

declare(strict_types=1);

namespace FlyingTarrask\GameWorldSettings\Storage;

use FlyingTarrask\GameWorldSettings\Exception\IniParseException;
use FlyingTarrask\GameWorldSettings\Exception\SchemaException;
use FlyingTarrask\GameWorldSettings\Schema\StorageTarget;
use FlyingTarrask\GameWorldSettings\Schema\ValueComparer;
use FlyingTarrask\GameWorldSettings\Support\PathGuard;

final class PalworldIniAdapter implements StorageAdapter
{
    public function __construct(
        private readonly StorageTarget $storage,
        private readonly PalworldIniParser $parser = new PalworldIniParser(),
    ) {
        if ($this->storage->adapter !== 'palworld_ini') {
            throw new SchemaException('PalworldIniAdapter cannot read adapter '.$this->storage->adapter.'.');
        }
    }

    public function read(RemoteFileStore $files): StorageSnapshot
    {
        $candidates = array_merge([$this->storage->path], $this->storage->fallbackPaths);

        foreach ($candidates as $candidate) {
            $path = PathGuard::assertRelative($candidate);
            if (!$files->exists($path)) {
                continue;
            }

            $raw = $files->getContent($path);
            $document = $this->parser->parse($raw, $this->storage->section, $this->storage->wrapper, false);

            return new StorageSnapshot($path, trim($raw) !== '', $raw, $document);
        }

        $primary = PathGuard::assertRelative($this->storage->path);

        return new StorageSnapshot(
            $primary,
            false,
            '',
            PalworldIniDocument::empty($this->storage->section, $this->storage->wrapper),
        );
    }

    public function render(
        StorageSnapshot $snapshot,
        array $logicalByKey,
        array $codecsByKey,
        array $lockedKeys,
        bool $strict,
    ): string {
        $document = $snapshot->document;
        $updates = [];

        foreach ($logicalByKey as $key => $value) {
            if (in_array($key, $lockedKeys, true)) {
                continue;
            }

            $codec = $codecsByKey[$key] ?? 'auto';

            if ($document->has($key)) {
                $current = (string) $document->rawFor($key);

                try {
                    $decoded = PalworldCodec::decode($codec, $current);
                } catch (IniParseException $exception) {
                    if ($strict) {
                        throw $exception;
                    }

                    $decoded = $current;
                }

                if (ValueComparer::same($decoded, $value)) {
                    continue;
                }
            }

            $updates[$key] = PalworldCodec::encode($codec, $value);
        }

        return $this->parser->serialize($this->parser->applyRaw($document, $updates, $lockedKeys));
    }

    public function decode(StorageSnapshot $snapshot, string $key, string $codec): mixed
    {
        return PalworldCodec::decode($codec, (string) $snapshot->document->rawFor($key));
    }

    public function write(RemoteFileStore $files, StorageSnapshot $snapshot, string $rendered): void
    {
        $files->putContent($snapshot->path, $rendered);
    }
}
