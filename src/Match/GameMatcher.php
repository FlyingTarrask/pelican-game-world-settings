<?php

declare(strict_types=1);

namespace FlyingTarrask\GameWorldSettings\Match;

use FlyingTarrask\GameWorldSettings\Exception\SchemaException;
use FlyingTarrask\GameWorldSettings\Schema\GameSchema;

/**
 * Admin egg_id / egg UUID mappings win. Otherwise any match signal is enough:
 * egg tags, egg name, startup command, docker image, or a probe file.
 */
final class GameMatcher
{
    /**
     * @param list<GameSchema> $schemas
     * @param list<array{egg_id?:string,egg_uuid?:string,schema_id?:string}> $mappings
     * @param null|callable(list<string>): list<string> $probe
     */
    public function match(
        array $schemas,
        ServerFingerprint $server,
        array $mappings,
        ?callable $probe = null,
        bool $strict = false,
    ): ?GameSchema {
        $byId = [];
        foreach ($schemas as $schema) {
            $byId[$schema->id] = $schema;
        }

        foreach ($mappings as $mapping) {
            if (!$this->mappingMatchesEgg($mapping, $server)) {
                continue;
            }

            $schemaId = trim((string) ($mapping['schema_id'] ?? ''));
            if ($schemaId === '') {
                continue;
            }

            return $byId[$schemaId] ?? null;
        }

        $best = null;
        $bestScore = 0;

        foreach ($schemas as $schema) {
            $score = $this->score($schema, $server, false, $strict);
            if ($score > $bestScore) {
                $best = $schema;
                $bestScore = $score;
            }
        }

        if ($bestScore > 0) {
            return $best;
        }

        $wanted = [];
        foreach ($schemas as $schema) {
            foreach ($schema->match['probeFiles'] ?? [] as $path) {
                if (is_string($path) && $path !== '') {
                    $wanted[] = $path;
                }
            }
        }

        if ($wanted === []) {
            return null;
        }

        $existing = $server->existingFiles;
        if ($existing === null) {
            if ($probe === null) {
                return null;
            }

            $existing = $probe(array_values(array_unique($wanted)));
        }

        $probed = $server->withExistingFiles($existing);
        $best = null;
        $bestScore = 0;

        foreach ($schemas as $schema) {
            $score = $this->score($schema, $probed, true, $strict);
            if ($score > $bestScore) {
                $best = $schema;
                $bestScore = $score;
            }
        }

        return $bestScore > 0 ? $best : null;
    }

    /** @param array{egg_id?:string,egg_uuid?:string,schema_id?:string} $mapping */
    private function mappingMatchesEgg(array $mapping, ServerFingerprint $server): bool
    {
        $eggId = trim((string) ($mapping['egg_id'] ?? ''));
        $eggUuid = trim((string) ($mapping['egg_uuid'] ?? ''));

        if ($eggId === '' && $eggUuid === '') {
            return false;
        }

        if ($eggId !== '' && (string) $server->eggId !== $eggId) {
            return false;
        }

        if ($eggUuid !== '' && strcasecmp($eggUuid, (string) $server->eggUuid) !== 0) {
            return false;
        }

        return true;
    }

    private function score(GameSchema $schema, ServerFingerprint $server, bool $includeProbe, bool $strict): int
    {
        $match = $schema->match;
        $score = 0;

        $tags = $match['eggTags'] ?? [];
        if (is_array($tags)) {
            $have = array_map(strval(...), $server->eggTags);
            foreach ($tags as $tag) {
                if (is_string($tag) && in_array($tag, $have, true)) {
                    $score++;
                    break;
                }
            }
        }

        if ($this->anyPattern($match['eggNamePatterns'] ?? [], $server->eggName, $strict)) {
            $score++;
        }

        if ($this->anyPattern($match['startupPatterns'] ?? [], $server->startup, $strict)) {
            $score++;
        }

        if ($this->anyPattern($match['dockerImagePatterns'] ?? [], $server->dockerImage, $strict)) {
            $score++;
        }

        if ($includeProbe && is_array($server->existingFiles)) {
            $have = array_fill_keys($server->existingFiles, true);
            foreach ($match['probeFiles'] ?? [] as $path) {
                if (is_string($path) && isset($have[$path])) {
                    $score++;
                    break;
                }
            }
        }

        return $score;
    }

    private function anyPattern(mixed $patterns, string $subject, bool $strict): bool
    {
        if (!is_array($patterns) || $subject === '') {
            return false;
        }

        foreach ($patterns as $pattern) {
            if (!is_string($pattern) || $pattern === '') {
                continue;
            }

            $delimiter = str_contains($pattern, '~') ? '#' : '~';
            $wrapped = $delimiter.str_replace($delimiter, '\\'.$delimiter, $pattern).$delimiter;
            $result = @preg_match($wrapped, $subject);

            if ($result === false) {
                if ($strict) {
                    throw new SchemaException('Invalid match pattern: '.$pattern);
                }

                continue;
            }

            if ($result === 1) {
                return true;
            }
        }

        return false;
    }
}
