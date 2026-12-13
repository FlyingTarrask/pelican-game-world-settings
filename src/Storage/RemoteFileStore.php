<?php

declare(strict_types=1);

namespace FlyingTarrask\GameWorldSettings\Storage;

interface RemoteFileStore
{
    public function getContent(string $path): string;

    public function putContent(string $path, string $content): void;

    /** @return list<array{name:string,is_file:bool}> */
    public function listDirectory(string $path): array;

    public function createDirectory(string $name, string $parent): void;

    /** @param list<string> $names */
    public function deleteFiles(string $root, array $names): void;

    public function exists(string $path): bool;
}
