<?php

declare(strict_types=1);

namespace FlyingTarrask\GameWorldSettings\Schema;

final class Section
{
    /**
     * @param array<string, string>|null $label
     * @param array<string, string>|null $description
     * @param list<Field> $fields
     */
    public function __construct(
        public readonly string $id,
        public readonly ?array $label,
        public readonly ?array $description,
        public readonly bool $collapsible,
        public readonly bool $collapsed,
        public readonly ?Condition $dependsOn,
        public readonly array $fields,
        public readonly ?string $whenFeature = null,
    ) {
    }
}
