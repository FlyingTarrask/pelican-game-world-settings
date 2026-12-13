<?php

declare(strict_types=1);

namespace FlyingTarrask\GameWorldSettings\Exception;

final class ServerNotOfflineException extends GameWorldSettingsException
{
    public function __construct(
        public readonly string $status,
        public readonly bool $inConflict,
    ) {
        $why = $inConflict ? 'server is in a conflict state' : 'server status is '.$status;

        parent::__construct('Refusing to write world settings: '.$why.'. Stop the server and try again.');
    }
}
