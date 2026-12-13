<?php

declare(strict_types=1);

namespace FlyingTarrask\GameWorldSettings\Schema;

use FlyingTarrask\GameWorldSettings\Match\ServerFingerprint;
use FlyingTarrask\GameWorldSettings\Storage\RemoteFileStore;

/**
 * Extension point for providers that discover settings at runtime.
 *
 * A future BepInExSchemaProvider implements this and returns one tab per mod
 * config. It does not edit schemas/games/*.json.
 */
interface RuntimeTabProvider
{
    public function id(): string;

    /** @return list<Tab> */
    public function tabs(ServerFingerprint $server, RemoteFileStore $files): array;
}
