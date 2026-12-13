<?php

declare(strict_types=1);

namespace FlyingTarrask\GameWorldSettings\Tests;

use DateTimeImmutable;
use FlyingTarrask\GameWorldSettings\Backup\BackupNames;
use FlyingTarrask\GameWorldSettings\Backup\BackupService;
use FlyingTarrask\GameWorldSettings\Exception\PathTraversalException;
use FlyingTarrask\GameWorldSettings\Exception\PermissionDeniedException;
use FlyingTarrask\GameWorldSettings\Exception\ServerNotOfflineException;
use FlyingTarrask\GameWorldSettings\Match\GameMatcher;
use FlyingTarrask\GameWorldSettings\Match\ServerFingerprint;
use FlyingTarrask\GameWorldSettings\Runtime\ServerRuntime;
use FlyingTarrask\GameWorldSettings\Schema\DocumentMapper;
use FlyingTarrask\GameWorldSettings\Schema\GameSchema;
use FlyingTarrask\GameWorldSettings\Schema\JsonSchemaProvider;
use FlyingTarrask\GameWorldSettings\Support\PluginPaths;
use FlyingTarrask\GameWorldSettings\WorldSettingsService;
use PHPUnit\Framework\TestCase;

final class BackupAndMatcherTest extends TestCase
{
    private const INI = 'Pal/Saved/Config/LinuxServer/PalWorldSettings.ini';

    public function test_backup_names_rotate_to_max_keep_and_avoid_collisions(): void
    {
        $names = [];
        for ($hour = 1; $hour <= 10; $hour++) {
            $names[] = sprintf('PalWorldSettings.ini.20261213T%02d0000Z.bak', $hour);
        }

        $newest = BackupNames::allocate(
            'PalWorldSettings.ini',
            new DateTimeImmutable('2026-12-13T11:22:00Z'),
            $names,
        );
        self::assertSame('PalWorldSettings.ini.20261213T112200Z.bak', $newest);

        $again = BackupNames::allocate(
            'PalWorldSettings.ini',
            new DateTimeImmutable('2026-12-13T11:22:00Z'),
            [...$names, $newest],
        );
        self::assertSame('PalWorldSettings.ini.20261213T112200Z-2.bak', $again);

        $expired = BackupNames::expired('PalWorldSettings.ini', [...$names, $newest, $again], 10);
        self::assertEqualsCanonicalizing([
            'PalWorldSettings.ini.20261213T010000Z.bak',
            'PalWorldSettings.ini.20261213T020000Z.bak',
        ], $expired);
        self::assertFalse(BackupNames::belongs('PalWorldSettings.ini', '../etc/passwd'));
        self::assertFalse(BackupNames::belongs('PalWorldSettings.ini', 'Other.ini.20261213T112200Z.bak'));
    }

    public function test_save_backs_up_rotates_and_refuses_a_toctou_status_change(): void
    {
        $palworld = $this->palworld();
        $files = new MemoryFileStore();
        $files->files[self::INI] = 'OptionSettings=(ExpRate=1.000000,UnknownFutureKey=Keep,PlayerStomachDecreaceRate=1.000000)'."\n";

        for ($hour = 1; $hour <= 10; $hour++) {
            $files->files[sprintf('.game-world-settings-backups/PalWorldSettings.ini.20261213T%02d0000Z.bak', $hour)] = 'old';
        }

        $clock = new DateTimeImmutable('2026-12-13T11:22:00Z');
        $service = new WorldSettingsService($files, new BackupService($files, static fn (): DateTimeImmutable => $clock));
        $granted = ['FileReadContent', 'FileUpdate'];

        $service->save(
            $palworld,
            ['ExpRate' => 2],
            new ServerRuntime('offline', false, [], $granted),
            fn (): ServerRuntime => new ServerRuntime('offline', false, [], $granted),
        );

        self::assertStringContainsString('ExpRate=2.000000', $files->files[self::INI]);
        self::assertStringContainsString('UnknownFutureKey=Keep', $files->files[self::INI]);
        self::assertStringContainsString('PlayerStomachDecreaceRate=1.000000', $files->files[self::INI]);
        self::assertArrayHasKey('.game-world-settings-backups/PalWorldSettings.ini.20261213T112200Z.bak', $files->files);
        self::assertArrayNotHasKey('.game-world-settings-backups/PalWorldSettings.ini.20261213T010000Z.bak', $files->files);
        self::assertCount(10, $service->listBackups($palworld, $granted));

        $before = $files->files[self::INI];
        $puts = count($files->puts);

        try {
            $service->save(
                $palworld,
                ['ExpRate' => 9],
                new ServerRuntime('offline', false, [], $granted),
                fn (): ServerRuntime => new ServerRuntime('running', false, [], $granted),
            );
            self::fail('A status change before putContent must abort the write.');
        } catch (ServerNotOfflineException $exception) {
            self::assertSame('running', $exception->status);
        }

        self::assertSame($before, $files->files[self::INI]);
        self::assertNotContains(self::INI, array_slice($files->puts, $puts));
        self::assertArrayNotHasKey('.game-world-settings-backups/PalWorldSettings.ini.20261213T112200Z-2.bak', $files->files);
    }

