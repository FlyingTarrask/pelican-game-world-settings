<?php

declare(strict_types=1);

namespace FlyingTarrask\GameWorldSettings\Storage;

use FlyingTarrask\GameWorldSettings\Exception\IniParseException;
use FlyingTarrask\GameWorldSettings\Schema\ValueComparer;

final class PalworldCodec
{
    public static function decode(string $codec, string $raw): mixed
    {
        return match ($codec) {
            'bool_true_false', 'bool_lower', 'bool_1_0' => self::decodeBool($raw),
            'integer' => self::decodeInt($raw),
            'float_fixed6', 'number' => self::decodeNumber($raw),
            'quoted_string' => self::decodeQuoted($raw),
            'enum', 'raw_string' => self::stripMatchingQuotes($raw),
            'paren_list' => self::decodeList($raw, false),
            'paren_list_quoted' => self::decodeList($raw, true),
            'auto' => self::decodeAuto($raw),
            default => throw new IniParseException('Unknown codec '.$codec.'.'),
        };
    }

    public static function encode(string $codec, mixed $value): string
    {
        return match ($codec) {
            'bool_true_false' => ValueComparer::toBool($value) ? 'True' : 'False',
            'bool_lower' => ValueComparer::toBool($value) ? 'true' : 'false',
            'bool_1_0' => ValueComparer::toBool($value) ? '1' : '0',
            'integer' => self::encodeInt($value),
            'float_fixed6' => self::encodeFixed($value, 6),
            'number' => self::encodeNumber($value),
            'quoted_string' => self::quote(self::stringValue($value)),
            'enum' => self::encodeEnum($value),
            'raw_string' => self::encodeRaw($value),
            'paren_list' => self::encodeList($value, false),
            'paren_list_quoted' => self::encodeList($value, true),
            'auto' => self::encodeAuto($value),
            default => throw new IniParseException('Unknown codec '.$codec.'.'),
        };
    }

    private static function decodeBool(string $raw): bool
    {
        $text = strtolower(self::stripMatchingQuotes($raw));

        if (in_array($text, ['true', '1', 'yes'], true)) {
            return true;
        }

        if (in_array($text, ['false', '0', 'no'], true)) {
            return false;
        }

        throw new IniParseException('Expected a boolean, got '.$raw.'.');
    }

    private static function decodeInt(string $raw): int
    {
        $text = self::stripMatchingQuotes($raw);

        if (preg_match('/^-?\d+$/', $text) !== 1) {
            throw new IniParseException('Expected an integer, got '.$raw.'.');
        }

        return (int) $text;
    }

    private static function decodeNumber(string $raw): int|float
    {
        $text = self::stripMatchingQuotes($raw);

        if (!is_numeric($text)) {
            throw new IniParseException('Expected a number, got '.$raw.'.');
        }

        if (preg_match('/^-?\d+$/', $text) === 1) {
            return (int) $text;
        }

        return (float) $text;
    }

    private static function decodeQuoted(string $raw): string
    {
        if ($raw === '') {
            return '';
        }

        if (!str_starts_with($raw, '"')) {
            return $raw;
        }

        return self::unquote($raw);
    }

    /** @return list<string> */
    private static function decodeList(string $raw, bool $quoted): array
    {
        if ($raw === '') {
            return [];
        }

        if (!str_starts_with($raw, '(') || !str_ends_with($raw, ')')) {
            throw new IniParseException('Expected a parenthesized list, got '.$raw.'.');
        }

        $body = substr($raw, 1, -1);
        if (trim($body) === '') {
            return [];
        }

        $items = [];
        foreach (self::splitCommas($body) as $part) {
            $part = trim($part);
            if ($part === '') {
                continue;
            }

            $items[] = $quoted || str_starts_with($part, '"') ? self::decodeQuoted($part) : $part;
        }

        return $items;
    }

    private static function decodeAuto(string $raw): mixed
    {
        if ($raw === '') {
            return '';
        }

        if (in_array($raw, ['True', 'False'], true)) {
            return $raw === 'True';
        }

        if (str_starts_with($raw, '"')) {
            return self::decodeQuoted($raw);
        }

        if (str_starts_with($raw, '(')) {
            return self::decodeList($raw, false);
        }

        if (is_numeric($raw)) {
            return self::decodeNumber($raw);
        }

        return $raw;
    }

    private static function encodeInt(mixed $value): string
    {
        if (is_bool($value) || !is_numeric($value)) {
            throw new IniParseException('Expected an integer value.');
        }

        $number = (float) $value;
        if (!is_finite($number) || floor($number) !== $number) {
            throw new IniParseException('Expected an integer value.');
        }

        return (string) (int) $number;
    }

