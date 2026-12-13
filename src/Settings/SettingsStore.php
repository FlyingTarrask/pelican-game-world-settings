<?php

declare(strict_types=1);

namespace FlyingTarrask\GameWorldSettings\Settings;

final class SettingsStore
{
    public function __construct(private readonly string $path)
    {
    }

    public function load(): PluginSettings
    {
        $data = [
            'debug' => false,
            'strict' => false,
            'egg_mappings' => [],
        ];

        if (function_exists('config')) {
            $configured = config('game-world-settings');
            if (is_array($configured)) {
                $data = array_merge($data, $configured);
            }
        }

        if (is_file($this->path)) {
            $decoded = json_decode((string) file_get_contents($this->path), true);
            if (is_array($decoded)) {
                $data = array_merge($data, $decoded);
            }
        }

        return PluginSettings::fromArray($data);
    }

    public function save(PluginSettings $settings): void
    {
        $directory = dirname($this->path);
        if (!is_dir($directory)) {
            mkdir($directory, 0775, true);
        }

        $encoded = json_encode($settings->toArray(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        file_put_contents($this->path, $encoded."\n");
    }
}
