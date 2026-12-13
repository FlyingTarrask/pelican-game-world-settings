<?php

declare(strict_types=1);

namespace FlyingTarrask\GameWorldSettings\Tests;

use FlyingTarrask\GameWorldSettings\Exception\FileMissingException;
use FlyingTarrask\GameWorldSettings\Storage\RemoteFileStore;

final class MemoryFileStore implements RemoteFileStore
{
    /** @var array<string, string> */
    public array $files = [];

    /** @var list<string> */
    public array $puts = [];

    /** @var list<string> */
    public array $reads = [];

    public function getContent(string $path): string
    {
        $this->reads[] = $path;

        if (!array_key_exists($path, $this->files)) {
            throw new FileMissingException($path);
        }

        return $this->files[$path];
    }

    public function putContent(string $path, string $content): void
    {
        $this->puts[] = $path;
        $this->files[$path] = $content;
    }

    public function listDirectory(string $path): array
    {
        $prefix = trim($path, '/');
        $out = [];

        foreach (array_keys($this->files) as $file) {
            if (dirname($file) !== $prefix) {
                continue;
            }

            $out[] = ['name' => basename($file), 'is_file' => true];
        }

        return $out;
    }

    public function createDirectory(string $name, string $parent): void
    {
    }

    public function deleteFiles(string $root, array $names): void
    {
        $root = trim($root, '/');

        foreach ($names as $name) {
            unset($this->files[$root.'/'.$name]);
        }
    }

    public function exists(string $path): bool
    {
        return array_key_exists($path, $this->files);
    }
}
