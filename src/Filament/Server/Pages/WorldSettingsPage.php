<?php

declare(strict_types=1);

namespace FlyingTarrask\GameWorldSettings\Filament\Server\Pages;

use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Slider;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use FlyingTarrask\GameWorldSettings\Backup\BackupService;
use FlyingTarrask\GameWorldSettings\BepInEx\BepInExSchemaProvider;
use FlyingTarrask\GameWorldSettings\Exception\PathTraversalException;
use FlyingTarrask\GameWorldSettings\Env\EnvValues;
use FlyingTarrask\GameWorldSettings\Exception\GameWorldSettingsException;
use FlyingTarrask\GameWorldSettings\Exception\PermissionDeniedException;
use FlyingTarrask\GameWorldSettings\Form\FormPlanBuilder;
use FlyingTarrask\GameWorldSettings\Form\SliderScale;
use FlyingTarrask\GameWorldSettings\I18n\Locale;
use FlyingTarrask\GameWorldSettings\I18n\Ui;
use FlyingTarrask\GameWorldSettings\Match\GameMatcher;
use FlyingTarrask\GameWorldSettings\Match\ServerFingerprint;
use FlyingTarrask\GameWorldSettings\Preset\PresetApplicator;
use FlyingTarrask\GameWorldSettings\Runtime\ServerRuntime;
use FlyingTarrask\GameWorldSettings\Schema\Condition;
use FlyingTarrask\GameWorldSettings\Schema\GameSchema;
use FlyingTarrask\GameWorldSettings\Schema\JsonSchemaProvider;
use FlyingTarrask\GameWorldSettings\Settings\PluginSettings;
use FlyingTarrask\GameWorldSettings\Settings\SettingsStore;
use FlyingTarrask\GameWorldSettings\Storage\DaemonRemoteFileStore;
use FlyingTarrask\GameWorldSettings\Storage\PelicanServerVariableGateway;
use FlyingTarrask\GameWorldSettings\Storage\RemoteFileStore;
use FlyingTarrask\GameWorldSettings\Support\OfflineGuard;
use FlyingTarrask\GameWorldSettings\Support\PelicanServerPermissions;
use FlyingTarrask\GameWorldSettings\Support\PermissionChecker;
use FlyingTarrask\GameWorldSettings\Support\PluginPaths;
use FlyingTarrask\GameWorldSettings\Support\ServerAccess;
use FlyingTarrask\GameWorldSettings\WorldSettingsService;
use Illuminate\Support\HtmlString;
use Throwable;

class WorldSettingsPage extends Page implements HasForms
{
    use InteractsWithForms;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-adjustments-horizontal';

    protected static ?string $slug = 'world-settings';

    protected static ?int $navigationSort = 40;

    protected string $view = 'game-world-settings::world-settings';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public ?string $selectedBepInExFile = null;

    public string $bepinexFileFilter = '';

    private ?GameSchema $resolvedSchema = null;

    public function mount(): void
    {
        $this->fillFormFromServer();
    }

    public function updatedSelectedBepInExFile(): void
    {
        $this->fillFormFromServer();
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components($this->components())
            ->statePath('data');
    }

    public static function canAccess(): bool
    {
        try {
            $server = Filament::getTenant();
            if (!is_object($server)) {
                return false;
            }

            $granted = self::granted($server);
            $hasConfigs = false;
            if (PermissionChecker::missing(['FileReadContent'], $granted) === []) {
                try {
                    $hasConfigs = (new BepInExSchemaProvider())->hasConfigs(self::files($server));
                } catch (Throwable) {
                    $hasConfigs = false;
                }
            }

            return ServerAccess::canAccess(self::resolveFor($server), $hasConfigs, $granted);
        } catch (Throwable) {
            return false;
        }
    }

    public static function getNavigationLabel(): string
    {
        return Ui::line(self::currentLocale(), 'nav');
    }

    public function getTitle(): string
    {
        return Ui::line($this->locale(), 'title');
    }

