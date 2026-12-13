<?php

declare(strict_types=1);

namespace FlyingTarrask\GameWorldSettings\Schema;

/**
 * Normalized tabs, sections, fields and presets for one or more games.
 *
 * Phase 2 registers a BepInEx provider through {@see RuntimeTabProvider} on its own
 * tab. That provider must not rewrite these static DSL documents.
 */
interface SettingsProvider
{
    /** @return list<GameSchema> */
    public function load(): array;
}
