<?php

declare(strict_types=1);

namespace FlyingTarrask\GameWorldSettings;

use App\Contracts\Plugins\HasPluginSettings;
use Filament\Contracts\Plugin;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Panel;
use FlyingTarrask\GameWorldSettings\Settings\PluginSettings;
use FlyingTarrask\GameWorldSettings\Settings\SettingsStore;
use FlyingTarrask\GameWorldSettings\Support\PluginPaths;

class GameWorldSettingsPlugin implements HasPluginSettings, Plugin
{
    public function getId(): string
    {
        return PluginPaths::ID;
    }

    public function register(Panel $panel): void
    {
        if ($panel->getId() !== 'server') {
            return;
        }

        $directory = function_exists('plugin_path')
            ? plugin_path($this->getId(), 'src/Filament/Server/Pages')
            : __DIR__.'/Filament/Server/Pages';

        $panel->discoverPages(
            in: $directory,
            for: 'FlyingTarrask\\GameWorldSettings\\Filament\\Server\\Pages',
        );
    }

    public function boot(Panel $panel): void
    {
    }

    public function getSettingsFormData(): array
    {
        return $this->store()->load()->toArray();
    }

    public function getSettingsForm(): array
    {
        return [
            Toggle::make('debug')
                ->label('Debug mode')
                ->helperText('Include the underlying error in save notifications.'),
            Toggle::make('strict')
                ->label('Strict mode')
                ->helperText('Refuse to save when the settings file has a structural warning, such as a value that does not match its codec.'),
            Repeater::make('egg_mappings')
                ->label('Egg to schema overrides')
                ->helperText('Maps a Pelican egg id or UUID to a schema id (for example palworld). This wins over automatic detection.')
                ->schema([
                    TextInput::make('egg_id')
                        ->label('Egg ID')
                        ->numeric(),
                    TextInput::make('egg_uuid')
                        ->label('Egg UUID'),
                    TextInput::make('schema_id')
                        ->label('Schema ID')
                        ->required()
                        ->placeholder('palworld'),
                ])
                ->columns(3)
                ->defaultItems(0)
                ->addActionLabel('Add mapping'),
        ];
    }

    public function saveSettings(array $data): void
    {
        $this->store()->save(PluginSettings::fromArray($data));
    }

    private function store(): SettingsStore
    {
        return new SettingsStore(PluginPaths::settingsFile());
    }
}