    public function showOfflineWarning(): bool
    {
        try {
            $runtime = $this->runtime();

            return !OfflineGuard::canWrite($runtime->status, $runtime->inConflict);
        } catch (Throwable) {
            return true;
        }
    }

    public function canWrite(): bool
    {
        try {
            $runtime = $this->runtime();
            if (!OfflineGuard::canWrite($runtime->status, $runtime->inConflict)) {
                return false;
            }

            $schema = $this->optionalSchema();
            $plan = ServerAccess::savePlan($schema, $this->modsAvailable($runtime->granted), $runtime->granted);
            if ($schema !== null && $plan['writeSchema']) {
                $loaded = $this->service()->load($schema, $runtime->env, $runtime->granted, $this->locale());
                if ($this->schemaHasFileTarget($schema) || !$loaded->allServerVariablesMissing) {
                    return true;
                }
            }

            return $plan['writeMods'];
        } catch (Throwable) {
            return false;
        }
    }

    public function ui(string $key): string
    {
        return Ui::line($this->locale(), $key);
    }

    public function save(): void
    {
        try {
            $state = (array) $this->form->getState();
            $runtime = $this->runtime();
            $schema = $this->optionalSchema();
            $plan = ServerAccess::savePlan($schema, $this->modsAvailable($runtime->granted), $runtime->granted);
            $outcome = null;
            if ($plan['writeSchema'] && $schema !== null) {
                $outcome = $this->service()->save(
                    $schema,
                    $state,
                    $runtime,
                    fn (): ServerRuntime => $this->freshRuntime(),
                );
            }

            $modsWritten = 0;
            if ($plan['writeMods']) {
                $files = self::files($this->server());
                $modsWritten = $this->bepInEx()->save(
                    $files,
                    new BackupService($files),
                    $state,
                    $runtime,
                    fn (): ServerRuntime => $this->freshRuntime(),
                );
            }

            if (!$plan['writeSchema'] && !$plan['writeMods']) {
                $this->notify(Ui::line($this->locale(), $plan['denied'] !== [] ? 'permission_write_denied' : 'save_failed'), false, true);

                return;
            }

            if ($outcome !== null && $outcome->nothingWritable && $modsWritten === 0) {
                $this->notify($this->missingVariablesMessage($outcome->missingVariables), false, true);

                return;
            }

            $this->notify('saved', true);
            $this->logActivity('server:game-world-settings.save');
        } catch (PermissionDeniedException) {
            $this->notify(Ui::line($this->locale(), 'permission_write_denied'), false, true);
        } catch (GameWorldSettingsException $exception) {
            $this->notify($exception->getMessage(), false, true);
        } catch (Throwable $exception) {
            $this->notify($this->failureText($exception), false, true);
        }
    }

