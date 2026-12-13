<?php

declare(strict_types=1);

namespace FlyingTarrask\GameWorldSettings\Schema;

final class Preset
{
    /**
     * @param array<string, string> $label
     * @param array<string, string>|null $description
     * @param array<string, mixed> $values
     */
    public function __construct(
        public readonly string $id,
        public readonly array $label,
        public readonly ?array $description,
        public readonly bool $isDefault,
        public readonly string $mode,
        public readonly array $values,
        public readonly ?string $whenFeature = null,
    ) {
    }
}
