<?php

declare(strict_types=1);

namespace FlyingTarrask\GameWorldSettings\I18n;

final class I18n
{
    /** @param array<string, string>|null $map */
    public static function text(?array $map, string $locale): string
    {
        if ($map === null || $map === []) {
            return '';
        }

        $locale = Locale::normalize($locale);

        if (isset($map[$locale]) && $map[$locale] !== '') {
            return $map[$locale];
        }

        if (isset($map['en']) && $map['en'] !== '') {
            return $map['en'];
        }

        $first = reset($map);

        return is_string($first) ? $first : '';
    }
}
