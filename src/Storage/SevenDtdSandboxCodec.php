<?php

declare(strict_types=1);

namespace FlyingTarrask\GameWorldSettings\Storage;

use FlyingTarrask\GameWorldSettings\Exception\IniParseException;
use FlyingTarrask\GameWorldSettings\Support\PluginPaths;

/**
 * 7 Days to Die V3 SandboxCode.
 *
 * The encoding is the one documented by BoQsc/7dtd-sandbox-code-tools (MIT):
 * a version letter (A), then 3-letter blocks. The first two letters are the
 * option id in base 26 (A=0) and the third letter is the value index.
 * See THIRD-PARTY-NOTICES.
 */
final class SevenDtdSandboxCodec
{
    /** @param list<array<string, mixed>> $options */
    public function __construct(private readonly array $options)
    {
    }

    public static function fromCatalog(?string $relativePath = null): self
    {
        $relative = $relativePath !== null && $relativePath !== ''
            ? $relativePath
            : 'schemas/catalogs/7dtd-sandbox-options.json';
        $path = PluginPaths::root().'/'.ltrim($relative, '/');
        $decoded = json_decode((string) file_get_contents($path), true);
        if (!is_array($decoded)) {
            throw new IniParseException('Sandbox option catalog is missing or invalid.');
        }

        $options = [];
        foreach ($decoded as $option) {
            if (is_array($option)) {
                $options[] = $option;
            }
        }

        return new self($options);
    }

    /** @return array<string, string> property => value, including catalog defaults */
    public function values(string $code): array
    {
        $present = [];
        foreach ($this->blocks($code) as $block) {
            if ($block['property'] !== null && $block['value'] !== null) {
                $present[$block['property']] = $block['value'];
            }
        }

        $values = [];
        foreach ($this->options as $option) {
            $property = (string) ($option['property'] ?? '');
            if ($property === '') {
                continue;
            }

            $values[$property] = $present[$property] ?? (string) ($option['default'] ?? '');
        }

        return $values;
    }

    /**
     * @param array<string, mixed> $updates property => value
     * @param list<string> $locked
     */
    public function encode(string $original, array $updates, array $locked, bool $preserveUnknown): string
    {
        $clean = $this->normalize($original);
        $version = $clean === '' ? 'A' : $clean[0];
        $body = $clean === '' ? '' : substr($clean, 1);
        if (strlen($body) % 3 !== 0) {
            throw new IniParseException('SandboxCode body length must be divisible by 3.');
        }

        $blocks = $body === '' ? [] : str_split($body, 3);
        $byCode = [];
        $byProperty = [];
        foreach ($this->options as $option) {
            $code = strtoupper((string) ($option['code'] ?? ''));
            $property = (string) ($option['property'] ?? '');
            if ($code !== '') {
                $byCode[$code] = $option;
            }
            if ($property !== '') {
                $byProperty[$property] = $option;
            }
        }

        foreach ($updates as $property => $rawValue) {
            if (in_array((string) $property, $locked, true)) {
                continue;
            }

            $option = $byProperty[(string) $property] ?? null;
            if ($option === null) {
                throw new IniParseException('Unknown sandbox setting '.$property.'.');
            }

            $index = $this->valueIndex($option, (string) $rawValue);
            $code = strtoupper((string) $option['code']);
            $next = $code.$this->letter($index);
            $isDefault = (string) $option['values'][$index] === (string) ($option['default'] ?? '');
            $found = false;

            foreach ($blocks as $position => $block) {
                if (substr($block, 0, 2) !== $code) {
                    continue;
                }

                $found = true;
                $current = $this->valueAt($option, $block[2]);
                if ($current === (string) $option['values'][$index]) {
                    break;
                }

                if ($isDefault) {
                    unset($blocks[$position]);
                } else {
                    $blocks[$position] = $next;
                }

                break;
            }

            if (!$found && !$isDefault) {
                $blocks[] = $next;
            }
        }

        $kept = [];
        foreach ($blocks as $block) {
            if (strlen($block) !== 3 || preg_match('/^[A-Z]{3}$/', $block) !== 1) {
                throw new IniParseException('Invalid SandboxCode block '.$block.'.');
            }

            $known = isset($byCode[substr($block, 0, 2)]);
            if (!$known && !$preserveUnknown) {
                continue;
            }

            $kept[] = $block;
        }

        return $version.implode('', $kept);
    }

    /** @return list<array{block:string, property:?string, value:?string, known:bool}> */
    public function blocks(string $code): array
    {
        $clean = $this->normalize($code);
        if ($clean === '') {
            return [];
        }

        $body = substr($clean, 1);
        if (strlen($body) % 3 !== 0) {
            throw new IniParseException('SandboxCode body length must be divisible by 3.');
        }

        $byCode = [];
        foreach ($this->options as $option) {
            $byCode[strtoupper((string) ($option['code'] ?? ''))] = $option;
        }

        $rows = [];
        foreach (str_split($body, 3) as $block) {
            if (preg_match('/^[A-Z]{3}$/', $block) !== 1) {
                throw new IniParseException('SandboxCode may only contain A-Z letters.');
            }

            $option = $byCode[substr($block, 0, 2)] ?? null;
            $value = null;
            if (is_array($option)) {
                $index = ord($block[2]) - 65;
                $values = $option['values'] ?? [];
                $value = is_array($values) && array_key_exists($index, $values) ? (string) $values[$index] : null;
            }

            $rows[] = [
                'block' => $block,
                'property' => is_array($option) ? (string) ($option['property'] ?? '') : null,
                'value' => $value,
                'known' => is_array($option),
            ];
        }

        return $rows;
    }

    private function normalize(string $code): string
    {
        $clean = strtoupper((string) preg_replace('/\s+/', '', $code));
        if ($clean === '') {
            return '';
        }

        if (preg_match('/^[A-Z]+$/', $clean) !== 1) {
            throw new IniParseException('SandboxCode may only contain A-Z letters and whitespace.');
        }

        return $clean;
    }

    /** @param array<string, mixed> $option */
    private function valueIndex(array $option, string $wanted): int
    {
        $values = $option['values'] ?? [];
        if (!is_array($values)) {
            throw new IniParseException('Sandbox option has no values.');
        }

        foreach ($values as $index => $value) {
            $text = (string) $value;
            if ($text === $wanted || strcasecmp($text, $wanted) === 0) {
                return (int) $index;
            }

            if (is_numeric($text) && is_numeric($wanted) && (float) $text === (float) $wanted) {
                return (int) $index;
            }
        }

        throw new IniParseException('Value '.$wanted.' is not allowed for '.$option['property'].'.');
    }

    /** @param array<string, mixed> $option */
    private function valueAt(array $option, string $letter): ?string
    {
        $index = ord($letter) - 65;
        $values = $option['values'] ?? [];

        return is_array($values) && array_key_exists($index, $values) ? (string) $values[$index] : null;
    }

    private function letter(int $index): string
    {
        if ($index < 0 || $index > 25) {
            throw new IniParseException('Sandbox value index is outside A-Z.');
        }

        return chr(65 + $index);
    }
}
