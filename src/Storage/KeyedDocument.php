<?php

declare(strict_types=1);

namespace FlyingTarrask\GameWorldSettings\Storage;

interface KeyedDocument
{
    public function has(string $key): bool;

    public function rawFor(string $key): ?string;
}
