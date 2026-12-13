<?php

declare(strict_types=1);

namespace FlyingTarrask\GameWorldSettings\Env;

/**
 * Builds the env map the managedByEnv resolver reads.
 *
 * An explicit empty server value stays empty (the field stays editable).
 * A null server value falls back to the egg default, which is what Wings injects.
 */
final class EnvValues
{
    /**
     * @param list<array{env_variable?:string,server_value?:mixed,default_value?:mixed}> $rows
     * @return array<string, string|null>
     */
    public static function fromRows(array $rows): array
    {
        $env = [];

        foreach ($rows as $row) {
            $name = $row['env_variable'] ?? '';
            if (!is_string($name) || $name === '') {
                continue;
            }

            if (array_key_exists('server_value', $row) && $row['server_value'] !== null) {
                $env[$name] = is_scalar($row['server_value']) ? (string) $row['server_value'] : '';
                continue;
            }

            $default = $row['default_value'] ?? null;
            $env[$name] = $default === null || !is_scalar($default) ? null : (string) $default;
        }

        return $env;
    }
}
