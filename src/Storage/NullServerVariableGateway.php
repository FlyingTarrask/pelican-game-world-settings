<?php

declare(strict_types=1);

namespace FlyingTarrask\GameWorldSettings\Storage;

use FlyingTarrask\GameWorldSettings\Exception\SchemaException;

final class NullServerVariableGateway implements ServerVariableGateway
{
    public function read(string $name): VariableRecord
    {
        return new VariableRecord(false, null);
    }

    public function write(string $name, string $value): void
    {
        throw new SchemaException('Server variable '.$name.' is not available.');
    }
}
