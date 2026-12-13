<?php

declare(strict_types=1);

namespace FlyingTarrask\GameWorldSettings\BepInEx;

use FlyingTarrask\GameWorldSettings\Backup\BackupNames;
use FlyingTarrask\GameWorldSettings\Backup\BackupService;
use FlyingTarrask\GameWorldSettings\Exception\PathTraversalException;
use FlyingTarrask\GameWorldSettings\Runtime\ServerRuntime;
use FlyingTarrask\GameWorldSettings\Schema\RuntimeTabProvider;
use FlyingTarrask\GameWorldSettings\Schema\StorageTarget;
use FlyingTarrask\GameWorldSettings\Storage\GuardedWriter;
use FlyingTarrask\GameWorldSettings\Storage\MapDocument;
use FlyingTarrask\GameWorldSettings\Storage\RemoteFileStore;
use FlyingTarrask\GameWorldSettings\Storage\StorageSnapshot;
use FlyingTarrask\GameWorldSettings\Support\OfflineGuard;
use FlyingTarrask\GameWorldSettings\Support\PathGuard;
use FlyingTarrask\GameWorldSettings\Support\PermissionChecker;

/**
 * Discovers BepInEx/config/*.cfg at runtime. It does not edit the static JSON DSL.
 */
final class BepInExSchemaProvider implements RuntimeTabProvider
{
    public function __construct(private readonly BepInExCfgParser $parser = new BepInExCfgParser())
    {
    }

    public function id(): string
    {
        return 'bepinex_cfg';
    }

    public function tabs(\FlyingTarrask\GameWorldSettings\Match\ServerFingerprint $server, RemoteFileStore $files): array
    {
        return [];
    }

    public function hasConfigs(RemoteFileStore $files): bool
    {
        return $this->files($files) !== [];
    }

    /**
     * @return array{values: array<string, mixed>, notices: array<string, string>, files: list<string>, selected: ?string, tabs: list<array<string, mixed>>}
     */
    public function plan(RemoteFileStore $files, string $locale, ?string $onlyFile = null): array
    {
        $paths = $this->files($files);
        $selected = ($onlyFile !== null && in_array($onlyFile, $paths, true)) ? $onlyFile : ($paths[0] ?? null);
        $sections = [];
        $values = [];
        $portuguese = str_starts_with($locale, 'pt');

        foreach ($paths as $path) {
            if ($selected !== null && $path !== $selected) {
                continue;
            }
            $raw = $files->getContent($path);
            $document = $this->parser->parse($raw);
            $fields = [];

            foreach ($document->settings() as $setting) {
                $id = $this->fieldId($path, $setting['section'], $setting['key']);
                $meta = $setting['comments'];
                $component = $this->component($meta, (string) $setting['value']);
                $values[$id] = $component['value'];
                $fields[] = [
                    'id' => $id,
                    'component' => $component['component'],
                    'label' => $setting['key'],
                    'description' => (string) ($meta['description'] ?? ''),
                    'helper' => $path,
                    'disabled' => false,
                    'value' => $component['value'],
                    'min' => $meta['min'],
                    'max' => $meta['max'],
                    'step' => $component['step'],
                    'precision' => $component['precision'],
                    'options' => $component['options'],
                    'sensitive' => false,
                    'dependsOn' => null,
                    'live' => false,
                ];
            }

            if ($fields === []) {
                continue;
            }

            $sections[] = [
                'id' => 'bepinex.'.basename($path),
                'label' => basename($path),
                'description' => $path,
                'collapsible' => true,
                'collapsed' => false,
                'dependsOn' => null,
                'fields' => $fields,
            ];
        }

        if ($sections === []) {
            return ['values' => [], 'notices' => [], 'files' => $paths, 'selected' => $selected, 'tabs' => []];
        }

        return [
            'values' => $values,
            'notices' => [],
            'files' => $paths,
            'selected' => $selected,
            'tabs' => [[
                'id' => 'bepinex',
                'label' => $portuguese ? 'Mods / BepInEx' : 'Mods / BepInEx',
                'description' => $portuguese
                    ? 'Configurações geradas pelos mods em BepInEx/config.'
                    : 'Settings discovered from BepInEx/config.',
                'advanced' => false,
                'sections' => $sections,
            ]],
        ];
    }

    /**
     * @param array<string, mixed> $submitted
     * @param callable(): ServerRuntime $recheck
     * @return int number of cfg files actually written
     */
    public function save(
        RemoteFileStore $files,
        BackupService $backups,
        array $submitted,
        ServerRuntime $runtime,
        callable $recheck,
    ): int {
        $paths = $this->files($files);
        if ($paths === []) {
            return 0;
        }

        PermissionChecker::assert(['FileReadContent', 'FileUpdate'], $runtime->granted);
        OfflineGuard::assert($runtime->status, $runtime->inConflict);

        $writer = new GuardedWriter($files, $backups);
        $written = 0;

        foreach ($paths as $path) {
            $raw = $files->getContent($path);
            $document = $this->parser->parse($raw);
            $updates = [];
            foreach ($document->settings() as $setting) {
                $id = $this->fieldId($path, $setting['section'], $setting['key']);
                if (!array_key_exists($id, $submitted)) {
                    continue;
                }

                $updates[$setting['section']."\0".$setting['key']] = $this->serializeValue($setting, $submitted[$id]);
            }

            $rendered = $this->parser->serialize($this->parser->apply($document, $updates));
            if ($rendered === $raw) {
                continue;
            }

            $storage = $this->storage($path);
            $snapshot = new StorageSnapshot($path, true, $raw, new MapDocument([]));
            $writer->commit(
                $storage,
                $snapshot,
                $rendered,
                $recheck,
                static function () use ($files, $path, $rendered): void {
                    $files->putContent($path, $rendered);
                },
            );
            $written++;
        }

        return $written;
    }

