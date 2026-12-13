<?php

declare(strict_types=1);

namespace FlyingTarrask\GameWorldSettings\Schema;

use FlyingTarrask\GameWorldSettings\Exception\SchemaException;

final class DocumentMapper
{
    /** @param array<string, mixed> $document */
    public static function toSchema(array $document): GameSchema
    {
        $id = $document['id'] ?? null;
        if (!is_string($id) || $id === '') {
            throw new SchemaException('Schema is missing an id.');
        }

        $game = is_array($document['game'] ?? null) ? $document['game'] : [];
        $name = is_array($game['name'] ?? null) ? $game['name'] : ['en' => $id];

        return new GameSchema(
            id: $id,
            name: self::strings($name),
            version: isset($game['version']) ? (string) $game['version'] : null,
            match: is_array($document['match'] ?? null) ? $document['match'] : [],
            storage: array_map(self::storage(...), $document['storage'] ?? []),
            presets: array_map(self::preset(...), $document['presets'] ?? []),
            tabs: array_map(self::tab(...), $document['tabs'] ?? []),
            features: is_array($document['features'] ?? null) ? array_values(array_filter($document['features'], 'is_array')) : [],
        );
    }

    /** @param array<string, mixed> $data */
    private static function storage(array $data): StorageTarget
    {
        $permissions = is_array($data['requiredPermissions'] ?? null) ? $data['requiredPermissions'] : [];
        $backup = is_array($data['backup'] ?? null) ? $data['backup'] : [];
        $config = is_array($data['config'] ?? null) ? $data['config'] : [];
        $fallbacks = [];

        foreach ($config['fallbackPaths'] ?? [] as $path) {
            if (is_string($path)) {
                $fallbacks[] = $path;
            }
        }

        return new StorageTarget(
            id: (string) ($data['id'] ?? ''),
            adapter: (string) ($data['adapter'] ?? ''),
            readPermissions: self::permissionList($permissions['read'] ?? []),
            writePermissions: self::permissionList($permissions['write'] ?? []),
            requiresOffline: (bool) ($data['requiresOffline'] ?? true),
            backupEnabled: (bool) ($backup['enabled'] ?? true),
            backupDirectory: (string) ($backup['directory'] ?? '.game-world-settings-backups'),
            maxKeep: (int) ($backup['maxKeep'] ?? 10),
            path: (string) ($config['path'] ?? ''),
            fallbackPaths: $fallbacks,
            section: (string) ($config['section'] ?? '/Script/Pal.PalGameWorldSettings'),
            wrapper: (string) ($config['wrapper'] ?? 'OptionSettings'),
            config: $config,
        );
    }

    /** @param array<string, mixed> $data */
    private static function preset(array $data): Preset
    {
        $values = is_array($data['values'] ?? null) ? $data['values'] : [];

        return new Preset(
            id: (string) ($data['id'] ?? ''),
            label: self::strings(is_array($data['label'] ?? null) ? $data['label'] : []),
            description: isset($data['description']) && is_array($data['description']) ? self::strings($data['description']) : null,
            isDefault: (bool) ($data['isDefault'] ?? false),
            mode: ($data['mode'] ?? 'partial') === 'full' ? 'full' : 'partial',
            values: $values,
            whenFeature: isset($data['whenFeature']) ? (string) $data['whenFeature'] : null,
        );
    }

    /** @param array<string, mixed> $data */
    private static function tab(array $data): Tab
    {
        return new Tab(
            id: (string) ($data['id'] ?? ''),
            label: self::strings(is_array($data['label'] ?? null) ? $data['label'] : []),
            description: isset($data['description']) && is_array($data['description']) ? self::strings($data['description']) : null,
            advanced: (bool) ($data['advanced'] ?? false),
            sections: array_map(self::section(...), $data['sections'] ?? []),
            whenFeature: isset($data['whenFeature']) ? (string) $data['whenFeature'] : null,
        );
    }

    /** @param array<string, mixed> $data */
    private static function section(array $data): Section
    {
        return new Section(
            id: (string) ($data['id'] ?? ''),
            label: isset($data['label']) && is_array($data['label']) ? self::strings($data['label']) : null,
            description: isset($data['description']) && is_array($data['description']) ? self::strings($data['description']) : null,
            collapsible: (bool) ($data['collapsible'] ?? false),
            collapsed: (bool) ($data['collapsed'] ?? false),
            dependsOn: isset($data['dependsOn']) && is_array($data['dependsOn']) ? Condition::fromArray($data['dependsOn']) : null,
            fields: array_map(self::field(...), $data['fields'] ?? []),
            whenFeature: isset($data['whenFeature']) ? (string) $data['whenFeature'] : null,
        );
    }

    /** @param array<string, mixed> $data */
    private static function field(array $data): Field
    {
        $binding = is_array($data['binding'] ?? null) ? $data['binding'] : [];
        $codec = $binding['codec'] ?? 'auto';

        return new Field(
            id: (string) ($data['id'] ?? ''),
            storageId: (string) ($binding['storage'] ?? ''),
            key: isset($binding['key']) ? (string) $binding['key'] : null,
            codec: is_string($codec) ? $codec : 'auto',
            type: (string) ($data['type'] ?? 'text'),
            label: self::strings(is_array($data['label'] ?? null) ? $data['label'] : []),
            description: isset($data['description']) && is_array($data['description']) ? self::strings($data['description']) : null,
            default: $data['default'] ?? null,
            constraints: is_array($data['constraints'] ?? null) ? $data['constraints'] : [],
            envLocks: EnvLock::listFrom($data['managedByEnv'] ?? null),
            dependsOn: isset($data['dependsOn']) && is_array($data['dependsOn']) ? Condition::fromArray($data['dependsOn']) : null,
            sensitive: (bool) ($data['sensitive'] ?? false),
            visibility: isset($data['visibility']) ? (string) $data['visibility'] : null,
            optionId: isset($binding['optionId']) ? (string) $binding['optionId'] : null,
            token: isset($binding['token']) ? (string) $binding['token'] : null,
            variable: isset($binding['variable']) ? (string) $binding['variable'] : null,
            whenFeature: isset($data['whenFeature']) ? (string) $data['whenFeature'] : null,
        );
    }

    /**
     * @param array<mixed> $values
     * @return array<string, string>
     */
    private static function strings(array $values): array
    {
        $out = [];

        foreach ($values as $locale => $text) {
            if (is_string($locale) && is_string($text)) {
                $out[$locale] = $text;
            }
        }

        return $out;
    }

    /** @return list<string> */
    private static function permissionList(mixed $values): array
    {
        if (!is_array($values)) {
            return [];
        }

        $out = [];

        foreach ($values as $value) {
            if (is_string($value) && $value !== '') {
                $out[] = $value;
            }
        }

        return $out;
    }
}
