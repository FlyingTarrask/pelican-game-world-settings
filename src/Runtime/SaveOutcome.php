<?php

declare(strict_types=1);

namespace FlyingTarrask\GameWorldSettings\Runtime;

final class SaveOutcome
{
    /**
     * @param list<string> $missingVariables
     */
    public function __construct(
        public readonly bool $wrote,
        public readonly array $missingVariables,
        public readonly bool $nothingWritable,
    ) {
    }
}
