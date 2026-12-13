<?php

declare(strict_types=1);

namespace FlyingTarrask\GameWorldSettings\Storage;

/**
 * Replaces property values inside serverconfig.xml without reformatting the rest of the file.
 */
final class XmlPropertyEditor
{
    /**
     * @return array<string, string> property name => decoded value
     */
    public function values(string $xml, string $element = 'property', string $nameAttribute = 'name', string $valueAttribute = 'value'): array
    {
        $values = [];
        foreach ($this->tags($xml, $element, $valueAttribute) as $tag) {
            $name = $tag['attributes'][$nameAttribute] ?? null;
            if (!is_string($name) || $name === '' || $tag['valueRaw'] === null) {
                continue;
            }

            $values[$name] = $this->unescape($tag['valueRaw']);
        }

        return $values;
    }

    /**
     * @param array<string, string> $updates name => new decoded value
     * @param list<string> $locked
     */
    public function replace(
        string $xml,
        array $updates,
        array $locked = [],
        string $element = 'property',
        string $nameAttribute = 'name',
        string $valueAttribute = 'value',
    ): string {
        if ($xml === '') {
            $xml = "<ServerSettings>\n</ServerSettings>\n";
        }

        $replacements = [];
        $seen = [];

        foreach ($this->tags($xml, $element, $valueAttribute) as $tag) {
            $name = $tag['attributes'][$nameAttribute] ?? null;
            if (!is_string($name) || !array_key_exists($name, $updates) || in_array($name, $locked, true)) {
                continue;
            }

            $seen[$name] = true;
            $encoded = $this->escape($updates[$name]);
            if ($encoded === $tag['valueRaw'] || $tag['valueStart'] === null || $tag['valueEnd'] === null) {
                continue;
            }

            $replacements[] = [$tag['valueStart'], $tag['valueEnd'], $encoded];
        }

        usort($replacements, static fn (array $left, array $right): int => $right[0] <=> $left[0]);
        foreach ($replacements as [$start, $end, $encoded]) {
            $xml = substr($xml, 0, $start).$encoded.substr($xml, $end);
        }

        foreach ($updates as $name => $value) {
            if (isset($seen[$name]) || in_array($name, $locked, true)) {
                continue;
            }

            $xml = $this->append($xml, $element, $nameAttribute, $valueAttribute, $name, $value);
        }

        return $xml;
    }

    public function escape(string $value): string
    {
        return str_replace(
            ['&', '"', '<', '>'],
            ['&amp;', '&quot;', '&lt;', '&gt;'],
            $value,
        );
    }

    public function unescape(string $value): string
    {
        return html_entity_decode($value, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }

    /**
     * @return list<array{attributes: array<string, string>, valueRaw: ?string, valueStart: ?int, valueEnd: ?int}>
     */
    private function tags(string $xml, string $element, string $valueAttribute): array
    {
        $tags = [];
        $length = strlen($xml);
        $pattern = '/<'.preg_quote($element, '/').'\b/A';

        for ($i = 0; $i < $length; $i++) {
            if (substr($xml, $i, 4) === '<!--') {
                $end = strpos($xml, '-->', $i);
                $i = $end === false ? $length : $end + 2;
                continue;
            }

            if ($xml[$i] !== '<' || preg_match($pattern, $xml, $matches, 0, $i) !== 1) {
                continue;
            }

            $end = $this->tagEnd($xml, $i);
            $chunk = substr($xml, $i, $end - $i + 1);
            $tags[] = $this->attributes($chunk, $i, $valueAttribute);
            $i = $end;
        }

        return $tags;
    }

    private function tagEnd(string $xml, int $start): int
    {
        $quote = false;
        $length = strlen($xml);
        for ($i = $start; $i < $length; $i++) {
            $char = $xml[$i];
            if ($char === '"') {
                $quote = !$quote;
                continue;
            }

            if (!$quote && $char === '>') {
                return $i;
            }
        }

        return $length - 1;
    }

    /**
     * @return array{attributes: array<string, string>, valueRaw: ?string, valueStart: ?int, valueEnd: ?int}
     */
    private function attributes(string $chunk, int $base, string $valueAttribute): array
    {
        $attributes = [];
        $valueRaw = null;
        $valueStart = null;
        $valueEnd = null;

        if (preg_match_all('/([A-Za-z_:][\w:.-]*)\s*=\s*"([^"]*)"/', $chunk, $matches, PREG_OFFSET_CAPTURE) !== false) {
            foreach ($matches[1] as $index => $name) {
                $raw = $matches[2][$index][0];
                $attributes[$name[0]] = $this->unescape($raw);
                if ($name[0] === $valueAttribute) {
                    $valueRaw = $raw;
                    $valueStart = $base + $matches[2][$index][1];
                    $valueEnd = $valueStart + strlen($raw);
                }
            }
        }

        return [
            'attributes' => $attributes,
            'valueRaw' => $valueRaw,
            'valueStart' => $valueStart,
            'valueEnd' => $valueEnd,
        ];
    }

    private function append(string $xml, string $element, string $nameAttribute, string $valueAttribute, string $name, string $value): string
    {
        $line = '<'.$element.' '.$nameAttribute.'="'.$this->escape($name).'" '.$valueAttribute.'="'.$this->escape($value).'"/>';
        $close = '</ServerSettings>';
        $at = strrpos($xml, $close);
        if ($at === false) {
            return rtrim($xml)."\n".$line."\n";
        }

        return substr($xml, 0, $at).$line."\n".substr($xml, $at);
    }
}
