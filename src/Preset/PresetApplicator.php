<?php

declare(strict_types=1);

namespace FlyingTarrask\GameWorldSettings\Preset;

use FlyingTarrask\GameWorldSettings\Exception\SchemaException;
use FlyingTarrask\GameWorldSettings\I18n\I18n;
use FlyingTarrask\GameWorldSettings\Schema\GameSchema;
use FlyingTarrask\GameWorldSettings\Schema\ValueComparer;

final class PresetApplicator
{
    /**
     * Partial presets overlay listed fields. Full presets reset every other field to its default.
     * Locked fields are left untouched.
     *
     * @param array<string, mixed> $current
     * @param list<string> $lockedFieldIds
     * @return array<string, mixed>
     */
    public function apply(GameSchema $schema, string $presetId, array $current, array $lockedFieldIds): array
    {
        $preset = $schema->preset($presetId);
        if ($preset === null) {
            throw new SchemaException('Unknown preset '.$presetId);
        }

        $next = $preset->mode === 'full' ? $schema->defaults() : $current;
        $locked = array_fill_keys($lockedFieldIds, true);

        if ($preset->mode === 'full') {
            foreach ($lockedFieldIds as $id) {
                if (array_key_exists($id, $current)) {
                    $next[$id] = $current[$id];
                }
            }
        }

        foreach ($preset->values as $id => $value) {
            if (isset($locked[$id])) {
                continue;
            }

            $next[$id] = $value;
        }

        return $next;
    }

    /**
     * @param array<string, mixed> $current
     * @param list<string> $lockedFieldIds
     * @return list<array{id:string,label:string,from:mixed,to:mixed,locked:bool}>
     */
    public function preview(GameSchema $schema, string $presetId, array $current, array $lockedFieldIds, string $locale): array
    {
        $preset = $schema->preset($presetId);
        if ($preset === null) {
            throw new SchemaException('Unknown preset '.$presetId);
        }

        $applied = $this->apply($schema, $presetId, $current, $lockedFieldIds);
        $locked = array_fill_keys($lockedFieldIds, true);
        $rows = [];

        $ids = $preset->mode === 'full' ? array_keys($schema->defaults()) : array_keys($preset->values);

        foreach ($ids as $id) {
            $field = $schema->field($id);
            $from = $current[$id] ?? $field?->default;
            $to = $applied[$id] ?? $from;
            $isLocked = isset($locked[$id]);

            if (!$isLocked && ValueComparer::same($from, $to)) {
                continue;
            }

            if ($isLocked && !array_key_exists($id, $preset->values) && $preset->mode !== 'full') {
                continue;
            }

            $rows[] = [
                'id' => $id,
                'label' => I18n::text($field?->label, $locale) ?: $id,
                'from' => $from,
                'to' => $isLocked ? $from : $to,
                'locked' => $isLocked && (array_key_exists($id, $preset->values) || $preset->mode === 'full'),
            ];
        }

        return array_values(array_filter(
            $rows,
            static fn (array $row): bool => $row['locked'] || !ValueComparer::same($row['from'], $row['to']),
        ));
    }
}
