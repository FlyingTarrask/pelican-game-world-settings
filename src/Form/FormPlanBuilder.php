<?php

declare(strict_types=1);

namespace FlyingTarrask\GameWorldSettings\Form;

use FlyingTarrask\GameWorldSettings\Env\ManagedByEnvResolver;
use FlyingTarrask\GameWorldSettings\I18n\I18n;
use FlyingTarrask\GameWorldSettings\Schema\Condition;
use FlyingTarrask\GameWorldSettings\Schema\Field;
use FlyingTarrask\GameWorldSettings\Schema\GameSchema;

/**
 * Filament-free description of the world-settings form.
 * The server page maps this plan onto Filament 5 components.
 */
final class FormPlanBuilder
{
    public function __construct(private readonly ManagedByEnvResolver $env = new ManagedByEnvResolver())
    {
    }

    /**
     * @param array<string, mixed> $values
     * @param array<string, string|null> $env
     * @param array<string, bool> $features
     * @param list<string> $lockedFieldIds
     * @param array<string, string> $notices
     * @param list<string> $permissionFieldIds fields the user cannot read or write
     * @return array{tabs: list<array<string, mixed>>, watched: list<string>}
     */
    public function build(
        GameSchema $schema,
        array $values,
        array $env,
        string $locale,
        array $features = [],
        array $lockedFieldIds = [],
        array $notices = [],
        array $permissionFieldIds = [],
    ): array {
        $watched = [];

        foreach ($schema->fields() as $field) {
            if ($field->dependsOn !== null) {
                foreach ($field->dependsOn->fields() as $id) {
                    $watched[$id] = true;
                }
            }
        }

        $tabs = [];

        foreach ($schema->tabs as $tab) {
            if (!$this->featureOn($tab->whenFeature, $features)) {
                continue;
            }

            $sections = [];

            foreach ($tab->sections as $section) {
                if (!$this->featureOn($section->whenFeature, $features)) {
                    continue;
                }

                $fields = [];

                foreach ($section->fields as $field) {
                    if (!$this->featureOn($field->whenFeature, $features)) {
                        continue;
                    }

                    $fields[] = $this->field(
                        $field,
                        $values,
                        $env,
                        $locale,
                        isset($watched[$field->id]),
                        $lockedFieldIds,
                        $notices,
                        $permissionFieldIds,
                    );
                }

                if ($fields === []) {
                    continue;
                }

                $sections[] = [
                    'id' => $section->id,
                    'label' => I18n::text($section->label, $locale),
                    'description' => I18n::text($section->description, $locale),
                    'collapsible' => $section->collapsible,
                    'collapsed' => $section->collapsed,
                    'dependsOn' => $section->dependsOn,
                    'fields' => $fields,
                ];
            }

            if ($sections === []) {
                continue;
            }

            $tabs[] = [
                'id' => $tab->id,
                'label' => I18n::text($tab->label, $locale),
                'description' => I18n::text($tab->description, $locale),
                'advanced' => $tab->advanced,
                'notice' => $this->tabNotice($sections),
                'sections' => $sections,
            ];
        }

        return [
            'tabs' => $tabs,
            'watched' => array_keys($watched),
        ];
    }

    /**
     * @param array<string, mixed> $values
     * @param array<string, string|null> $env
     * @param list<string> $lockedFieldIds
     * @param array<string, string> $notices
     * @param list<string> $permissionFieldIds
     * @return array<string, mixed>
     */
    private function field(
        Field $field,
        array $values,
        array $env,
        string $locale,
        bool $live,
        array $lockedFieldIds,
        array $notices,
        array $permissionFieldIds,
    ): array {
        $constraints = $field->constraints;
        $options = [];

        foreach ($constraints['options'] ?? [] as $option) {
            if (!is_array($option) || !array_key_exists('value', $option)) {
                continue;
            }

            $label = is_array($option['label'] ?? null) ? I18n::text($option['label'], $locale) : (string) $option['value'];
            $options[(string) $option['value']] = $label;
        }

        $unit = is_array($constraints['unit'] ?? null) ? I18n::text($constraints['unit'], $locale) : '';
        $description = I18n::text($field->description, $locale);
        if ($unit !== '') {
            $description = trim($description.($description !== '' ? ' ' : '').'('.$unit.')');
        }

        $permissionNotice = in_array($field->id, $permissionFieldIds, true) ? (string) ($notices[$field->id] ?? '') : '';
        $helper = $this->env->notice($field, $env, $locale);
        if ($permissionNotice !== '') {
            $helper = $helper !== null && $helper !== '' ? $permissionNotice."\n".$helper : $permissionNotice;
        } elseif (isset($notices[$field->id]) && $notices[$field->id] !== '') {
            $helper = $helper !== null && $helper !== '' ? $notices[$field->id]."\n".$helper : $notices[$field->id];
        }

        return [
            'id' => $field->id,
            'component' => $field->type,
            'label' => I18n::text($field->label, $locale),
            'description' => $description,
            'helper' => $helper,
            'permissionNotice' => $permissionNotice,
            'disabled' => in_array($field->id, $lockedFieldIds, true) || $this->env->lockingVariable($field, $env) !== null || $field->visibility === 'readonly' || $field->type === 'readonly',
            'value' => $values[$field->id] ?? $field->default,
            'min' => isset($constraints['min']) ? (float) $constraints['min'] : null,
            'max' => isset($constraints['max']) ? (float) $constraints['max'] : null,
            'step' => isset($constraints['step']) ? (float) $constraints['step'] : null,
            'precision' => isset($constraints['precision']) ? (int) $constraints['precision'] : null,
            'scale' => is_array($constraints['scale'] ?? null) ? $constraints['scale'] : null,
            'options' => $options,
            'sensitive' => $field->sensitive,
            'dependsOn' => $field->dependsOn instanceof Condition ? $field->dependsOn : null,
            'live' => $live,
        ];
    }

    /** @param array<string, bool> $features */
    private function featureOn(?string $whenFeature, array $features): bool
    {
        if ($whenFeature === null || $whenFeature === '') {
            return true;
        }

        $negated = str_starts_with($whenFeature, '!');
        $id = ltrim($whenFeature, '!');
        $active = isset($features[$id]);

        return $negated ? !$active : $active;
    }

    /** @param list<array<string, mixed>> $sections */
    private function tabNotice(array $sections): string
    {
        $notice = null;

        foreach ($sections as $section) {
            foreach ($section['fields'] as $field) {
                $text = (string) ($field['permissionNotice'] ?? '');
                if ($text === '') {
                    return '';
                }

                $notice ??= $text;
            }
        }

        return $notice ?? '';
    }
}
