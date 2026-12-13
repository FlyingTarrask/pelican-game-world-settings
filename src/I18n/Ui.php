<?php

declare(strict_types=1);

namespace FlyingTarrask\GameWorldSettings\I18n;

use FlyingTarrask\GameWorldSettings\Support\PluginPaths;

final class Ui
{
    /** @var array<string, array<string, string>> */
    private static array $cache = [];

    public static function line(?string $locale, string $key): string
    {
        $locale = Locale::normalize($locale);
        $catalog = self::catalog($locale);

        if (isset($catalog[$key]) && $catalog[$key] !== '') {
            return $catalog[$key];
        }

        $english = self::catalog('en');

        return $english[$key] ?? $key;
    }

    /** @return array<string, string> */
    private static function catalog(string $locale): array
    {
        if (isset(self::$cache[$locale])) {
            return self::$cache[$locale];
        }

        $path = PluginPaths::root().'/lang/'.$locale.'/ui.php';
        $loaded = is_file($path) ? require $path : [];
        self::$cache[$locale] = is_array($loaded) ? $loaded : [];

        return self::$cache[$locale];
    }
}
