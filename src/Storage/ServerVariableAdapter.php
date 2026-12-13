<?php

declare(strict_types=1);

namespace FlyingTarrask\GameWorldSettings\Storage;

use FlyingTarrask\GameWorldSettings\Exception\ConstraintException;
use FlyingTarrask\GameWorldSettings\Schema\StorageTarget;
use FlyingTarrask\GameWorldSettings\Schema\ValueComparer;
use FlyingTarrask\GameWorldSettings\Support\PathGuard;

/**
 * Reads and writes one dedicated egg variable. Never touches servers.startup.
 */
final class ServerVariableAdapter implements StorageAdapter
{
    public function __construct(
        private readonly StorageTarget $storage,
        private readonly ServerVariableGateway $variables,
    ) {
    }

    public function read(RemoteFileStore $files): StorageSnapshot
    {
        $name = $this->name();
        $record = $this->variables->read($name);
        $path = PathGuard::assertRelative('variables/'.$name);

        if (!$record->exists) {
            return new StorageSnapshot($path, false, '', new MapDocument([]), 'missing:'.$name);
        }

        $raw = (string) ($record->value ?? '');
        $reason = $record->userEditable ? null : 'locked:'.$name;

        return new StorageSnapshot($path, true, $raw, $this->document($raw), $reason);
    }

    public function render(
        StorageSnapshot $snapshot,
        array $logicalByKey,
        array $codecsByKey,
        array $lockedKeys,
        bool $strict,
    ): string {
        $kind = $this->storage->configString('valueKind', 'enum');
        $allow = $this->storage->configList('allowlist');

        if ($kind === 'flag_set') {
            $enabled = [];
            foreach ($allow as $token) {
                $turnedOn = in_array($token, $lockedKeys, true)
                    ? $this->isOn($snapshot, $token)
                    : (array_key_exists($token, $logicalByKey) && ValueComparer::toBool($logicalByKey[$token]));
                if ($turnedOn) {
                    $enabled[] = $token;
                }
            }

            foreach ($logicalByKey as $key => $value) {
                if (!in_array((string) $key, $allow, true) && ValueComparer::toBool($value)) {
                    throw new ConstraintException($key.' is not an allowed flag.');
                }
            }

            return implode($this->storage->configString('separator', ' '), $enabled);
        }

        $value = array_key_exists($this->name(), $logicalByKey)
            ? (string) $logicalByKey[$this->name()]
            : $snapshot->raw;

        if ($kind === 'free') {
            foreach ($allow as $pattern) {
                $delimiter = str_contains($pattern, '~') ? '#' : '~';
                $wrapped = $delimiter.str_replace($delimiter, '\\'.$delimiter, $pattern).$delimiter;
                if (@preg_match($wrapped, $value) === 1) {
                    return $value;
                }
            }

            throw new ConstraintException($value.' does not match the allowlist for '.$this->name().'.');
        }

        if (!in_array($value, $allow, true)) {
            throw new ConstraintException($value.' is not an allowed value for '.$this->name().'.');
        }

        return $value;
    }

    public function decode(StorageSnapshot $snapshot, string $key, string $codec): mixed
    {
        $raw = (string) $snapshot->document->rawFor($key);
        if ($codec === 'bool_true_false' || $raw === 'True' || $raw === 'False') {
            return PalworldCodec::decode('bool_true_false', $raw);
        }

        return $raw;
    }

    public function write(RemoteFileStore $files, StorageSnapshot $snapshot, string $rendered): void
    {
        $this->variables->write($this->name(), $rendered);
    }

    private function name(): string
    {
        return $this->storage->configString('variableName');
    }

    private function document(string $raw): MapDocument
    {
        if ($this->storage->configString('valueKind', 'enum') !== 'flag_set') {
            return new MapDocument([$this->name() => $raw]);
        }

        $separator = $this->storage->configString('separator', ' ');
        $active = [];
        foreach (preg_split('/'.preg_quote($separator, '/').'/', trim($raw)) ?: [] as $token) {
            if ($token !== '') {
                $active[$token] = true;
            }
        }

        $entries = [];
        foreach ($this->storage->configList('allowlist') as $token) {
            $entries[$token] = isset($active[$token]) ? 'True' : 'False';
        }

        return new MapDocument($entries);
    }

    private function isOn(StorageSnapshot $snapshot, string $token): bool
    {
        $raw = $snapshot->document->rawFor($token);

        return $raw !== null && ValueComparer::toBool($raw);
    }
}
