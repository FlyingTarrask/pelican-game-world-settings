<?php

declare(strict_types=1);

namespace FlyingTarrask\GameWorldSettings\Exception;

final class PermissionDeniedException extends GameWorldSettingsException
{
    /** @param list<string> $missing */
    public function __construct(public readonly array $missing)
    {
        parent::__construct('Missing server permission: '.implode(', ', $missing));
    }
}
