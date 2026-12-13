<?php

declare(strict_types=1);

namespace FlyingTarrask\GameWorldSettings\Schema;

use FlyingTarrask\GameWorldSettings\Exception\SchemaException;

final class JsonSchemaProvider implements SettingsProvider
{
    public function __construct(private readonly string $directory)
    {
    }

    public function load(): array
    {
        $paths = glob(rtrim($this->directory, '/').'/*.json');
        if ($paths === false) {
            return [];
        }

        sort($paths);
        $schemas = [];

        foreach ($paths as $path) {
            $decoded = json_decode((string) file_get_contents($path), true);
            if (!is_array($decoded)) {
                throw new SchemaException('Invalid JSON schema file: '.$path);
            }

            $schemas[] = DocumentMapper::toSchema($decoded);
        }

        return $schemas;
    }

    public function find(string $id): ?GameSchema
    {
        foreach ($this->load() as $schema) {
            if ($schema->id === $id) {
                return $schema;
            }
        }

        return null;
    }
}
