<?php

declare(strict_types=1);

namespace FlyingTarrask\GameWorldSettings\Support;

use FlyingTarrask\GameWorldSettings\Exception\ServerNotOfflineException;

final class OfflineGuard
{
    /** @var list<string> */
    public const WRITABLE = ['offline', 'exited'];

    public static function canWrite(string $status, bool $inConflict): bool
    {
        return !$inConflict && in_array(strtolower($status), self::WRITABLE, true);
    }

    public static function assert(string $status, bool $inConflict): void
    {
        if (!self::canWrite($status, $inConflict)) {
            throw new ServerNotOfflineException($status, $inConflict);
        }
    }
}
