<?php

declare(strict_types=1);

namespace FlyingTarrask\GameWorldSettings\Backup;

use DateTimeImmutable;
use DateTimeZone;
use FlyingTarrask\GameWorldSettings\Exception\PathTraversalException;
use RuntimeException;

final class BackupNames
{
    /**
     * @param list<string> $existing
     */
    public static function allocate(string $basename, DateTimeImmutable $at, array $existing): string
    {
        self::assertBasename($basename);
        $stamp = $at->setTimezone(new DateTimeZone('UTC'))->format('Ymd\THis\Z');
        $name = $basename.'.'.$stamp.'.bak';

        if (!in_array($name, $existing, true)) {
            return $name;
        }

        for ($suffix = 2; $suffix < 1000; $suffix++) {
            $candidate = $basename.'.'.$stamp.'-'.$suffix.'.bak';
            if (!in_array($candidate, $existing, true)) {
                return $candidate;
            }
        }

        throw new RuntimeException('Could not allocate a backup name.');
    }

    /**
     * Newest first. Names that do not belong to this source file are ignored.
     *
     * @param list<string> $names
     * @return list<string>
     */
    public static function matching(string $basename, array $names): array
    {
        $rows = [];

        foreach ($names as $name) {
            $meta = self::parse($basename, $name);
            if ($meta !== null) {
                $rows[] = $meta;
            }
        }

        usort($rows, static function (array $left, array $right): int {
            return [$right['stamp'], $right['suffix']] <=> [$left['stamp'], $left['suffix']];
        });

        return array_column($rows, 'name');
    }

    /**
     * @param list<string> $names includes the backup just written
     * @return list<string> oldest names beyond $maxKeep
     */
    public static function expired(string $basename, array $names, int $maxKeep): array
    {
        if ($maxKeep < 1) {
            $maxKeep = 1;
        }

        $matched = self::matching($basename, $names);
        $extra = count($matched) - $maxKeep;

        if ($extra <= 0) {
            return [];
        }

        return array_slice($matched, -$extra);
    }

    public static function belongs(string $basename, string $name): bool
    {
        return self::parse($basename, $name) !== null;
    }

    /** @return array{name:string,stamp:string,suffix:int}|null */
    private static function parse(string $basename, string $name): ?array
    {
        if ($name === '' || str_contains($name, '/') || str_contains($name, '\\') || str_contains($name, '..')) {
            return null;
        }

        $pattern = '/^'.preg_quote($basename, '/').'\.(\d{8}T\d{6}Z)(?:-(\d+))?\.bak$/';

        if (preg_match($pattern, $name, $matches) !== 1) {
            return null;
        }

        return [
            'name' => $name,
            'stamp' => $matches[1],
            'suffix' => isset($matches[2]) ? (int) $matches[2] : 1,
        ];
    }

    private static function assertBasename(string $basename): void
    {
        if ($basename === '' || str_contains($basename, '/') || str_contains($basename, '\\') || str_contains($basename, '..')) {
            throw new PathTraversalException('Rejected backup name.');
        }
    }
}
