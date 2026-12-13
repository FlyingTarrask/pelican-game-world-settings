<?php

declare(strict_types=1);

namespace FlyingTarrask\GameWorldSettings\Env;

use FlyingTarrask\GameWorldSettings\I18n\I18n;
use FlyingTarrask\GameWorldSettings\Schema\Field;

final class ManagedByEnvResolver
{
    /**
     * Env var that locks the field, when one is set to a non-empty value.
     * Missing, null, empty and whitespace-only values leave the field editable.
     *
     * @param array<string, string|null> $env
     */
    public function lockingVariable(Field $field, array $env): ?string
    {
        foreach ($field->envLocks as $lock) {
            if ($lock->behavior !== 'readonly') {
                continue;
            }

            foreach ($lock->envs as $name) {
                if ($this->isActive($env, $name)) {
                    return $name;
                }
            }
        }

        return null;
    }

    /**
     * @param array<string, string|null> $env
     */
    public function notice(Field $field, array $env, string $locale): ?string
    {
        $locking = $this->lockingVariable($field, $env);
        if ($locking !== null) {
            return $this->message($field, $locking, $locale);
        }

        foreach ($field->envLocks as $lock) {
            if ($lock->behavior !== 'warn') {
                continue;
            }

            foreach ($lock->envs as $name) {
                if ($this->isActive($env, $name)) {
                    return $this->message($field, $name, $locale);
                }
            }
        }

        return null;
    }

    /** @param array<string, string|null> $env */
    private function isActive(array $env, string $name): bool
    {
        if (!array_key_exists($name, $env) || $env[$name] === null) {
            return false;
        }

        return trim($env[$name]) !== '';
    }

    private function message(Field $field, string $variable, string $locale): string
    {
        $custom = '';

        foreach ($field->envLocks as $lock) {
            if (in_array($variable, $lock->envs, true) && $lock->message !== null) {
                $custom = I18n::text($lock->message, $locale);
                break;
            }
        }

        if ($custom === '') {
            return $locale === 'pt-BR'
                ? 'Gerenciado pela variável de ambiente '.$variable.'. Altere na página Inicialização. Este valor não é gravado por aqui.'
                : 'Managed by the environment variable '.$variable.'. Change it on the Startup page. This value is not saved from here.';
        }

        return $custom.' ('.$variable.')';
    }
}