    private static function encodeFixed(mixed $value, int $precision): string
    {
        if (is_bool($value) || !is_numeric($value)) {
            throw new IniParseException('Expected a numeric value.');
        }

        $number = (float) $value;
        if (!is_finite($number)) {
            throw new IniParseException('Expected a numeric value.');
        }

        return number_format($number, $precision, '.', '');
    }

    private static function encodeNumber(mixed $value): string
    {
        if (is_int($value)) {
            return (string) $value;
        }

        if (is_float($value) || (is_string($value) && is_numeric($value))) {
            $number = (float) $value;
            if (floor($number) === $number && abs($number) < 1e15) {
                return (string) (int) $number;
            }

            $text = rtrim(rtrim(number_format($number, 6, '.', ''), '0'), '.');

            return $text === '' || $text === '-' ? '0' : $text;
        }

        throw new IniParseException('Expected a numeric value.');
    }

    private static function encodeEnum(mixed $value): string
    {
        $text = self::stringValue($value);

        if (preg_match('/^[A-Za-z0-9_+\-.]+$/', $text) !== 1) {
            throw new IniParseException('Enum value contains characters that would break OptionSettings.');
        }

        return $text;
    }

    private static function encodeRaw(mixed $value): string
    {
        $text = self::stringValue($value);

        if (preg_match('/[,"()\\\\\r\n]/', $text) === 1) {
            return self::quote($text);
        }

        return $text;
    }

    private static function encodeList(mixed $value, bool $quoted): string
    {
        if ($value === null || $value === '') {
            $value = [];
        }

        if (!is_array($value)) {
            throw new IniParseException('Expected a list value.');
        }

        $items = [];
        foreach ($value as $item) {
            $text = self::stringValue($item);
            if ($quoted) {
                $items[] = self::quote($text);
                continue;
            }

            if (preg_match('/^[A-Za-z0-9_+\-.]+$/', $text) !== 1) {
                throw new IniParseException('List item contains characters that would break OptionSettings.');
            }

            $items[] = $text;
        }

        return '('.implode(',', $items).')';
    }

    private static function encodeAuto(mixed $value): string
    {
        if (is_bool($value)) {
            return $value ? 'True' : 'False';
        }

        if (is_array($value)) {
            return self::encodeList($value, false);
        }

        if (is_int($value)) {
            return (string) $value;
        }

        if (is_float($value)) {
            return self::encodeFixed($value, 6);
        }

        return self::encodeRaw($value);
    }

    private static function stringValue(mixed $value): string
    {
        if (is_string($value)) {
            return $value;
        }

        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }

        if (is_bool($value)) {
            return $value ? 'True' : 'False';
        }

        throw new IniParseException('Expected a scalar value.');
    }

    private static function quote(string $value): string
    {
        return '"'.str_replace(['\\', '"'], ['\\\\', '\\"'], $value).'"';
    }

    private static function unquote(string $raw): string
    {
        if (strlen($raw) < 2 || !str_starts_with($raw, '"') || !str_ends_with($raw, '"')) {
            throw new IniParseException('Unterminated quoted string.');
        }

        $body = substr($raw, 1, -1);
        $out = '';
        $escape = false;
        $length = strlen($body);

        for ($i = 0; $i < $length; $i++) {
            $char = $body[$i];

            if ($escape) {
                $out .= $char;
                $escape = false;
                continue;
            }

            if ($char === '\\') {
                $escape = true;
                continue;
            }

            $out .= $char;
        }

        if ($escape) {
            throw new IniParseException('Dangling escape in a quoted string.');
        }

        return $out;
    }

    private static function stripMatchingQuotes(string $raw): string
    {
        if (strlen($raw) >= 2 && str_starts_with($raw, '"') && str_ends_with($raw, '"')) {
            return self::unquote($raw);
        }

        return $raw;
    }

    /** @return list<string> */
    private static function splitCommas(string $body): array
    {
        $parts = [];
        $buf = '';
        $quote = false;
        $escape = false;
        $length = strlen($body);

        for ($i = 0; $i < $length; $i++) {
            $char = $body[$i];

            if ($quote) {
                $buf .= $char;
                if ($escape) {
                    $escape = false;
                    continue;
                }

                if ($char === '\\') {
                    $escape = true;
                    continue;
                }

                if ($char === '"') {
                    $quote = false;
                }

                continue;
            }

            if ($char === '"') {
                $quote = true;
                $buf .= $char;
                continue;
            }

            if ($char === ',') {
                $parts[] = $buf;
                $buf = '';
                continue;
            }

            $buf .= $char;
        }

        if ($quote) {
            throw new IniParseException('Unterminated string inside a list.');
        }

        $parts[] = $buf;

        return $parts;
    }
}
