<?php

declare(strict_types=1);

namespace FlyingTarrask\GameWorldSettings\Tests;

use FlyingTarrask\GameWorldSettings\Form\SliderScale;
use FlyingTarrask\GameWorldSettings\Schema\JsonSchemaProvider;
use FlyingTarrask\GameWorldSettings\Support\PluginPaths;
use PHPUnit\Framework\TestCase;

final class SliderScaleTest extends TestCase
{
    /** @var list<array{percent:int,value:int|float,step?:int|float}> */
    private array $hatch = [
        ['percent' => 0, 'value' => 0, 'step' => 0.5],
        ['percent' => 30, 'value' => 2, 'step' => 1],
        ['percent' => 65, 'value' => 24, 'step' => 6],
        ['percent' => 100, 'value' => 240],
    ];

    public function test_filament_points_match_the_nouislider_range_entries(): void
    {
        self::assertSame([
            '30%' => [2, 1],
            '65%' => [24, 6],
        ], SliderScale::filamentPoints($this->hatch));
        self::assertSame(0.5, SliderScale::firstStep($this->hatch, 0.5));
    }

    public function test_preset_values_and_drift_snap_to_exact_ticks(): void
    {
        foreach ([0.0, 0.5, 1.0, 2.0, 24.0, 240.0] as $value) {
            self::assertSame($value, SliderScale::snap($value, $this->hatch, 0.5, 1));
        }

        self::assertSame(0.5, SliderScale::snap(0.5000000004, $this->hatch, 0.5, 1));
        self::assertSame(1.0, SliderScale::snap(1.0000000002, $this->hatch, 0.5, 1));
        self::assertSame(2.0, SliderScale::snap(2.0000000003, $this->hatch, 0.5, 1));
        self::assertSame(3.0, SliderScale::snap(3.2, $this->hatch, 0.5, 1));
        self::assertSame(24.0, SliderScale::snap(25.0, $this->hatch, 0.5, 1));
    }

    public function test_palworld_hatch_time_uses_the_piecewise_scale(): void
    {
        $schema = (new JsonSchemaProvider(PluginPaths::schemasDirectory()))->find('palworld');
        self::assertNotNull($schema);
        $field = $schema->field('PalEggDefaultHatchingTime');
        self::assertNotNull($field);
        self::assertSame(0, $field->constraints['min']);
        self::assertSame(240, $field->constraints['max']);
        self::assertSame(0.5, $field->constraints['step']);
        self::assertSame($this->hatch, $field->constraints['scale']);

        foreach ([0.5, 1, 2] as $presetValue) {
            self::assertSame((float) $presetValue, SliderScale::snap((float) $presetValue, $field->constraints['scale'], 0.5, 1));
        }
    }
}
