<?php

declare(strict_types=1);

namespace FlyingTarrask\GameWorldSettings\Storage;

use FlyingTarrask\GameWorldSettings\Exception\IniParseException;

/**
 * Reads and writes a single OptionSettings=(...) tuple without dropping unknown keys.
 * Official key spellings, including upstream typos, are kept exactly as stored.
 */
final class PalworldIniParser
{
    public function parse(string $contents, string $section, string $wrapper, bool $strict = false): PalworldIniDocument
    {
        if (trim($contents) === '') {
            return PalworldIniDocument::empty($section, $wrapper);
        }

        $found = $this->locate($contents, $section, $wrapper);

        if ($found === null) {
            throw new IniParseException('Could not find '.$wrapper.'=(...) in the settings file.');
        }

        if ($strict && $this->findSection($contents, $section) === null) {
            throw new IniParseException('Missing INI section ['.$section.'].');
        }

        $body = substr($contents, $found['open'] + 1, $found['close'] - $found['open'] - 1);
        [$entries, $trailingComma] = $this->splitPairs($body);

        return new PalworldIniDocument(
            before: substr($contents, 0, $found['keyStart']),
            after: substr($contents, $found['close'] + 1),
            entries: $entries,
            section: $section,
            wrapper: $wrapper,
            existed: true,
            raw: $contents,
            trailingComma: $trailingComma,
        );
    }

    public function serialize(PalworldIniDocument $document): string
    {
        $parts = [];
        foreach ($document->entries as $entry) {
            $parts[] = $entry['key'].'='.$entry['raw'];
        }

        $trailing = $document->trailingComma && $parts !== [] ? ',' : '';
        $tuple = $document->wrapper.'=('.implode(',', $parts).$trailing.')';

        if (!$document->existed && $document->before === '' && $document->after === '') {
            return '['.$document->section.']'."\n".$tuple."\n";
        }

        return $document->before.$tuple.$document->after;
    }

    /**
     * @param array<string, string> $rawByKey keys to replace or append; other entries stay verbatim
     * @param list<string> $lockedKeys
     */
    public function applyRaw(PalworldIniDocument $document, array $rawByKey, array $lockedKeys): PalworldIniDocument
    {
        $locked = array_fill_keys($lockedKeys, true);
        $entries = $document->entries;
        $index = [];

        foreach ($entries as $i => $entry) {
            if (!isset($index[$entry['key']])) {
                $index[$entry['key']] = $i;
            }
        }

        foreach ($rawByKey as $key => $raw) {
            if (isset($locked[$key])) {
                continue;
            }

            if (isset($index[$key])) {
                $entries[$index[$key]]['raw'] = $raw;
                continue;
            }

            $entries[] = ['key' => $key, 'raw' => $raw];
        }

        return new PalworldIniDocument(
            $document->before,
            $document->after,
            $entries,
            $document->section,
            $document->wrapper,
            $document->existed,
            $document->raw,
            $document->trailingComma,
        );
    }

    /** @return array{keyStart:int,open:int,close:int}|null */
    private function locate(string $contents, string $section, string $wrapper): ?array
    {
        $sectionAt = $this->findSection($contents, $section);

        if ($sectionAt !== null) {
            $end = $this->sectionEnd($contents, $sectionAt);
            $found = $this->findAssignment($contents, $wrapper, $sectionAt, $end);
            if ($found !== null) {
                return $found;
            }
        }

        return $this->findAssignment($contents, $wrapper, 0, strlen($contents));
    }

    private function findSection(string $contents, string $section): ?int
    {
        $needle = '['.$section.']';
        $offset = 0;
        $length = strlen($contents);

        while ($offset < $length) {
            $at = strpos($contents, $needle, $offset);
            if ($at === false) {
                return null;
            }

            $lineStart = $at === 0 || $contents[$at - 1] === "\n" || $contents[$at - 1] === "\r";
            $after = $at + strlen($needle);
            $lineEnd = $after >= $length || $this->isSpace($contents[$after]);

            if ($lineStart && $lineEnd) {
                return $at;
            }

            $offset = $at + 1;
        }

        return null;
    }