    /** @return list<string> */
    private function files(RemoteFileStore $files): array
    {
        $paths = [];
        foreach ($files->listDirectory('BepInEx/config') as $entry) {
            $name = (string) ($entry['name'] ?? '');
            if ($name === '' || !($entry['is_file'] ?? true) || !str_ends_with(strtolower($name), '.cfg')) {
                continue;
            }

            $paths[] = PathGuard::assertRelative('BepInEx/config/'.$name);
        }

        sort($paths);

        return $paths;
    }

    private function fieldId(string $path, string $section, string $key): string
    {
        $token = preg_replace('/[^A-Za-z0-9]+/', '_', basename($path).'_'.$section.'_'.$key) ?? 'setting';

        return 'bepinex_'.trim($token, '_');
    }

    /**
     * @param array<string, mixed> $meta
     * @return array{component:string,value:mixed,step:?float,precision:?int,options:array<string,string>}
     */
    private function component(array $meta, string $raw): array
    {
        $type = strtolower((string) ($meta['type'] ?? 'string'));
        $options = [];
        foreach ($meta['options'] ?? [] as $option) {
            $options[(string) $option] = (string) $option;
        }

        if (in_array($type, ['boolean', 'bool'], true)) {
            return [
                'component' => 'toggle',
                'value' => in_array(strtolower($raw), ['true', '1', 'yes'], true),
                'step' => null,
                'precision' => null,
                'options' => [],
            ];
        }

        if ($options !== [] && !in_array($type, ['boolean', 'bool'], true) && $meta['min'] === null) {
            return [
                'component' => 'select',
                'value' => $raw,
                'step' => null,
                'precision' => null,
                'options' => $options,
            ];
        }

        if (in_array($type, ['int32', 'int64', 'single', 'double', 'float'], true) && $meta['min'] !== null && $meta['max'] !== null) {
            $number = is_numeric($raw) ? (float) $raw : (float) $meta['min'];

            return [
                'component' => str_contains($type, 'int') ? 'number' : 'slider',
                'value' => str_contains($type, 'int') ? (int) $number : $number,
                'step' => str_contains($type, 'int') ? 1.0 : 0.1,
                'precision' => str_contains($type, 'int') ? 0 : 2,
                'options' => [],
            ];
        }

        return [
            'component' => 'text',
            'value' => $raw,
            'step' => null,
            'precision' => null,
            'options' => $options,
        ];
    }

    /** @param array<string, mixed> $setting */
    private function serializeValue(array $setting, mixed $value): string
    {
        $type = strtolower((string) ($setting['comments']['type'] ?? ''));
        if (in_array($type, ['boolean', 'bool'], true)) {
            return $value === true || $value === 'true' || $value === 'True' || $value === 1 || $value === '1' ? 'true' : 'false';
        }

        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        return (string) $value;
    }

    /**
     * @return list<string>
     */
    public function backupNames(RemoteFileStore $files, BackupService $backups, ?string $onlyFile = null): array
    {
        $names = [];
        foreach ($this->files($files) as $path) {
            if ($onlyFile !== null && $path !== $onlyFile) {
                continue;
            }
            foreach ($backups->list($this->storage($path), $path) as $name) {
                $names[$name] = true;
            }
        }

        $list = array_keys($names);
        rsort($list);

        return $list;
    }

    /** @param callable(): ServerRuntime $recheck */
    public function restore(
        RemoteFileStore $files,
        BackupService $backups,
        string $backupName,
        callable $recheck,
    ): void {
        foreach ($this->files($files) as $path) {
            if (!BackupNames::belongs(basename($path), $backupName)) {
                continue;
            }

            $storage = $this->storage($path);
            $contents = $backups->read($storage, $path, $backupName);
            $raw = $files->getContent($path);
            $writer = new GuardedWriter($files, $backups);
            $writer->commit(
                $storage,
                new StorageSnapshot($path, true, $raw, new MapDocument([])),
                $contents,
                $recheck,
                static function () use ($files, $path, $contents): void {
                    $files->putContent($path, $contents);
                },
                true,
            );

            return;
        }

        throw new PathTraversalException('Rejected backup name.');
    }

    private function storage(string $path): StorageTarget
    {
        return new StorageTarget(
            id: 'bepinex',
            adapter: 'bepinex_cfg',
            readPermissions: ['FileReadContent'],
            writePermissions: ['FileReadContent', 'FileUpdate'],
            requiresOffline: true,
            backupEnabled: true,
            backupDirectory: '.game-world-settings-backups',
            maxKeep: 10,
            path: $path,
            fallbackPaths: [],
            section: '',
            wrapper: '',
        );
    }
}
