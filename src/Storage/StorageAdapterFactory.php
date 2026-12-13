<?php

declare(strict_types=1);

namespace FlyingTarrask\GameWorldSettings\Storage;

use FlyingTarrask\GameWorldSettings\Exception\SchemaException;
use FlyingTarrask\GameWorldSettings\Schema\StorageTarget;

final class StorageAdapterFactory
{
    public function make(StorageTarget $storage): StorageAdapter
    {
        return match ($storage->adapter) {
            'palworld_ini' => new PalworldIniAdapter($storage),
            default => throw new SchemaException(
                'Storage adapter "'.$storage->adapter.'" is not implemented in this version.',
            ),
        };
    }
}
