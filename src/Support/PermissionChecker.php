<?php

declare(strict_types=1);

namespace FlyingTarrask\GameWorldSettings\Support;

use FlyingTarrask\GameWorldSettings\Exception\PermissionDeniedException;

final class PermissionChecker
{
    /**
     * @param list<string> $required SubuserPermission case names, e.g. FileUpdate
     * @param list<string> $granted
     */
    public static function missing(array $required, array $granted): array
    {
        $have = array_fill_keys($granted, true);
        $missing = [];

        foreach ($required as $permission) {
            if (!isset($have[$permission])) {
                $missing[] = $permission;
            }
        }

        return $missing;
    }

    /**
     * @param list<string> $required
     * @param list<string> $granted
     */
    public static function assert(array $required, array $granted): void
    {
        $missing = self::missing($required, $granted);

        if ($missing !== []) {
            throw new PermissionDeniedException($missing);
        }
    }
}
