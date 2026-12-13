<?php

declare(strict_types=1);

namespace FlyingTarrask\GameWorldSettings\Schema;

final class StorageTarget
{
    /**
     * @param list<string> $readPermissions
     * @param list<string> $writePermissions
     * @param list<string> $fallbackPaths
     */
    public function __construct(
        public readonly string $id,
        public readonly string $adapter,
        public readonly array $readPermissions,
        public readonly array $writePermissions,
        public readonly bool $requiresOffline,
        public readonly bool $backupEnabled,
        public readonly string $backupDirectory,
        public readonly int $maxKeep,
        public readonly string $path,
        public readonly array $fallbackPaths,
        public readonly string $section,
        public readonly string $wrapper,
        public readonly array $config = [],
    ) {
    }

    public function configString(string $key, string $default = ''): string
    {
        $value = $this->config[$key] ?? $default;

        return is_string($value) ? $value : $default;
    }

    /** @return list<string> */
    public function configList(string $key): array
    {
        $value = $this->config[$key] ?? [];
        if (!is_array($value)) {
            return [];
        }

        $out = [];
        foreach ($value as $item) {
            if (is_string($item) && $item !== '') {
                $out[] = $item;
            }
        }

        return $out;
    }
}
