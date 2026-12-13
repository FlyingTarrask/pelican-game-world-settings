<?php

declare(strict_types=1);

namespace FlyingTarrask\GameWorldSettings\BepInEx;

/**
 * Parses BepInEx cfg files and rewrites only setting values.
 * Comments, blank lines, and unknown lines stay in their original order.
 */
final class BepInExCfgParser
{
    public function parse(string $contents): BepInExCfgDocument
    {
        $newline = str_contains($contents, "\r\n") ? "\r\n" : "\n";
        $normalized = str_replace("\r\n", "\n", $contents);
        $normalized = str_replace("\r", "\n", $normalized);
        $endsWithNewline = str_ends_with($normalized, "\n");
        $body = $endsWithNewline ? substr($normalized, 0, -1) : $normalized;
        if ($body === '' && $endsWithNewline) {
            return new BepInExCfgDocument([['kind' => 'raw', 'text' => "\n"]], $contents, $newline);
        }

        $rows = $body === '' ? [] : explode("\n", $body);
        $lines = [];
        $section = '';
        $pending = [];

        foreach ($rows as $index => $row) {
            $ending = ($index < count($rows) - 1 || $endsWithNewline) ? "\n" : '';

            if (preg_match('/^\s*\[(.+)]\s*$/', $row, $sectionMatch) === 1) {
                foreach ($pending as $comment) {
                    $lines[] = $comment;
                }
                $pending = [];
                $section = trim($sectionMatch[1]);
                $lines[] = ['kind' => 'raw', 'text' => $row.$ending];
                continue;
            }

            if (preg_match('/^\s*[#;]/', $row) === 1 || trim($row) === '') {
                $pending[] = ['kind' => 'raw', 'text' => $row.$ending];
                continue;
            }

            if (preg_match('/^(\s*)([^=\s][^=]*?)(\s*=\s*)(.*?)(\s*)$/', $row, $setting) === 1) {
                $comments = $this->metadata($pending);
                $lines = array_merge($lines, $pending);
                $pending = [];
                $lines[] = [
                    'kind' => 'setting',
                    'section' => $section,
                    'key' => trim($setting[2]),
                    'prefix' => $setting[1],
                    'equals' => $setting[3],
                    'value' => $setting[4],
                    'suffix' => $setting[5].$ending,
                    'comments' => $comments,
                ];
                continue;
            }

            foreach ($pending as $comment) {
                $lines[] = $comment;
            }
            $pending = [];
            $lines[] = ['kind' => 'raw', 'text' => $row.$ending];
        }

        foreach ($pending as $comment) {
            $lines[] = $comment;
        }

        return new BepInExCfgDocument($lines, $contents, $newline);
    }

    /**
     * @param array<string, string> $values section and key joined with a null byte
     */
    public function apply(BepInExCfgDocument $document, array $values): BepInExCfgDocument
    {
        $lines = $document->lines;
        foreach ($lines as $index => $line) {
            if (($line['kind'] ?? '') !== 'setting') {
                continue;
            }

            $id = $line['section']."\0".$line['key'];
            if (!array_key_exists($id, $values) || $values[$id] === $line['value']) {
                continue;
            }

            $lines[$index]['value'] = $values[$id];
        }

        return new BepInExCfgDocument($lines, $document->raw, $document->newline);
    }

    public function serialize(BepInExCfgDocument $document): string
    {
        $text = '';
        foreach ($document->lines as $line) {
            if (($line['kind'] ?? '') === 'setting') {
                $text .= $line['prefix'].$line['key'].$line['equals'].$line['value'].$line['suffix'];
                continue;
            }

            $text .= (string) ($line['text'] ?? '');
        }

        if ($document->newline !== "\n") {
            $text = str_replace("\n", $document->newline, $text);
        }

        return $text;
    }

    /**
     * @param list<array<string, mixed>> $pending
     * @return array<string, mixed>
     */
    private function metadata(array $pending): array
    {
        $description = [];
        $type = 'String';
        $default = null;
        $min = null;
        $max = null;
        $options = [];

        foreach ($pending as $line) {
            $text = trim((string) ($line['text'] ?? ''));
            if (preg_match('/^#\s*Setting type:\s*(.+)$/i', $text, $match) === 1) {
                $type = trim($match[1]);
                continue;
            }

            if (preg_match('/^#\s*Default value:\s*(.*)$/i', $text, $match) === 1) {
                $default = trim($match[1]);
                continue;
            }

            if (preg_match('/^#\s*Acceptable value range:\s*From\s+(-?\d+(?:\.\d+)?)\s+to\s+(-?\d+(?:\.\d+)?)/i', $text, $match) === 1) {
                $min = (float) $match[1];
                $max = (float) $match[2];
                continue;
            }

            if (preg_match('/^#\s*Acceptable values:\s*(.+)$/i', $text, $match) === 1) {
                foreach (explode(',', $match[1]) as $option) {
                    $option = trim($option);
                    if ($option !== '') {
                        $options[] = $option;
                    }
                }
                continue;
            }

            if (preg_match('/^##\s*(.+)$/', $text, $match) === 1) {
                $description[] = trim($match[1]);
            }
        }

        return [
            'type' => $type,
            'description' => implode(' ', $description),
            'default' => $default,
            'min' => $min,
            'max' => $max,
            'options' => $options,
        ];
    }
}
