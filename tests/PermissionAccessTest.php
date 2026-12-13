<?php

declare(strict_types=1);

namespace FlyingTarrask\GameWorldSettings\Tests;

use DateTimeImmutable;
use FlyingTarrask\GameWorldSettings\Backup\BackupService;
use FlyingTarrask\GameWorldSettings\BepInEx\BepInExSchemaProvider;
use FlyingTarrask\GameWorldSettings\Exception\PermissionDeniedException;
use FlyingTarrask\GameWorldSettings\Form\FormPlanBuilder;
use FlyingTarrask\GameWorldSettings\Runtime\ServerRuntime;
use FlyingTarrask\GameWorldSettings\Schema\JsonSchemaProvider;
use FlyingTarrask\GameWorldSettings\Storage\ServerVariableGateway;
use FlyingTarrask\GameWorldSettings\Storage\VariableRecord;
use FlyingTarrask\GameWorldSettings\Support\PelicanServerPermissions;
use FlyingTarrask\GameWorldSettings\Support\PluginPaths;
use FlyingTarrask\GameWorldSettings\Support\ServerAccess;
use FlyingTarrask\GameWorldSettings\WorldSettingsService;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class PermissionAccessTest extends TestCase
{
    public function test_file_only_subuser_opens_valheim_bepinex_without_startup_read(): void
    {
        $schema = (new JsonSchemaProvider(PluginPaths::schemasDirectory()))->find('valheim');
        self::assertNotNull($schema);
        $granted = ['FileRead', 'FileReadContent', 'FileCreate', 'FileUpdate', 'FileDelete'];
        $gateway = new ExplodingVariables();
        $files = new MemoryFileStore();
        $files->files['BepInEx/config/mod.cfg'] = "Enabled = true\n";
        $service = new WorldSettingsService($files, new BackupService($files), false, $gateway);

        $loaded = $service->load($schema, [], $granted, 'pt-BR');
        self::assertSame([], $gateway->reads);
        self::assertContains('preset', $loaded->permissionDeniedFieldIds);
        self::assertContains('preset', $loaded->lockedFieldIds);
        self::assertStringContainsString('StartupRead', $loaded->notices['preset']);
        self::assertStringContainsString('permissão', $loaded->notices['preset']);
        self::assertSame('normal', $loaded->values['preset']);
        self::assertSame([], $service->listBackups($schema, $granted));

        $presented = ServerAccess::present(
            $schema,
            $granted,
            'pt-BR',
            $loaded->lockedFieldIds,
            $loaded->notices,
            $loaded->permissionDeniedFieldIds,
        );
        $plan = (new FormPlanBuilder())->build(
            $schema,
            $loaded->values,
            [],
            'pt-BR',
            $loaded->activeFeatures,
            $presented['locked'],
            $presented['notices'],
            $presented['permissionFields'],
        );
        $world = $plan['tabs'][0];
        self::assertSame('world_modifiers', $world['id']);
        self::assertStringContainsString('StartupRead', $world['notice']);
        foreach ($world['sections'] as $section) {
            foreach ($section['fields'] as $field) {
                self::assertTrue($field['disabled'], $field['id'].' must stay disabled without StartupRead');
                self::assertStringContainsString('StartupRead', (string) $field['helper']);
            }
        }

        $mods = (new BepInExSchemaProvider())->plan($files, 'pt-BR');
        self::assertSame('Mods / BepInEx', $mods['tabs'][0]['label']);
        self::assertFalse($mods['tabs'][0]['sections'][0]['fields'][0]['disabled']);
        $mods = ServerAccess::lockModTabs($mods['tabs'], $granted, 'pt-BR');
        self::assertArrayNotHasKey('notice', $mods[0]);
        self::assertFalse($mods[0]['sections'][0]['fields'][0]['disabled']);

        $savePlan = ServerAccess::savePlan($schema, true, $granted);
        self::assertFalse($savePlan['writeSchema']);
        self::assertTrue($savePlan['writeMods']);
        self::assertContains('StartupUpdate', $savePlan['denied']);
        self::assertTrue(ServerAccess::canAccess($schema, true, $granted));
        self::assertFalse(ServerAccess::canAccess($schema, false, $granted));

        try {
            $service->save(
                $schema,
                ['preset' => 'easy'],
                new ServerRuntime('offline', false, [], $granted),
                static fn (): ServerRuntime => new ServerRuntime('offline', false, [], $granted),
            );
            self::fail('Valheim variables cannot be saved without StartupUpdate.');
        } catch (PermissionDeniedException $exception) {
            self::assertContains('StartupUpdate', $exception->missing);
        }

        self::assertSame([], $gateway->reads);
    }

    public function test_can_access_is_false_when_no_provider_is_readable(): void
    {
        $valheim = (new JsonSchemaProvider(PluginPaths::schemasDirectory()))->find('valheim');
        $palworld = (new JsonSchemaProvider(PluginPaths::schemasDirectory()))->find('palworld');
        self::assertNotNull($valheim);
        self::assertNotNull($palworld);

        self::assertFalse(ServerAccess::canAccess($valheim, false, []));
        self::assertFalse(ServerAccess::canAccess($valheim, true, []));
        self::assertFalse(ServerAccess::canAccess($valheim, true, ['FileRead']));
        self::assertFalse(ServerAccess::canAccess(null, false, ['StartupRead']));
        self::assertFalse(ServerAccess::canAccess($palworld, false, []));
        self::assertFalse(ServerAccess::canAccess($palworld, false, ['FileRead']));

        self::assertTrue(ServerAccess::canAccess($valheim, false, ['StartupRead']));
        self::assertTrue(ServerAccess::canAccess($palworld, false, ['FileReadContent']));
        self::assertTrue(ServerAccess::canAccess(null, true, ['FileReadContent']));

        $startupOnly = ServerAccess::savePlan($valheim, true, ['StartupRead']);
        self::assertFalse($startupOnly['writeSchema']);
        self::assertFalse($startupOnly['writeMods']);
        self::assertContains('StartupUpdate', $startupOnly['denied']);
    }

    public function test_startup_permissions_follow_pelican_v1_owner_admin_and_subuser_rules(): void
    {
        self::assertSame([
            'FileRead' => 'file.read',
            'FileReadContent' => 'file.read-content',
            'FileCreate' => 'file.create',
            'FileUpdate' => 'file.update',
            'FileDelete' => 'file.delete',
            'StartupRead' => 'startup.read',
            'StartupUpdate' => 'startup.update',
        ], PelicanServerPermissions::tracked());
        self::assertContains('startup.read', PelicanServerPermissions::readOnlyValues());
        self::assertNotContains('startup.update', PelicanServerPermissions::readOnlyValues());

        $owner = $this->grant(isOwner: true, canUpdateServer: false, subuserPermissions: []);
        self::assertContains('StartupRead', $owner);
        self::assertContains('StartupUpdate', $owner);
        self::assertContains('FileUpdate', $owner);

        $fileValues = ['file.read', 'file.read-content', 'file.create', 'file.update', 'file.delete'];
        $admin = $this->grant(isOwner: false, canUpdateServer: true, subuserPermissions: $fileValues);
        self::assertContains('StartupRead', $admin);
        self::assertContains('StartupUpdate', $admin);
        self::assertContains('FileReadContent', $admin);

        $explicit = $this->grant(isOwner: false, canUpdateServer: false, subuserPermissions: ['startup.read', 'startup.update']);
        self::assertContains('StartupRead', $explicit);
        self::assertContains('StartupUpdate', $explicit);
        self::assertNotContains('FileReadContent', $explicit);

        $filesOnly = $this->grant(isOwner: false, canUpdateServer: false, subuserPermissions: $fileValues);
        self::assertNotContains('StartupRead', $filesOnly);
        self::assertNotContains('StartupUpdate', $filesOnly);
        self::assertContains('FileReadContent', $filesOnly);
        self::assertContains('FileUpdate', $filesOnly);

        $demoOwner = $this->grant(isOwner: true, canUpdateServer: true, subuserPermissions: [], demo: true);
        self::assertContains('StartupRead', $demoOwner);
        self::assertContains('FileReadContent', $demoOwner);
        self::assertNotContains('StartupUpdate', $demoOwner);
        self::assertNotContains('FileUpdate', $demoOwner);

        $schema = (new JsonSchemaProvider(PluginPaths::schemasDirectory()))->find('valheim');
        self::assertNotNull($schema);
        $gateway = new RecordingVariables([
            'GWS_VALHEIM_PRESET' => 'hard',
            'GWS_VALHEIM_COMBAT' => 'default',
            'GWS_VALHEIM_DEATH_PENALTY' => 'default',
            'GWS_VALHEIM_RESOURCES' => 'default',
            'GWS_VALHEIM_RAIDS' => 'default',
            'GWS_VALHEIM_PORTALS' => 'default',
            'GWS_VALHEIM_SETKEYS' => '',
        ]);
        $files = new MemoryFileStore();
        $loaded = (new WorldSettingsService($files, new BackupService($files, static fn (): DateTimeImmutable => new DateTimeImmutable('2026-12-13T11:22:00Z')), false, $gateway))
            ->load($schema, [], $admin, 'en');
        self::assertSame('hard', $loaded->values['preset']);
        self::assertNotContains('preset', $loaded->permissionDeniedFieldIds);
        self::assertSame([], $loaded->permissionDeniedFieldIds);

        $readOnly = ServerAccess::present($schema, ['StartupRead'], 'en', $loaded->lockedFieldIds, $loaded->notices, $loaded->permissionDeniedFieldIds);
        self::assertContains('preset', $readOnly['permissionFields']);
        self::assertStringContainsString('StartupUpdate', $readOnly['notices']['preset']);
        $readPlan = (new FormPlanBuilder())->build($schema, $loaded->values, [], 'en', [], $readOnly['locked'], $readOnly['notices'], $readOnly['permissionFields']);
        self::assertStringContainsString('StartupUpdate', $readPlan['tabs'][0]['notice']);
        self::assertTrue($readPlan['tabs'][0]['sections'][0]['fields'][0]['disabled']);
    }

    /**
     * @param list<string> $subuserPermissions
     * @return list<string>
     */
    private function grant(bool $isOwner, bool $canUpdateServer, array $subuserPermissions, bool $demo = false): array
    {
        return PelicanServerPermissions::grantedNames(
            static fn (string $case, string $value): bool => PelicanServerPermissions::allows(
                $value,
                $isOwner,
                $canUpdateServer,
                $subuserPermissions,
                $demo,
            ),
        );
    }
}

final class RecordingVariables implements ServerVariableGateway
{
    /** @param array<string, string> $values */
    public function __construct(private array $values)
    {
    }

    public function read(string $name): VariableRecord
    {
        if (!array_key_exists($name, $this->values)) {
            return new VariableRecord(false, null);
        }

        return new VariableRecord(true, $this->values[$name]);
    }

    public function write(string $name, string $value): void
    {
        $this->values[$name] = $value;
    }
}

final class ExplodingVariables implements ServerVariableGateway
{
    /** @var list<string> */
    public array $reads = [];

    public function read(string $name): VariableRecord
    {
        $this->reads[] = $name;

        throw new RuntimeException('StartupRead was not granted, so '.$name.' must not be read.');
    }

    public function write(string $name, string $value): void
    {
        throw new RuntimeException('StartupUpdate was not granted, so '.$name.' must not be written.');
    }
}
