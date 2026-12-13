<?php

declare(strict_types=1);

namespace FlyingTarrask\GameWorldSettings\Runtime;

final class ServerRuntime
{
    /**
     * @param array<string, string|null> $env
     * @param list<string> $granted
     */
    public function __construct(
        public readonly string $status,
        public readonly bool $inConflict,
        public readonly array $env,
        public readonly array $granted,
    ) {
    }
}
