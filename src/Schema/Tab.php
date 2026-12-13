<?php

declare(strict_types=1);

namespace FlyingTarrask\GameWorldSettings\Schema;

final class Tab
{
    /**
     * @param array<string, string> $label
     * @param array<string, string>|null $description
     * @param list<Section> $sections
     */
    public function __construct(
        public readonly string $id,
        public readonly array $label,
        public readonly ?array $description,
        public readonly bool $advanced,
        public readonly array $sections,
        public readonly ?string $whenFeature = null,
    ) {
    }
}