    public function test_unchanged_save_does_not_write_or_back_up(): void
    {
        $files = new MemoryFileStore();
        $original = "[/Script/Pal.PalGameWorldSettings]\nOptionSettings=(ExpRate=1.000000,BuildingNameDisplayCacheTTLSeconds=60,)\n";
        $files->files[self::INI] = $original;
        $service = new WorldSettingsService($files, new BackupService($files));
        $calls = 0;

        $service->save(
            $this->palworld(),
            ['ExpRate' => 1],
            new ServerRuntime('offline', false, [], ['FileReadContent', 'FileUpdate']),
            function () use (&$calls): ServerRuntime {
                $calls++;

                return new ServerRuntime('running', false, [], ['FileReadContent', 'FileUpdate']);
            },
        );

        self::assertSame(0, $calls);
        self::assertSame($original, $files->files[self::INI]);
        self::assertSame([], $files->puts);
    }

    public function test_toctou_abort_after_the_backup_check_removes_the_orphan(): void
    {
        $files = new MemoryFileStore();
        $files->files[self::INI] = 'OptionSettings=(ExpRate=1.000000)'."\n";
        $service = new WorldSettingsService($files, new BackupService($files, static fn (): \DateTimeImmutable => new \DateTimeImmutable('2026-12-13T11:22:00Z')));
        $granted = ['FileReadContent', 'FileUpdate'];
        $checks = 0;

        try {
            $service->save(
                $this->palworld(),
                ['ExpRate' => 4],
                new ServerRuntime('offline', false, [], $granted),
                function () use (&$checks, $granted): ServerRuntime {
                    $checks++;

                    return new ServerRuntime($checks === 1 ? 'offline' : 'running', false, [], $granted);
                },
            );
            self::fail('The second status check must abort the write.');
        } catch (ServerNotOfflineException) {
            self::assertSame('OptionSettings=(ExpRate=1.000000)'."\n", $files->files[self::INI]);
            self::assertArrayNotHasKey('.game-world-settings-backups/PalWorldSettings.ini.20261213T112200Z.bak', $files->files);
        }
    }

    public function test_save_does_not_overwrite_managed_keys_and_requires_permission(): void
    {
        $palworld = $this->palworld();
        $files = new MemoryFileStore();
        $files->files[self::INI] = 'OptionSettings=(ExpRate=1.000000,ServerName="Mine")'."\n";
        $service = new WorldSettingsService($files, new BackupService($files, static fn (): DateTimeImmutable => new DateTimeImmutable('2026-12-13T11:22:00Z')));

        $service->save(
            $palworld,
            ['ExpRate' => 3, 'ServerName' => 'Hacked'],
            new ServerRuntime('exited', false, ['SERVER_NAME' => 'Mine'], ['FileReadContent', 'FileUpdate']),
            fn (): ServerRuntime => new ServerRuntime('exited', false, ['SERVER_NAME' => 'Mine'], ['FileReadContent', 'FileUpdate']),
        );

        self::assertStringContainsString('ServerName="Mine"', $files->files[self::INI]);
        self::assertStringContainsString('ExpRate=3.000000', $files->files[self::INI]);

        $files->puts = [];

        try {
            $service->save(
                $palworld,
                ['ExpRate' => 4],
                new ServerRuntime('offline', false, [], ['FileReadContent']),
                fn (): ServerRuntime => new ServerRuntime('offline', false, [], ['FileReadContent']),
            );
            self::fail('FileUpdate is required.');
        } catch (PermissionDeniedException $exception) {
            self::assertContains('FileUpdate', $exception->missing);
        }

        self::assertSame([], $files->puts);

        try {
            $service->save(
                $palworld,
                ['ExpRate' => 4],
                new ServerRuntime('offline', true, [], ['FileReadContent', 'FileUpdate']),
                fn (): ServerRuntime => new ServerRuntime('offline', true, [], ['FileReadContent', 'FileUpdate']),
            );
            self::fail('Conflict state must block writes.');
        } catch (ServerNotOfflineException) {
            self::assertTrue(true);
        }
    }

    public function test_restore_checks_offline_status_and_rejects_traversal(): void
    {
        $palworld = $this->palworld();
        $files = new MemoryFileStore();
        $current = 'OptionSettings=(ExpRate=1.000000)'."\n";
        $files->files[self::INI] = $current;
        $backup = '.game-world-settings-backups/PalWorldSettings.ini.20261213T100000Z.bak';
        $files->files[$backup] = 'OptionSettings=(ExpRate=8.000000)'."\n";
        $service = new WorldSettingsService($files, new BackupService($files, static fn (): DateTimeImmutable => new DateTimeImmutable('2026-12-13T11:22:00Z')));
        $granted = ['FileReadContent', 'FileUpdate'];

        try {
            $service->restore(
                $palworld,
                '../etc/passwd',
                new ServerRuntime('offline', false, [], $granted),
                fn (): ServerRuntime => new ServerRuntime('offline', false, [], $granted),
            );
            self::fail('Traversal backup names must be rejected.');
        } catch (PathTraversalException) {
            self::assertSame($current, $files->files[self::INI]);
        }

        try {
            $service->restore(
                $palworld,
                'PalWorldSettings.ini.20261213T100000Z.bak',
                new ServerRuntime('offline', false, [], $granted),
                fn (): ServerRuntime => new ServerRuntime('running', false, [], $granted),
            );
            self::fail('Restore must re-check status before writing.');
        } catch (ServerNotOfflineException) {
            self::assertSame($current, $files->files[self::INI]);
        }

        $service->restore(
            $palworld,
            'PalWorldSettings.ini.20261213T100000Z.bak',
            new ServerRuntime('offline', false, [], $granted),
            fn (): ServerRuntime => new ServerRuntime('offline', false, [], $granted),
        );
        self::assertStringContainsString('ExpRate=8.000000', $files->files[self::INI]);
    }

