<?php

declare(strict_types=1);

namespace FlyingTarrask\GameWorldSettings\Storage;

final class StorageSnapshot
{
    public function __construct(
        public readonly string $path,
        public readonly bool $existed,
        public readonly string $raw,
        public readonly KeyedDocument $document,
        public readonly ?string $readOnlyReason = null,
    ) {
    }
}
