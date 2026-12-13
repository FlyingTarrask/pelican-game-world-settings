<?php

declare(strict_types=1);

namespace FlyingTarrask\GameWorldSettings\Runtime;

final class LoadedWorldSettings
{
    /**
     * @param array<string, mixed> $values field id => logical value
     * @param list<string> $lockedFieldIds
     * @param array<string, string> $notices field id => helper text
     */
    public function __construct(
        public readonly array $values,
        public readonly array $lockedFieldIds,
        public readonly array $notices,
        public readonly string $path,
        public readonly bool $existed,
        /** @var array<string, bool> */
        public readonly array $activeFeatures = [],
        /** @var list<string> */
        public readonly array $missingVariables = [],
        public readonly bool $allServerVariablesMissing = false,
        /** @var list<string> fields whose storage target failed the read permission check */
        public readonly array $permissionDeniedFieldIds = [],
    ) {
    }
}