    private function sectionEnd(string $contents, int $sectionAt): int
    {
        $length = strlen($contents);
        $lineEnd = strpos($contents, "\n", $sectionAt);
        $offset = $lineEnd === false ? $length : $lineEnd + 1;

        while ($offset < $length) {
            if ($contents[$offset] === '[') {
                return $offset;
            }

            $next = strpos($contents, "\n", $offset);
            if ($next === false) {
                return $length;
            }

            $offset = $next + 1;
        }

        return $length;
    }

    /** @return array{keyStart:int,open:int,close:int}|null */
    private function findAssignment(string $contents, string $wrapper, int $from, int $to): ?array
    {
        $pos = $from;

        while ($pos < $to) {
            $found = strpos($contents, $wrapper, $pos);
            if ($found === false || $found >= $to) {
                return null;
            }

            if ($found > 0 && !$this->isSpace($contents[$found - 1])) {
                $pos = $found + 1;
                continue;
            }

            $i = $found + strlen($wrapper);
            while ($i < $to && $this->isSpace($contents[$i])) {
                $i++;
            }

            if ($i >= $to || $contents[$i] !== '=') {
                $pos = $found + 1;
                continue;
            }

            $i++;
            while ($i < $to && $this->isSpace($contents[$i])) {
                $i++;
            }

            if ($i >= $to || $contents[$i] !== '(') {
                $pos = $found + 1;
                continue;
            }

            return [
                'keyStart' => $found,
                'open' => $i,
                'close' => $this->matchingParen($contents, $i, $to),
            ];
        }

        return null;
    }

    private function matchingParen(string $contents, int $open, int $limit): int
    {
        $depth = 0;
        $quote = false;
        $escape = false;
        $length = min(strlen($contents), $limit);

        for ($i = $open; $i < $length; $i++) {
            $char = $contents[$i];

            if ($quote) {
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
                continue;
            }

            if ($char === '(') {
                $depth++;
                continue;
            }

            if ($char === ')') {
                $depth--;
                if ($depth === 0) {
                    return $i;
                }
            }
        }

        throw new IniParseException('Unbalanced OptionSettings parentheses or an unterminated string.');
    }

    /**
     * @return array{0: list<array{key:string,raw:string}>, 1: bool}
     */
    private function splitPairs(string $body): array
    {
        $parts = $this->splitTop($body);
        $trailingComma = false;
        if (count($parts) > 1 && trim($parts[array_key_last($parts)]) === '') {
            $trailingComma = true;
            array_pop($parts);
        }

        $entries = [];
        $seen = [];

        foreach ($parts as $part) {
            if (trim($part) === '') {
                continue;
            }

            $eq = strpos($part, '=');
            if ($eq === false) {
                throw new IniParseException('OptionSettings entry is missing "=".');
            }

            $key = trim(substr($part, 0, $eq));
            $raw = trim(substr($part, $eq + 1));

            if ($key === '' || preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $key) !== 1) {
                throw new IniParseException('Invalid OptionSettings key.');
            }

            if (isset($seen[$key])) {
                throw new IniParseException('Duplicate OptionSettings key '.$key.'.');
            }

            $seen[$key] = true;
            $entries[] = ['key' => $key, 'raw' => $raw];
        }

        return [$entries, $trailingComma];
    }

    /** @return list<string> */
    private function splitTop(string $body): array
    {
        $parts = [];
        $buf = '';
        $depth = 0;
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

            if ($char === '(') {
                $depth++;
                $buf .= $char;
                continue;
            }

            if ($char === ')') {
                $depth--;
                if ($depth < 0) {
                    throw new IniParseException('Unbalanced parentheses inside OptionSettings.');
                }
                $buf .= $char;
                continue;
            }

            if ($char === ',' && $depth === 0) {
                $parts[] = $buf;
                $buf = '';
                continue;
            }

            $buf .= $char;
        }

        if ($quote || $depth !== 0) {
            throw new IniParseException('Unbalanced quotes or parentheses inside OptionSettings.');
        }

        $parts[] = $buf;

        return $parts;
    }

    private function isSpace(string $char): bool
    {
        return $char === ' ' || $char === "\t" || $char === "\n" || $char === "\r" || $char === "\f";
    }
}
