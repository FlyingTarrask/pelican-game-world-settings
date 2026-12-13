<?php

declare(strict_types=1);

namespace FlyingTarrask\GameWorldSettings\Settings;

final class PluginSettings
{
    /**
     * @param list<array{egg_id:string,egg_uuid:string,schema_id:string}> $eggMappings
     */
    public function __construct(
        public readonly bool $debug,
        public readonly bool $strict,
        public readonly array $eggMappings,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        $mappings = [];

        foreach ($data['egg_mappings'] ?? [] as $row) {
            if (!is_array($row)) {
                continue;
            }

            $eggId = trim((string) ($row['egg_id'] ?? ''));
            $eggUuid = trim((string) ($row['egg_uuid'] ?? ''));
            $schemaId = trim((string) ($row['schema_id'] ?? ''));

            if ($eggId === '' && $eggUuid === '' && $schemaId === '') {
                continue;
            }

            $mappings[] = [
                'egg_id' => $eggId,
                'egg_uuid' => $eggUuid,
                'schema_id' => $schemaId,
            ];
        }

        return new self(
            debug: (bool) ($data['debug'] ?? false),
            strict: (bool) ($data['strict'] ?? false),
            eggMappings: $mappings,
        );
    }

    /** @return array{debug:bool,strict:bool,egg_mappings:list<array{egg_id:string,egg_uuid:string,schema_id:string}>} */
    public function toArray(): array
    {
        return [
            'debug' => $this->debug,
            'strict' => $this->strict,
            'egg_mappings' => $this->eggMappings,
        ];
    }
}
