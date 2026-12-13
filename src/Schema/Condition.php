<?php

declare(strict_types=1);

namespace FlyingTarrask\GameWorldSettings\Schema;

final class Condition
{
    /**
     * @param list<mixed>|null $in
     * @param list<mixed>|null $notIn
     * @param list<Condition> $all
     * @param list<Condition> $any
     */
    public function __construct(
        public readonly ?string $field,
        public readonly mixed $equals,
        public readonly bool $hasEquals,
        public readonly mixed $notEquals,
        public readonly bool $hasNotEquals,
        public readonly ?array $in,
        public readonly ?array $notIn,
        public readonly ?bool $isSet,
        public readonly array $all,
        public readonly array $any,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        $all = [];
        foreach ($data['all'] ?? [] as $child) {
            if (is_array($child)) {
                $all[] = self::fromArray($child);
            }
        }

        $any = [];
        foreach ($data['any'] ?? [] as $child) {
            if (is_array($child)) {
                $any[] = self::fromArray($child);
            }
        }

        return new self(
            field: isset($data['field']) ? (string) $data['field'] : null,
            equals: $data['equals'] ?? null,
            hasEquals: array_key_exists('equals', $data),
            notEquals: $data['notEquals'] ?? null,
            hasNotEquals: array_key_exists('notEquals', $data),
            in: isset($data['in']) && is_array($data['in']) ? array_values($data['in']) : null,
            notIn: isset($data['notIn']) && is_array($data['notIn']) ? array_values($data['notIn']) : null,
            isSet: array_key_exists('isSet', $data) ? (bool) $data['isSet'] : null,
            all: $all,
            any: $any,
        );
    }

    public function passes(callable $valueOf): bool
    {
        $ok = true;
        $compares = $this->hasEquals || $this->hasNotEquals || $this->in !== null || $this->notIn !== null || $this->isSet !== null;

        if ($compares) {
            $actual = $valueOf((string) $this->field);

            if ($this->hasEquals) {
                $ok = $ok && ValueComparer::same($actual, $this->equals);
            }

            if ($this->hasNotEquals) {
                $ok = $ok && !ValueComparer::same($actual, $this->notEquals);
            }

            if ($this->in !== null) {
                $ok = $ok && self::inList($actual, $this->in);
            }

            if ($this->notIn !== null) {
                $ok = $ok && !self::inList($actual, $this->notIn);
            }

            if ($this->isSet !== null) {
                $ok = $ok && ($this->isSet === self::isFilled($actual));
            }
        }

        foreach ($this->all as $child) {
            $ok = $ok && $child->passes($valueOf);
        }

        if ($this->any !== []) {
            $any = false;
            foreach ($this->any as $child) {
                $any = $any || $child->passes($valueOf);
            }
            $ok = $ok && $any;
        }

        return $ok;
    }

    /** @return list<string> */
    public function fields(): array
    {
        $ids = [];

        if ($this->field !== null && $this->field !== '') {
            $ids[] = $this->field;
        }

        foreach ([...$this->all, ...$this->any] as $child) {
            foreach ($child->fields() as $id) {
                $ids[] = $id;
            }
        }

        return array_values(array_unique($ids));
    }

    /** @param list<mixed> $options */
    private static function inList(mixed $actual, array $options): bool
    {
        foreach ($options as $option) {
            if (ValueComparer::same($actual, $option)) {
                return true;
            }
        }

        return false;
    }

    private static function isFilled(mixed $value): bool
    {
        if ($value === null) {
            return false;
        }

        if (is_string($value)) {
            return trim($value) !== '';
        }

        if (is_array($value)) {
            return $value !== [];
        }

        return true;
    }
}
