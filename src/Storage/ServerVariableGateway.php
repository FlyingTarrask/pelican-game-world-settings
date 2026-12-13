<?php

declare(strict_types=1);

namespace FlyingTarrask\GameWorldSettings\Storage;

final class VariableRecord
{
    public function __construct(
        public readonly bool $exists,
        public readonly ?string $value,
        public readonly bool $userEditable = true,
    ) {
    }
}

interface ServerVariableGateway
{
    public function read(string $name): VariableRecord;

    public function write(string $name, string $value): void;
}
