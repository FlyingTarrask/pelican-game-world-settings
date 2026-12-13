<?php

declare(strict_types=1);

namespace FlyingTarrask\GameWorldSettings\Support;

final class PluginPaths
{
    public const ID = 'game-world-settings';

    public static function root(): string
    {
        if (function_exists('plugin_path')) {
            $path = plugin_path(self::ID);
            if (is_string($path) && $path !== '') {
                return rtrim($path, '/');
            }
        }

        return dirname(__DIR__, 2);
    }

    public static function schemasDirectory(): string
    {
        return self::root().'/schemas/games';
    }

    public static function settingsFile(): string
    {
        return self::root().'/settings.json';
    }
}
