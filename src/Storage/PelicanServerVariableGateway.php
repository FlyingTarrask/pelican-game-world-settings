<?php

declare(strict_types=1);

namespace FlyingTarrask\GameWorldSettings\Storage;

use FlyingTarrask\GameWorldSettings\Exception\ConstraintException;

/**
 * Pelican egg variables for the current server. This does not edit servers.startup.
 */
final class PelicanServerVariableGateway implements ServerVariableGateway
{
    public function __construct(private readonly object $server)
    {
    }

    public function read(string $name): VariableRecord
    {
        foreach ($this->server->variables ?? [] as $variable) {
            if ((string) ($variable->env_variable ?? '') !== $name) {
                continue;
            }

            $explicit = $variable->server_value ?? null;
            $value = $explicit !== null ? (string) $explicit : ($variable->default_value ?? null);

            return new VariableRecord(
                true,
                $value === null ? null : (string) $value,
                (bool) ($variable->user_editable ?? true),
            );
        }

        return new VariableRecord(false, null);
    }

    public function write(string $name, string $value): void
    {
        $match = null;
        foreach ($this->server->variables ?? [] as $variable) {
            if ((string) ($variable->env_variable ?? '') === $name) {
                $match = $variable;
                break;
            }
        }

        if ($match === null) {
            throw new ConstraintException('The '.$name.' variable is not configured on this server.');
        }

        if (!(bool) ($match->user_editable ?? true)) {
            throw new ConstraintException('The '.$name.' variable is not editable.');
        }

        $rules = $match->rules ?? null;
        if (is_string($rules) && $rules !== '' && class_exists(\Illuminate\Support\Facades\Validator::class)) {
            $validator = \Illuminate\Support\Facades\Validator::make(['value' => $value], ['value' => $rules]);
            if ($validator->fails()) {
                throw new ConstraintException($name.': '.$validator->errors()->first('value'));
            }
        }

        $variableId = $match->id;
        $existing = $this->server->serverVariables()->where('variable_id', $variableId)->first();
        if ($existing !== null) {
            $existing->variable_value = $value;
            $existing->save();

            return;
        }

        $this->server->serverVariables()->create([
            'variable_id' => $variableId,
            'variable_value' => $value,
        ]);
    }
}
