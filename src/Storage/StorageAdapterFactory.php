<?php

declare(strict_types=1);

namespace FlyingTarrask\GameWorldSettings\Storage;

use FlyingTarrask\GameWorldSettings\Exception\SchemaException;
use FlyingTarrask\GameWorldSettings\Schema\StorageTarget;

final class StorageAdapterFactory
{
    public function __construct(private readonly ?ServerVariableGateway $variables = null)
    {
    }

    public function make(StorageTarget $storage): StorageAdapter
    {
        return match ($storage->adapter) {
            'palworld_ini' => new PalworldIniAdapter($storage),
            'xml_properties' => new XmlPropertiesAdapter($storage),
            '7dtd_sandbox_code' => new SevenDtdSandboxCodeAdapter($storage),
            'server_variable' => new ServerVariableAdapter($storage, $this->variables ?? new NullServerVariableGateway()),
            default => throw new SchemaException(
                'Storage adapter "'.$storage->adapter.'" is not implemented in this version.',
            ),
        };
    }
}
