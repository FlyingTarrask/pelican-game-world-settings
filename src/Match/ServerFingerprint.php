<?php

declare(strict_types=1);

namespace FlyingTarrask\GameWorldSettings\Match;

final class ServerFingerprint
{
    /**
     * @param list<string> $eggTags
     * @param list<string>|null $existingFiles relative paths known to exist; null if not probed yet
     */
    public function __construct(
        public readonly ?string $eggId,
        public readonly ?string $eggUuid,
        public readonly string $eggName,
        public readonly array $eggTags,
        public readonly string $startup,
        public readonly string $dockerImage,
        public readonly ?array $existingFiles = null,
    ) {
    }

    /** @param list<string> $existingFiles */
    public function withExistingFiles(array $existingFiles): self
    {
        return new self(
            $this->eggId,
            $this->eggUuid,
            $this->eggName,
            $this->eggTags,
            $this->startup,
            $this->dockerImage,
            $existingFiles,
        );
    }
}
