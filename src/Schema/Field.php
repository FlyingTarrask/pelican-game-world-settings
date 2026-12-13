<?php

declare(strict_types=1);

namespace FlyingTarrask\GameWorldSettings\Schema;

final class Field
{
    /**
     * @param array<string, string> $label
     * @param array<string, string>|null $description
     * @param array<string, mixed> $constraints
     * @param list<EnvLock> $envLocks
     */
    public function __construct(
        public readonly string $id,
        public readonly string $storageId,
        public readonly ?string $key,
        public readonly string $codec,
        public readonly string $type,
        public readonly array $label,
        public readonly ?array $description,
        public readonly mixed $default,
        public readonly array $constraints,
        public readonly array $envLocks,
        public readonly ?Condition $dependsOn,
        public readonly bool $sensitive,
        public readonly ?string $visibility,
        public readonly ?string $optionId = null,
        public readonly ?string $token = null,
        public readonly ?string $variable = null,
        public readonly ?string $whenFeature = null,
    ) {
    }

    public function storageKey(): ?string
    {
        foreach ([$this->key, $this->token, $this->optionId, $this->variable] as $candidate) {
            if ($candidate !== null && $candidate !== '') {
                return $candidate;
            }
        }

        return null;
    }
}
