<?php

declare(strict_types=1);

namespace FlyingTarrask\GameWorldSettings\Storage;

final class MapDocument implements KeyedDocument
{
    /** @param array<string, string> $entries */
    public function __construct(private readonly array $entries)
    {
    }

    public function has(string $key): bool
    {
        return array_key_exists($key, $this->entries);
    }

    public function rawFor(string $key): ?string
    {
        return $this->entries[$key] ?? null;
    }
}
