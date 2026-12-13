<?php

declare(strict_types=1);

namespace FlyingTarrask\GameWorldSettings\Schema;

final class EnvLock
{
    /**
     * @param list<string> $envs
     * @param array<string, string>|null $message
     */
    public function __construct(
        public readonly array $envs,
        public readonly string $behavior,
        public readonly ?array $message,
    ) {
    }

    /**
     * Accepts a string, a list of env names, one {env, behavior, message} object, or a list of those objects.
     *
     * @return list<self>
     */
    public static function listFrom(mixed $raw): array
    {
        if (is_string($raw) && $raw !== '') {
            return [new self([$raw], 'readonly', null)];
        }

        if (!is_array($raw) || $raw === []) {
            return [];
        }

        if (array_is_list($raw)) {
            if (is_string($raw[0])) {
                $names = [];
                foreach ($raw as $name) {
                    if (is_string($name) && $name !== '') {
                        $names[] = $name;
                    }
                }

                return $names === [] ? [] : [new self($names, 'readonly', null)];
            }

            $locks = [];
            foreach ($raw as $item) {
                if (is_array($item)) {
                    $locks[] = self::fromObject($item);
                }
            }

            return $locks;
        }

        return [self::fromObject($raw)];
    }

    /** @param array<string, mixed> $data */
    public static function fromObject(array $data): self
    {
        $env = $data['env'] ?? [];
        $names = is_string($env) ? [$env] : [];

        if (is_array($env)) {
            $names = [];
            foreach ($env as $name) {
                if (is_string($name) && $name !== '') {
                    $names[] = $name;
                }
            }
        }

        $behavior = $data['behavior'] ?? 'readonly';
        if (!is_string($behavior) || !in_array($behavior, ['readonly', 'warn'], true)) {
            $behavior = 'readonly';
        }

        $message = isset($data['message']) && is_array($data['message']) ? $data['message'] : null;

        return new self($names, $behavior, $message);
    }
}
