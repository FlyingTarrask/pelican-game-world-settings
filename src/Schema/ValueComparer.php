<?php

declare(strict_types=1);

namespace FlyingTarrask\GameWorldSettings\Schema;

final class ValueComparer
{
    public static function same(mixed $left, mixed $right): bool
    {
        if (is_array($left) || is_array($right)) {
            if (!is_array($left) || !is_array($right)) {
                return false;
            }

            return array_values($left) == array_values($right);
        }

        if (is_bool($left) || is_bool($right)) {
            return self::toBool($left) === self::toBool($right);
        }

        if (is_numeric($left) && is_numeric($right) && !is_string($left) && !is_string($right)) {
            return abs((float) $left - (float) $right) < 1e-6;
        }

        if (is_numeric($left) && is_numeric($right)) {
            return abs((float) $left - (float) $right) < 1e-6;
        }

        return (string) $left === (string) $right;
    }

    public static function toBool(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        $text = strtolower(trim((string) $value));

        return in_array($text, ['1', 'true', 'yes', 'on'], true);
    }
}
