<?php

declare(strict_types=1);

namespace FlyingTarrask\GameWorldSettings\Storage;

final class PalworldIniDocument implements KeyedDocument
{
    /**
     * @param list<array{key:string,raw:string}> $entries
     */
    public function __construct(
        public readonly string $before,
        public readonly string $after,
        public readonly array $entries,
        public readonly string $section,
        public readonly string $wrapper,
        public readonly bool $existed,
        public readonly string $raw,
        public readonly bool $trailingComma = false,
    ) {
    }

    public static function empty(string $section, string $wrapper): self
    {
        return new self('', '', [], $section, $wrapper, false, '');
    }

    public function rawFor(string $key): ?string
    {
        foreach ($this->entries as $entry) {
            if ($entry['key'] === $key) {
                return $entry['raw'];
            }
        }

        return null;
    }

    public function has(string $key): bool
    {
        return $this->rawFor($key) !== null;
    }
}
