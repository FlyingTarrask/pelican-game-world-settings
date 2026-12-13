<?php

declare(strict_types=1);

namespace FlyingTarrask\GameWorldSettings\BepInEx;

final class BepInExCfgDocument
{
    /**
     * @param list<array<string, mixed>> $lines
     */
    public function __construct(
        public readonly array $lines,
        public readonly string $raw,
        public readonly string $newline = "\n",
    ) {
    }

    /** @return list<array<string, mixed>> */
    public function settings(): array
    {
        $settings = [];
        foreach ($this->lines as $line) {
            if (($line['kind'] ?? '') === 'setting') {
                $settings[] = $line;
            }
        }

        return $settings;
    }
}
