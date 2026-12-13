<?php

declare(strict_types=1);

namespace FlyingTarrask\GameWorldSettings\Form;

/**
 * Piecewise slider scale.
 *
 * Filament 5.12 builds the noUiSlider range as min, then nonLinearPoints, then max
 * (packages/forms/resources/js/components/slider.js). Intermediate stops are therefore
 * the only entries passed to Slider::nonLinearPoints(). A stop with a step becomes
 * [value, step], which noUiSlider applies until the next stop. The 0% step is the
 * slider's own step(); constraints.step remains the validation fallback.
 */
final class SliderScale
{
    /**
     * @param list<array{percent:int|float,value:int|float,step?:int|float}> $scale
     * @return array<string, int|float|array{0:int|float,1:int|float}>
     */
    public static function filamentPoints(array $scale): array
    {
        $points = [];

        foreach ($scale as $point) {
            $percent = (float) $point['percent'];
            if ($percent <= 0.0 || $percent >= 100.0) {
                continue;
            }

            $value = $point['value'];
            $value = is_int($value) ? $value : (float) $value;
            if (isset($point['step'])) {
                $step = $point['step'];
                $points[self::percentKey($percent)] = [
                    $value,
                    is_int($step) ? $step : (float) $step,
                ];
                continue;
            }

            $points[self::percentKey($percent)] = $value;
        }

        return $points;
    }

    /**
     * @param list<array{percent:int|float,value:int|float,step?:int|float}> $scale
     */
    public static function firstStep(array $scale, ?float $fallback): ?float
    {
        $first = $scale[0] ?? null;
        if (is_array($first) && isset($first['step'])) {
            return (float) $first['step'];
        }

        return $fallback;
    }

    /**
     * Snap to the segment step using the segment start as the origin, then round
     * to the field precision so 0.5, 1 and 2 do not pick up binary noise.
     *
     * @param list<array{percent:int|float,value:int|float,step?:int|float}> $scale
     */
    public static function snap(float $value, array $scale, ?float $fallbackStep, ?int $precision): float
    {
        if ($scale === []) {
            return $precision === null ? $value : round($value, $precision);
        }

        $minimum = (float) $scale[0]['value'];
        $maximum = (float) $scale[array_key_last($scale)]['value'];
        $value = min($maximum, max($minimum, $value));
        $start = $minimum;
        $step = $fallbackStep;
        $last = count($scale) - 1;

        for ($index = 0; $index < $last; $index++) {
            $segmentStart = (float) $scale[$index]['value'];
            $segmentEnd = (float) $scale[$index + 1]['value'];
            $segmentStep = isset($scale[$index]['step']) ? (float) $scale[$index]['step'] : $fallbackStep;
            if ($value <= $segmentEnd || $index === $last - 1) {
                $start = $segmentStart;
                $step = $segmentStep;
                break;
            }
        }

        if ($step !== null && $step > 0.0) {
            $steps = (int) round(($value - $start) / $step);
            $value = $start + ($steps * $step);
            $value = min($maximum, max($minimum, $value));
        }

        return $precision === null ? $value : round($value, $precision);
    }

    private static function percentKey(float $percent): string
    {
        $text = rtrim(rtrim(number_format($percent, 4, '.', ''), '0'), '.');

        return $text.'%';
    }
}
