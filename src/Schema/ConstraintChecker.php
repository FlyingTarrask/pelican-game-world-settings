<?php

declare(strict_types=1);

namespace FlyingTarrask\GameWorldSettings\Schema;

use FlyingTarrask\GameWorldSettings\Exception\ConstraintException;

final class ConstraintChecker
{
    public static function assert(Field $field, mixed $value): void
    {
        $constraints = $field->constraints;

        if (in_array($field->type, ['slider', 'number'], true)) {
            if (is_bool($value) || !is_numeric($value)) {
                throw new ConstraintException($field->id.' must be a number.');
            }

            $number = (float) $value;

            if (isset($constraints['min']) && $number < (float) $constraints['min']) {
                throw new ConstraintException($field->id.' is below the minimum.');
            }

            if (isset($constraints['max']) && $number > (float) $constraints['max']) {
                throw new ConstraintException($field->id.' is above the maximum.');
            }
        }

        if ($field->type === 'select') {
            if (!(bool) ($constraints['allowCustom'] ?? false) && !self::matchesOption($constraints, $value)) {
                throw new ConstraintException($field->id.' is not one of the allowed options.');
            }
        }

        if ($field->type === 'multiselect') {
            if (!is_array($value)) {
                throw new ConstraintException($field->id.' must be a list.');
            }

            foreach ($value as $item) {
                if (!self::matchesOption($constraints, $item)) {
                    throw new ConstraintException($field->id.' contains a value that is not allowed.');
                }
            }
        }

        if (in_array($field->type, ['text', 'readonly'], true) && is_string($value)) {
            if (isset($constraints['maxLength']) && strlen($value) > (int) $constraints['maxLength']) {
                throw new ConstraintException($field->id.' is too long.');
            }

            if (isset($constraints['pattern']) && is_string($constraints['pattern'])) {
                $delimited = '#'.str_replace('#', '\#', $constraints['pattern']).'#';
                $matched = @preg_match($delimited, $value);

                if ($matched === false) {
                    throw new ConstraintException($field->id.' has an invalid pattern.');
                }

                if ($matched !== 1) {
                    throw new ConstraintException($field->id.' does not match the expected pattern.');
                }
            }
        }
    }

    /** @param array<string, mixed> $constraints */
    private static function matchesOption(array $constraints, mixed $value): bool
    {
        foreach ($constraints['options'] ?? [] as $option) {
            if (is_array($option) && array_key_exists('value', $option) && ValueComparer::same($option['value'], $value)) {
                return true;
            }
        }

        return false;
    }
}
