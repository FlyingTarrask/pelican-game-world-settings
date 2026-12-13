<?php

declare(strict_types=1);

namespace FlyingTarrask\GameWorldSettings\Tests;

use FlyingTarrask\GameWorldSettings\Env\EnvValues;
use FlyingTarrask\GameWorldSettings\Env\ManagedByEnvResolver;
use FlyingTarrask\GameWorldSettings\Form\FormPlanBuilder;
use FlyingTarrask\GameWorldSettings\Preset\PresetApplicator;
use FlyingTarrask\GameWorldSettings\Schema\Condition;
use FlyingTarrask\GameWorldSettings\Schema\JsonSchemaProvider;
use FlyingTarrask\GameWorldSettings\Support\PluginPaths;
use PHPUnit\Framework\TestCase;

final class SchemaAndPresetTest extends TestCase
{
    public function test_palworld_schema_loads_the_phase_one_shape(): void
    {
        $schema = (new JsonSchemaProvider(PluginPaths::schemasDirectory()))->find('palworld');
        self::assertNotNull($schema);
        self::assertCount(7, $schema->tabs);
        self::assertCount(122, $schema->fields());
        self::assertCount(4, $schema->presets);
        self::assertSame(
            ['casual', 'normal', 'hard', 'hardcore'],
            array_map(static fn ($preset) => $preset->id, $schema->presets),
        );

        $managed = 0;
        foreach ($schema->fields() as $field) {
            if ($field->envLocks !== []) {
                $managed++;
            }
        }

        self::assertSame(90, $managed);
        self::assertNotNull($schema->field('PlayerStomachDecreaceRate'));
        self::assertSame('PlayerStomachDecreaceRate', $schema->field('PlayerStomachDecreaceRate')?->key);
        self::assertNotNull($schema->field('PalAutoHpRegeneRateInSleep'));
    }

    public function test_managed_by_env_locks_only_non_empty_values(): void
    {
        $schema = (new JsonSchemaProvider(PluginPaths::schemasDirectory()))->find('palworld');
        self::assertNotNull($schema);
        $field = $schema->field('ExpRate');
        self::assertNotNull($field);
        $resolver = new ManagedByEnvResolver();

        self::assertSame('EXP_RATE', $resolver->lockingVariable($field, ['EXP_RATE' => '1.5']));
        self::assertNull($resolver->lockingVariable($field, ['EXP_RATE' => '']));
        self::assertNull($resolver->lockingVariable($field, ['EXP_RATE' => '   ']));
        self::assertNull($resolver->lockingVariable($field, ['EXP_RATE' => null]));
        self::assertNull($resolver->lockingVariable($field, []));

        $notice = $resolver->notice($field, ['EXP_RATE' => '2'], 'pt-BR');
        self::assertNotNull($notice);
        self::assertStringContainsString('EXP_RATE', $notice);

        $rows = EnvValues::fromRows([
            ['env_variable' => 'EXP_RATE', 'server_value' => '', 'default_value' => '9'],
            ['env_variable' => 'MAX_PLAYERS', 'server_value' => null, 'default_value' => '32'],
        ]);
        self::assertSame('', $rows['EXP_RATE']);
        self::assertSame('32', $rows['MAX_PLAYERS']);
        self::assertNull($resolver->lockingVariable($field, $rows));
    }

    public function test_depends_on_and_locale_fallback(): void
    {
        $schema = (new JsonSchemaProvider(PluginPaths::schemasDirectory()))->find('palworld');
        self::assertNotNull($schema);
        $dependent = $schema->field('bEnableFastTravelOnlyBaseCamp');
        self::assertInstanceOf(Condition::class, $dependent?->dependsOn);
        self::assertTrue($dependent->dependsOn->passes(static fn (string $id): bool => $id === 'bEnableFastTravel'));
        self::assertFalse($dependent->dependsOn->passes(static fn (): bool => false));

        $plan = (new FormPlanBuilder())->build($schema, ['ExpRate' => 1], ['EXP_RATE' => '3'], 'pt-BR');
        $exp = $this->field($plan, 'ExpRate');
        self::assertSame('Taxa de EXP', $exp['label']);
        self::assertTrue($exp['disabled']);
        self::assertStringContainsString('EXP_RATE', (string) $exp['helper']);

        $english = (new FormPlanBuilder())->build($schema, [], [], 'fr');
        self::assertSame('EXP rate', $this->field($english, 'ExpRate')['label']);
        self::assertFalse($this->field($english, 'ExpRate')['disabled']);

        $fastTravel = $this->field($plan, 'bEnableFastTravelOnlyBaseCamp');
        self::assertInstanceOf(Condition::class, $fastTravel['dependsOn']);
    }

    public function test_partial_preset_skips_locked_fields_and_unlisted_fields(): void
    {
        $schema = (new JsonSchemaProvider(PluginPaths::schemasDirectory()))->find('palworld');
        self::assertNotNull($schema);
        $current = $schema->defaults();
        $current['ExpRate'] = 4;
        $current['ServerName'] = 'Keep me';

        $applied = (new PresetApplicator())->apply($schema, 'casual', $current, ['ExpRate']);
        self::assertSame(4, $applied['ExpRate']);
        self::assertSame('Keep me', $applied['ServerName']);
        self::assertSame(2, $applied['PalCaptureRate']);
        self::assertSame('None', $applied['DeathPenalty']);

        $hard = $schema->preset('hard');
        self::assertNotNull($hard);
        self::assertSame('Difícil', $hard->label['pt-BR']);

        $preview = (new PresetApplicator())->preview($schema, 'casual', $current, ['ExpRate'], 'en');
        $locked = array_values(array_filter($preview, static fn (array $row): bool => $row['id'] === 'ExpRate'));
        self::assertNotSame([], $locked);
        self::assertTrue($locked[0]['locked']);
        self::assertNotContains('ServerName', array_column($preview, 'id'));
    }

    /** @param array{tabs: list<array<string, mixed>>} $plan
     *  @return array<string, mixed>
     */
    private function field(array $plan, string $id): array
    {
        foreach ($plan['tabs'] as $tab) {
            foreach ($tab['sections'] as $section) {
                foreach ($section['fields'] as $field) {
                    if ($field['id'] === $id) {
                        return $field;
                    }
                }
            }
        }

        self::fail('Missing field '.$id);
    }
}