    public function test_matcher_prefers_admin_override_over_name_tags_and_probe_files(): void
    {
        $palworld = $this->palworld();
        $tagged = DocumentMapper::toSchema([
            'id' => 'tagged-game',
            'game' => ['name' => ['en' => 'Tagged']],
            'match' => [
                'eggTags' => ['steamcmd'],
                'dockerImagePatterns' => ['ghcr.io/example/tagged'],
                'probeFiles' => ['unused.cfg'],
            ],
            'storage' => [[
                'id' => 'main',
                'adapter' => 'palworld_ini',
                'requiredPermissions' => ['read' => ['FileReadContent'], 'write' => ['FileUpdate']],
                'config' => ['path' => 'unused.ini'],
            ]],
            'tabs' => [[
                'id' => 't',
                'label' => ['en' => 'T'],
                'sections' => [[
                    'id' => 's',
                    'fields' => [[
                        'id' => 'Flag',
                        'type' => 'toggle',
                        'label' => ['en' => 'Flag'],
                        'default' => false,
                        'binding' => ['storage' => 'main', 'key' => 'Flag', 'codec' => 'bool_true_false'],
                    ]],
                ]],
            ]],
        ]);
        $matcher = new GameMatcher();
        $schemas = [$palworld, $tagged];

        $override = $matcher->match($schemas, new ServerFingerprint('42', null, 'Minecraft', [], '', ''), [
            ['egg_id' => '42', 'schema_id' => 'palworld'],
        ]);
        self::assertSame('palworld', $override?->id);

        $byUuid = $matcher->match($schemas, new ServerFingerprint('9', 'ABC-123', 'Other', [], '', ''), [
            ['egg_uuid' => 'abc-123', 'schema_id' => 'palworld'],
        ]);
        self::assertSame('palworld', $byUuid?->id);

        $byName = $matcher->match($schemas, $this->fingerprint('My Palworld Server', [], '', ''), []);
        self::assertSame('palworld', $byName?->id);

        $byTag = $matcher->match($schemas, $this->fingerprint('Custom', ['steamcmd'], '', ''), []);
        self::assertSame('tagged-game', $byTag?->id);

        $byImage = $matcher->match($schemas, $this->fingerprint('Custom', [], '', 'ghcr.io/example/tagged:latest'), []);
        self::assertSame('tagged-game', $byImage?->id);

        $byStartup = $matcher->match(
            $schemas,
            $this->fingerprint('Custom', [], 'Pal/Binaries/Linux/PalServer-Linux-Shipping Pal', ''),
            [],
        );
        self::assertSame('palworld', $byStartup?->id);

        $byProbe = $matcher->match(
            $schemas,
            $this->fingerprint('Custom', [], '', ''),
            [],
            static fn (array $paths): array => in_array('Pal/Saved/Config/LinuxServer/PalWorldSettings.ini', $paths, true)
                ? ['Pal/Saved/Config/LinuxServer/PalWorldSettings.ini']
                : [],
        );
        self::assertSame('palworld', $byProbe?->id);

        $none = $matcher->match($schemas, $this->fingerprint('Custom', [], 'echo hello', 'ubuntu'), [], static fn (): array => []);
        self::assertNull($none);
    }

    public function test_plugin_manifest_matches_the_pelican_contract(): void
    {
        $manifest = json_decode((string) file_get_contents(dirname(__DIR__).'/plugin.json'), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame('game-world-settings', $manifest['id']);
        self::assertSame(['server'], $manifest['panels']);
        self::assertSame('FlyingTarrask\\GameWorldSettings', $manifest['namespace']);
        self::assertSame('GameWorldSettingsPlugin', $manifest['class']);
        self::assertSame('plugin', $manifest['category']);
        self::assertSame(1, $manifest['api_version']);
        self::assertSame('^1.0.0', $manifest['panel_version']);
        self::assertArrayNotHasKey('meta', $manifest);
    }

    private function palworld(): GameSchema
    {
        $schema = (new JsonSchemaProvider(PluginPaths::schemasDirectory()))->find('palworld');
        self::assertNotNull($schema);

        return $schema;
    }

    private function fingerprint(string $name, array $tags, string $startup, string $image): ServerFingerprint
    {
        return new ServerFingerprint('7', null, $name, $tags, $startup, $image);
    }
}
