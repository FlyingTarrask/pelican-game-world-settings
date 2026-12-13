<?php

declare(strict_types=1);

namespace FlyingTarrask\GameWorldSettings\Schema;

final class GameSchema
{
    /**
     * @param array<string, string> $name
     * @param array<string, mixed> $match
     * @param list<StorageTarget> $storage
     * @param list<Preset> $presets
     * @param list<Tab> $tabs
     */
    public function __construct(
        public readonly string $id,
        public readonly array $name,
        public readonly ?string $version,
        public readonly array $match,
        public readonly array $storage,
        public readonly array $presets,
        public readonly array $tabs,
        /** @var list<array{id:string,detect:array<string,mixed>}> */
        public readonly array $features = [],
    ) {
    }

    /** @return list<Field> */
    public function fields(): array
    {
        $fields = [];

        foreach ($this->tabs as $tab) {
            foreach ($tab->sections as $section) {
                foreach ($section->fields as $field) {
                    $fields[] = $field;
                }
            }
        }

        return $fields;
    }

    public function field(string $id): ?Field
    {
        foreach ($this->fields() as $field) {
            if ($field->id === $id) {
                return $field;
            }
        }

        return null;
    }

    public function preset(string $id): ?Preset
    {
        foreach ($this->presets as $preset) {
            if ($preset->id === $id) {
                return $preset;
            }
        }

        return null;
    }

    /** @return array<string, mixed> */
    public function defaults(): array
    {
        $values = [];

        foreach ($this->fields() as $field) {
            $values[$field->id] = $field->default;
        }

        return $values;
    }

    public function storage(string $id): ?StorageTarget
    {
        foreach ($this->storage as $storage) {
            if ($storage->id === $id) {
                return $storage;
            }
        }

        return null;
    }
}