    /** @return array<Action> */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('applyPreset')
                ->label(Ui::line($this->locale(), 'apply_preset'))
                ->modalHeading(Ui::line($this->locale(), 'apply_preset_heading'))
                ->modalDescription(Ui::line($this->locale(), 'preset_pick'))
                ->modalSubmitActionLabel(Ui::line($this->locale(), 'apply_preset_confirm'))
                ->schema([
                    Select::make('preset_id')
                        ->label(Ui::line($this->locale(), 'preset'))
                        ->options($this->presetOptions())
                        ->required()
                        ->live(),
                    Placeholder::make('preview')
                        ->label(Ui::line($this->locale(), 'preset_preview'))
                        ->content(fn (Get $get): HtmlString => $this->previewHtml((string) $get('preset_id'))),
                ])
                ->action(function (array $data): void {
                    $this->applyPreset((string) ($data['preset_id'] ?? ''));
                }),
            Action::make('restoreBackup')
                ->label(Ui::line($this->locale(), 'restore'))
                ->color('warning')
                ->disabled(fn (): bool => !$this->canWrite())
                ->modalHeading(Ui::line($this->locale(), 'restore_heading'))
                ->modalSubmitActionLabel(Ui::line($this->locale(), 'restore_confirm'))
                ->schema([
                    Select::make('backup')
                        ->label(Ui::line($this->locale(), 'backup'))
                        ->options(fn (): array => $this->backupOptions())
                        ->required(),
                ])
                ->action(function (array $data): void {
                    $this->restoreBackup((string) ($data['backup'] ?? ''));
                }),
        ];
    }

    /** @return list<Component> */
    private function components(): array
    {
        $runtime = $this->runtime();
        $tabsPlan = [];
        $schema = $this->optionalSchema();
        if ($schema !== null) {
            $loaded = $this->service()->load($schema, $runtime->env, $runtime->granted, $this->locale());
            $presented = ServerAccess::present(
                $schema,
                $runtime->granted,
                $this->locale(),
                $loaded->lockedFieldIds,
                $loaded->notices,
                $loaded->permissionDeniedFieldIds,
            );
            $tabsPlan = (new FormPlanBuilder())->build(
                $schema,
                (array) ($this->data ?? []),
                $runtime->env,
                $this->locale(),
                $loaded->activeFeatures,
                $presented['locked'],
                $presented['notices'],
                $presented['permissionFields'],
            )['tabs'];
        }

        $mods = $this->modPlan($runtime->granted);
        if ($this->selectedBepInExFile === null) {
            $this->selectedBepInExFile = $mods['selected'];
        }
        $tabsPlan = array_merge($tabsPlan, ServerAccess::lockModTabs($mods['tabs'], $runtime->granted, $this->locale()));

        $tabs = [];

        foreach ($tabsPlan as $tab) {
            $sections = [];

            foreach ($tab['sections'] as $sectionPlan) {
                $fields = [];

                foreach ($sectionPlan['fields'] as $fieldPlan) {
                    $fields[] = $this->componentFor($fieldPlan);
                }

                $section = Section::make($sectionPlan['label'] !== '' ? $sectionPlan['label'] : $sectionPlan['id'])
                    ->schema($fields)
                    ->columns(2);

                if ($sectionPlan['description'] !== '') {
                    $section->description($sectionPlan['description']);
                }

                if ($sectionPlan['collapsible']) {
                    $section->collapsible()->collapsed((bool) $sectionPlan['collapsed']);
                }

                if ($sectionPlan['dependsOn'] instanceof Condition) {
                    $condition = $sectionPlan['dependsOn'];
                    $section->visible(fn (Get $get): bool => $condition->passes(static fn (string $id) => $get($id)));
                }

                $sections[] = $section;
            }

            if (($tab['notice'] ?? '') !== '') {
                array_unshift($sections, Section::make(Ui::line($this->locale(), 'permission_notice_heading'))
                    ->description((string) $tab['notice'])
                    ->schema([
                        Placeholder::make('permission_'.$tab['id'])
                            ->label(Ui::line($this->locale(), 'permission_notice_heading'))
                            ->content((string) $tab['notice']),
                    ]));
            }

            $tabs[] = Tab::make($tab['label'])->schema($sections);
        }

        return [
            Tabs::make('world')->tabs($tabs)->columnSpanFull(),
        ];
    }

    /** @param array<string, mixed> $plan */
    private function componentFor(array $plan): Component
    {
        $component = match ($plan['component']) {
            'toggle' => Toggle::make($plan['id']),
            'slider' => $this->slider($plan),
            'number' => $this->number($plan),
            'select', 'multiselect' => $this->select($plan),
            default => $this->text($plan),
        };

        $helper = trim($plan['description'].($plan['helper'] ? "\n".$plan['helper'] : ''));
        if ($helper !== '') {
            $component->helperText($helper);
        }

        if ($plan['disabled']) {
            $component->disabled()->dehydrated(false);
        }

        if ($plan['live']) {
            $component->live();
        }

        if ($plan['dependsOn'] instanceof Condition) {
            $condition = $plan['dependsOn'];
            $component->visible(fn (Get $get): bool => $condition->passes(static fn (string $id) => $get($id)));
        }

        return $component->label($plan['label']);
    }

    /** @param array<string, mixed> $plan */
    private function slider(array $plan): Component
    {
        if ($plan['min'] === null || $plan['max'] === null) {
            return $this->number($plan);
        }

        $slider = Slider::make($plan['id'])
            ->minValue($plan['min'])
            ->maxValue($plan['max'])
            ->required(false)
            ->tooltips();

        $step = $plan['step'];
        if (is_array($plan['scale'] ?? null) && $plan['scale'] !== []) {
            $points = SliderScale::filamentPoints($plan['scale']);
            if ($points !== []) {
                $slider->nonLinearPoints($points);
            }

            $step = SliderScale::firstStep($plan['scale'], $step);
        }

        if ($step !== null) {
            $slider->step($step);
        }

        if ($plan['precision'] !== null) {
            $slider->decimalPlaces($plan['precision']);
        }

        return $slider;
    }

    /** @param array<string, mixed> $plan */
    private function number(array $plan): TextInput
    {
        $input = TextInput::make($plan['id'])->numeric();

        if ($plan['min'] !== null) {
            $input->minValue($plan['min']);
        }

        if ($plan['max'] !== null) {
            $input->maxValue($plan['max']);
        }

        if ($plan['step'] !== null) {
            $input->step($plan['step']);
        }

        return $input;
    }

    /** @param array<string, mixed> $plan */
    private function select(array $plan): Select
    {
        $options = $plan['options'];
        $value = $plan['value'];

        if ($plan['component'] === 'multiselect' && is_array($value)) {
            foreach ($value as $item) {
                $key = (string) $item;
                $options[$key] ??= $key;
            }
        } elseif ($value !== null && $value !== '' && !is_array($value)) {
            $key = (string) $value;
            $options[$key] ??= $key;
        }

        $select = Select::make($plan['id'])->options($options)->native(false);

        if ($plan['component'] === 'multiselect') {
            $select->multiple();
        }

        return $select;
    }

    /** @param array<string, mixed> $plan */
    private function text(array $plan): TextInput
    {
        $input = TextInput::make($plan['id']);

        if ($plan['sensitive']) {
            $input->password()->revealable();
        }

        if ($plan['component'] === 'readonly') {
            $input->disabled()->dehydrated(false);
        }

        return $input;
    }

    /** @return array<string, string> */
    private function presetOptions(): array
    {
        $schema = $this->optionalSchema();
        if ($schema === null) {
            return [];
        }

        $options = [];

        foreach ($schema->presets as $preset) {
            $options[$preset->id] = \FlyingTarrask\GameWorldSettings\I18n\I18n::text($preset->label, $this->locale());
        }

        return $options;
    }

    private function previewHtml(string $presetId): HtmlString
    {
        if ($presetId === '') {
            return new HtmlString(e(Ui::line($this->locale(), 'preset_pick')));
        }

        $schema = $this->optionalSchema();
        if ($schema === null) {
            return new HtmlString('');
        }

        try {
            $loaded = $this->service()->load($schema, $this->runtime()->env, $this->runtime()->granted, $this->locale());
            $current = array_merge($loaded->values, (array) $this->form->getState());
            $rows = (new PresetApplicator())->preview($schema, $presetId, $current, $loaded->lockedFieldIds, $this->locale());
        } catch (Throwable $exception) {
            return new HtmlString(e($exception->getMessage()));
        }

        if ($rows === []) {
            return new HtmlString(e(Ui::line($this->locale(), 'preset_no_changes')));
        }

        $lines = [];

        foreach ($rows as $row) {
            if ($row['locked']) {
                $lines[] = e($row['label']).': '.e(Ui::line($this->locale(), 'preset_locked'));
                continue;
            }

            $lines[] = e($row['label']).': '.e($this->display($row['from'])).' → '.e($this->display($row['to']));
        }

        return new HtmlString(implode('<br>', $lines));
    }

    private function applyPreset(string $presetId): void
    {
        try {
            $schema = $this->schema();
            $loaded = $this->service()->load($schema, $this->runtime()->env, $this->runtime()->granted, $this->locale());
            $current = array_merge($loaded->values, (array) $this->form->getState());
            $next = (new PresetApplicator())->apply($schema, $presetId, $current, $loaded->lockedFieldIds);
            $this->form->fill($next);
            $this->notify('preset_applied', true);
        } catch (Throwable $exception) {
            $this->notify($exception->getMessage(), false, true);
        }
    }

    /** @return array<string, string> */
    private function backupOptions(): array
    {
        try {
            $names = [];
            $granted = $this->runtime()->granted;
            $schema = $this->optionalSchema();
            if ($schema !== null) {
                try {
                    $names = $this->service()->listBackups($schema, $granted);
                } catch (PermissionDeniedException) {
                    $names = [];
                }
            }

            if (PermissionChecker::missing(['FileReadContent'], $granted) === []) {
                $files = self::files($this->server());
                $names = array_values(array_unique(array_merge(
                    $names,
                    $this->bepInEx()->backupNames($files, new BackupService($files), $this->selectedBepInExFile),
                )));
            }
        } catch (Throwable) {
            return [];
        }

        if ($names === []) {
            return [];
        }

        return array_combine($names, $names) ?: [];
    }

    private function restoreBackup(string $name): void
    {
        try {
            $files = self::files($this->server());
            $schema = $this->optionalSchema();
            $restoredGame = false;
            if ($schema !== null) {
                try {
                    $this->service()->restore(
                        $schema,
                        $name,
                        $this->runtime(),
                        fn (): ServerRuntime => $this->freshRuntime(),
                    );
                    $restoredGame = true;
                } catch (PathTraversalException) {
                    $restoredGame = false;
                }
            }

            if (!$restoredGame) {
                $this->bepInEx()->restore(
                    $files,
                    new BackupService($files),
                    $name,
                    fn (): ServerRuntime => $this->freshRuntime(),
                );
            }

            $values = [];
            if ($schema !== null) {
                $loaded = $this->service()->load($schema, $this->runtime()->env, $this->runtime()->granted, $this->locale());
                $values = $loaded->values;
            }

            $mods = $this->bepInEx()->plan($files, $this->locale());
            $this->form->fill(array_merge($values, $mods['values']));
            $this->notify('restored', true);
            $this->logActivity('server:game-world-settings.restore');
        } catch (PermissionDeniedException) {
            $this->notify(Ui::line($this->locale(), 'permission_write_denied'), false, true);
        } catch (GameWorldSettingsException $exception) {
            $this->notify($exception->getMessage(), false, true);
        } catch (Throwable $exception) {
            $this->notify($this->failureText($exception), false, true);
        }
    }

    private function schema(): GameSchema
    {
        if ($this->resolvedSchema instanceof GameSchema) {
            return $this->resolvedSchema;
        }

        $schema = self::resolveFor($this->server());
        if ($schema === null) {
            throw new GameWorldSettingsException('No game schema matches this server.');
        }

        return $this->resolvedSchema = $schema;
    }

    private function service(): WorldSettingsService
    {
        $files = self::files($this->server());
        $settings = self::settings();

        return new WorldSettingsService(
            $files,
            new BackupService($files),
            $settings->strict,
            new PelicanServerVariableGateway($this->server()),
        );
    }

    private function optionalSchema(): ?GameSchema
    {
        try {
            return $this->schema();
        } catch (GameWorldSettingsException) {
            return null;
        }
    }

    private function bepInEx(): BepInExSchemaProvider
    {
        return new BepInExSchemaProvider();
    }

    private function fillFormFromServer(): void
    {
        $granted = $this->runtime()->granted;
        $mods = $this->modPlan($granted);
        if ($this->selectedBepInExFile === null && $mods['selected'] !== null) {
            $this->selectedBepInExFile = $mods['selected'];
            $mods = $this->modPlan($granted);
        }

        $values = [];
        if ($schema = $this->optionalSchema()) {
            $values = $this->service()->load($schema, $this->runtime()->env, $granted, $this->locale())->values;
        }

        $this->form->fill(array_merge($values, $mods['values']));
    }

    /**
     * BepInEx reads file contents. Skip that call when the user cannot, so a daemon 403
     * does not take down a tab they are allowed to open.
     *
     * @param list<string> $granted
     * @return array{values: array<string, mixed>, notices: array<string, string>, files: list<string>, selected: ?string, tabs: list<array<string, mixed>>}
     */
    private function modPlan(array $granted): array
    {
        $empty = ['values' => [], 'notices' => [], 'files' => [], 'selected' => null, 'tabs' => []];
        if (!$this->modsAvailable($granted)) {
            return $empty;
        }

        try {
            return $this->bepInEx()->plan(self::files($this->server()), $this->locale(), $this->selectedBepInExFile);
        } catch (Throwable) {
            return $empty;
        }
    }

    /** @param list<string> $granted */
    private function modsAvailable(array $granted): bool
    {
        if (PermissionChecker::missing(['FileReadContent'], $granted) !== []) {
            return false;
        }

        try {
            return $this->bepInEx()->hasConfigs(self::files($this->server()));
        } catch (Throwable) {
            return false;
        }
    }

    /** @return array<string, string> */
    public function bepInExFileOptions(): array
    {
        $plan = $this->modPlan($this->runtime()->granted);
        $filter = strtolower(trim($this->bepinexFileFilter));
        $options = [];

        foreach ($plan['files'] as $path) {
            $label = basename($path);
            if ($filter !== '' && $path !== $this->selectedBepInExFile && !str_contains(strtolower($label), $filter)) {
                continue;
            }

            $options[$path] = $label;
        }

        return $options;
    }

    /** @return list<string> */
    public function missingVariableNames(): array
    {
        $schema = $this->optionalSchema();
        if ($schema === null) {
            return [];
        }

        return $this->service()->load($schema, $this->runtime()->env, $this->runtime()->granted, $this->locale())->missingVariables;
    }

    /** @param list<string> $names */
    public function missingVariablesMessage(array $names): string
    {
        if ($names === []) {
            return '';
        }

        $list = implode(', ', $names);

        return str_starts_with($this->locale(), 'pt')
            ? 'Nenhuma variável de modificador existe neste servidor: '.$list.'. Adicione essas variáveis ao egg antes de salvar. Esta página não altera o comando de startup.'
            : 'None of the modifier variables exist on this server yet: '.$list.'. Add those egg variables before saving. This page does not change the startup command.';
    }

    private function schemaHasFileTarget(GameSchema $schema): bool
    {
        foreach ($schema->storage as $storage) {
            if ($storage->adapter !== 'server_variable') {
                return true;
            }
        }

        return false;
    }

    private function runtime(): ServerRuntime
    {
        return $this->runtimeFrom($this->server());
    }

    private function freshRuntime(): ServerRuntime
    {
        $server = $this->server();

        if (method_exists($server, 'forgetStatus')) {
            $server->forgetStatus();
        }

        return $this->runtimeFrom($server);
    }

    private function runtimeFrom(object $server): ServerRuntime
    {
        $status = $server->retrieveStatus();
        $statusValue = $status instanceof BackedEnum ? (string) $status->value : (string) $status;
        $conflict = method_exists($server, 'isInConflictState') && $server->isInConflictState();

        return new ServerRuntime($statusValue, $conflict, self::env($server), self::granted($server));
    }

    private function server(): object
    {
        $server = Filament::getTenant();

        if (!is_object($server)) {
            throw new GameWorldSettingsException('World settings require a server.');
        }

        return $server;
    }

    private static function resolveFor(object $server): ?GameSchema
    {
        $settings = self::settings();
        $schemas = (new JsonSchemaProvider(PluginPaths::schemasDirectory()))->load();

        return (new GameMatcher())->match(
            $schemas,
            self::fingerprint($server),
            $settings->eggMappings,
            function (array $paths) use ($server): array {
                $files = self::files($server);
                $found = [];

                foreach ($paths as $path) {
                    try {
                        if ($files->exists($path)) {
                            $found[] = $path;
                        }
                    } catch (Throwable) {
                        // A failed probe must not hide a server that already matched another signal.
                    }
                }

                return $found;
            },
            $settings->strict,
        );
    }

    private static function fingerprint(object $server): ServerFingerprint
    {
        $egg = $server->egg ?? null;
        $tags = is_object($egg) ? ($egg->tags ?? []) : [];

        if (is_string($tags)) {
            $decoded = json_decode($tags, true);
            $tags = is_array($decoded) ? $decoded : [];
        }

        if (!is_array($tags)) {
            $tags = [];
        }

        return new ServerFingerprint(
            eggId: isset($server->egg_id) ? (string) $server->egg_id : null,
            eggUuid: is_object($egg) && isset($egg->uuid) ? (string) $egg->uuid : null,
            eggName: is_object($egg) ? (string) ($egg->name ?? '') : '',
            eggTags: array_values(array_map(strval(...), $tags)),
            startup: (string) ($server->startup ?? ''),
            dockerImage: (string) ($server->image ?? ''),
        );
    }

    /** @return array<string, string|null> */
    private static function env(object $server): array
    {
        $rows = [];

        foreach ($server->variables ?? [] as $variable) {
            $rows[] = [
                'env_variable' => $variable->env_variable ?? '',
                'server_value' => $variable->server_value ?? null,
                'default_value' => $variable->default_value ?? null,
            ];
        }

        return EnvValues::fromRows($rows);
    }

    /** @return list<string> */
    private static function granted(object $server): array
    {
        $user = function_exists('user') ? user() : null;
        if (!$user) {
            return [];
        }

        if (!is_object($user) || !method_exists($user, 'can')) {
            return [];
        }

        return PelicanServerPermissions::grantedNames(
            static function (string $case, string $value) use ($user, $server): bool {
                $enum = \App\Enums\SubuserPermission::class;
                if (!enum_exists($enum) || !defined($enum.'::'.$case)) {
                    return false;
                }

                $permission = constant($enum.'::'.$case);
                if ($permission instanceof \BackedEnum && (string) $permission->value !== $value) {
                    return false;
                }

                return (bool) $user->can($permission, $server);
            },
        );
    }

    private static function files(object $server): RemoteFileStore
    {
        $repository = app(\App\Repositories\Daemon\DaemonFileRepository::class)->setServer($server);

        return new DaemonRemoteFileStore($repository);
    }

    private static function settings(): PluginSettings
    {
        return (new SettingsStore(PluginPaths::settingsFile()))->load();
    }

    private function locale(): string
    {
        return self::currentLocale();
    }

    private static function currentLocale(): string
    {
        $locale = function_exists('app') ? app()->getLocale() : 'en';

        return Locale::normalize(is_string($locale) ? $locale : 'en');
    }

    private function notify(string $message, bool $success, bool $raw = false): void
    {
        $text = $raw ? $message : Ui::line($this->locale(), $message);
        $notification = Notification::make()->title($text);
        $success ? $notification->success() : $notification->danger();
        $notification->send();
    }

    private function failureText(Throwable $exception): string
    {
        if (self::settings()->debug) {
            return $exception->getMessage();
        }

        return Ui::line($this->locale(), 'save_failed');
    }

    private function logActivity(string $event): void
    {
        if (!class_exists(\App\Facades\Activity::class)) {
            return;
        }

        try {
            \App\Facades\Activity::event($event)->log();
        } catch (Throwable) {
            // Activity logging is best-effort. A missing facade must not roll back a successful write.
        }
    }

    private function display(mixed $value): string
    {
        if (is_bool($value)) {
            return $value ? 'True' : 'False';
        }

        if (is_array($value)) {
            return implode(', ', array_map(strval(...), $value));
        }

        if ($value === null) {
            return '';
        }

        return (string) $value;
    }
}
