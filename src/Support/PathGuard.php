<?php

declare(strict_types=1);

namespace FlyingTarrask\GameWorldSettings\Support;

use FlyingTarrask\GameWorldSettings\Exception\PathTraversalException;

/**
 * Relative server paths only. Rejects absolute paths and any ".." segment.
 */
final class PathGuard
{
    public static function assertRelative(string $path): string
    {
        $path = str_replace('\\', '/', $path);

        if ($path === '' || str_contains($path, "\0")) {
            throw new PathTraversalException('Rejected path.');
        }

        if (str_starts_with($path, '/') || preg_match('/^[A-Za-z]:/', $path) === 1) {
            throw new PathTraversalException('Absolute paths are not allowed.');
        }

        $clean = [];
        foreach (explode('/', $path) as $part) {
            if ($part === '' || $part === '.') {
                continue;
            }

            if ($part === '..') {
                throw new PathTraversalException('Path traversal is not allowed.');
            }

            $clean[] = $part;
        }

        if ($clean === []) {
            throw new PathTraversalException('Rejected path.');
        }

        return implode('/', $clean);
    }
}
