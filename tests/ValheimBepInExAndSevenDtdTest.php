<?php

declare(strict_types=1);

namespace FlyingTarrask\GameWorldSettings\Tests;

use DateTimeImmutable;
use FlyingTarrask\GameWorldSettings\Backup\BackupService;
use FlyingTarrask\GameWorldSettings\BepInEx\BepInExCfgParser;
use FlyingTarrask\GameWorldSettings\BepInEx\BepInExSchemaProvider;
use FlyingTarrask\GameWorldSettings\Exception\ConstraintException;
use FlyingTarrask\GameWorldSettings\Exception\PermissionDeniedException;
use FlyingTarrask\GameWorldSettings\Exception\ServerNotOfflineException;
use FlyingTarrask\GameWorldSettings\Runtime\ServerRuntime;
use FlyingTarrask\GameWorldSettings\Schema\JsonSchemaProvider;
use FlyingTarrask\GameWorldSettings\Storage\SevenDtdSandboxCodec;
use FlyingTarrask\GameWorldSettings\Storage\VariableRecord;
use FlyingTarrask\GameWorldSettings\Support\PluginPaths;
use FlyingTarrask\GameWorldSettings\WorldSettingsService;
use PHPUnit\Framework\TestCase;

final class ValheimBepInExAndSevenDtdTest extends TestCase
{
    public function test_server_variable_adapter_enforces_allowlist_permissions_and_missing_variables(): void
    {
        $schema = (new JsonSchemaProvider(PluginPaths::schemasDirectory()))->find('valheim');
        self::assertNotNull($schema);
        $gateway = new ArrayServerVariables([
            'GWS_VALHEIM_PRESET' => 'normal',
            'GWS_VALHEIM_COMBAT' => 'default',
            'GWS_VALHEIM_DEATH_PENALTY' => 'default',
            'GWS_VALHEIM_RESOURCES' => 'default',
            'GWS_VALHEIM_RAIDS' => 'default',
            'GWS_VALHEIM_PORTALS' => 'default',
            'GWS_VALHEIM_SETKEYS' => 'nomap',
        ]);
        $files = new MemoryFileStore();
        $service = new WorldSettingsService($files, new BackupService($files, static fn (): DateTimeImmutable => new DateTimeImmutable('2026-12-13T11:22:00Z')), false, $gateway);
        $granted = ['StartupRead', 'StartupUpdate'];
        $runtime = new ServerRuntime('offline', false, [], $granted);

        $loaded = $service->load($schema, [], $granted, 'pt-BR');
        self::assertSame('normal', $loaded->values['preset']);
        self::assertTrue($loaded->values['nomap']);
        self::assertFalse($loaded->values['fire']);

        $service->save($schema, ['preset' => 'hard', 'nomap' => true, 'fire' => true], $runtime, static fn (): ServerRuntime => $runtime);
        self::assertSame('hard', $gateway->values['GWS_VALHEIM_PRESET']);
        self::assertSame('nomap fire', $gateway->values['GWS_VALHEIM_SETKEYS']);

        $preset = $schema->storage('preset');
        self::assertNotNull($preset);
        $adapter = new \FlyingTarrask\GameWorldSettings\Storage\ServerVariableAdapter($preset, $gateway);
        $snapshot = $adapter->read($files);
        try {
            $adapter->render($snapshot, ['GWS_VALHEIM_PRESET' => 'creative'], [], [], false);
            self::fail('Allowlist must reject unknown preset tokens.');
        } catch (ConstraintException $exception) {
            self::assertStringContainsString('creative', $exception->getMessage());
        }

        try {
            $service->save($schema, ['preset' => 'easy'], new ServerRuntime('offline', false, [], ['StartupRead']), static fn (): ServerRuntime => new ServerRuntime('offline', false, [], ['StartupRead']));
            self::fail('StartupUpdate is required.');
        } catch (PermissionDeniedException $exception) {
            self::assertContains('StartupUpdate', $exception->missing);
        }

        $checks = 0;
        try {
            $service->save($schema, ['preset' => 'easy'], $runtime, function () use (&$checks, $granted): ServerRuntime {
                $checks++;

                return new ServerRuntime($checks === 1 ? 'offline' : 'running', false, [], $granted);
            });
            self::fail('TOCTOU must abort the variable write.');
        } catch (ServerNotOfflineException) {
            self::assertSame('hard', $gateway->values['GWS_VALHEIM_PRESET']);
            self::assertArrayNotHasKey('.game-world-settings-backups/GWS_VALHEIM_PRESET.20261213T112200Z-2.bak', $files->files);
        }

        $missing = new ArrayServerVariables([]);
        $missingService = new WorldSettingsService($files, new BackupService($files), false, $missing);
        $notice = $missingService->load($schema, [], $granted, 'en');
        self::assertContains('preset', $notice->lockedFieldIds);
        self::assertStringContainsString('GWS_VALHEIM_PRESET', $notice->notices['preset']);
        $missingService->save($schema, ['preset' => 'easy'], $runtime, static fn (): ServerRuntime => $runtime);
        self::assertSame([], $missing->writes);
    }

    public function test_bepinex_round_trip_backup_and_restore(): void
    {
        $cfg = <<<'CFG'
[General]
## Turns the feature on
# Setting type: Boolean
# Default value: true

Enabled = true

[Numbers]
# Setting type: Int32
# Default value: 5
# Acceptable value range: From 0 to 10
Count = 5

# Setting type: String
# Acceptable values: Easy, Normal, Hard
Mode = Normal

keep this line
CFG;
        $parser = new BepInExCfgParser();
        self::assertSame($cfg, $parser->serialize($parser->parse($cfg)));

        $files = new MemoryFileStore();
        $files->files['BepInEx/config/mod.cfg'] = $cfg;
        $provider = new BepInExSchemaProvider();
        $plan = $provider->plan($files, 'pt-BR');
        self::assertSame('Mods / BepInEx', $plan['tabs'][0]['label']);
        $fields = $plan['tabs'][0]['sections'][0]['fields'];
        $enabled = $this->fieldByLabel($fields, 'Enabled');
        $count = $this->fieldByLabel($plan['tabs'][0]['sections'][0]['fields'], 'Count');
        self::assertSame('toggle', $enabled['component']);
        self::assertTrue($enabled['value']);
        self::assertSame('number', $count['component']);
        self::assertSame(0.0, $count['min']);
        self::assertSame(10.0, $count['max']);
        $mode = $this->fieldByLabel($plan['tabs'][0]['sections'][0]['fields'], 'Mode');
        self::assertSame('select', $mode['component']);
        self::assertArrayHasKey('Hard', $mode['options']);

        $backups = new BackupService($files, static fn (): DateTimeImmutable => new DateTimeImmutable('2026-12-13T11:22:00Z'));
        $runtime = new ServerRuntime('offline', false, [], ['FileReadContent', 'FileUpdate']);
        $submitted = $plan['values'];
        $submitted[$enabled['id']] = false;
        $provider->save($files, $backups, $submitted, $runtime, static fn (): ServerRuntime => $runtime);
        self::assertStringContainsString('Enabled = false', $files->files['BepInEx/config/mod.cfg']);
        self::assertStringContainsString('## Turns the feature on', $files->files['BepInEx/config/mod.cfg']);
        self::assertStringContainsString('keep this line', $files->files['BepInEx/config/mod.cfg']);
        self::assertNotEmpty($provider->backupNames($files, $backups));

        $backup = $provider->backupNames($files, $backups)[0];
        $provider->restore($files, $backups, $backup, static fn (): ServerRuntime => $runtime);
        self::assertStringContainsString('Enabled = true', $files->files['BepInEx/config/mod.cfg']);
    }

    public function test_xml_preserves_comments_unknown_properties_and_escapes(): void
    {
        $schema = (new JsonSchemaProvider(PluginPaths::schemasDirectory()))->find('7dtd');
        self::assertNotNull($schema);
        $xml = <<<'XML'
<?xml version="1.0"?>
<ServerSettings>
    <!-- keep -->
    <property name="GameName" value="HasdrubinhoHard"/>
    <property name="UnknownFuture" value="stay &amp; here"/>
    <property name="SandboxCode" value="A"/>
</ServerSettings>
XML;
        $files = new MemoryFileStore();
        $files->files['serverconfig.xml'] = $xml;
        $service = new WorldSettingsService($files, new BackupService($files));
        $granted = ['FileReadContent', 'FileUpdate'];
        $loaded = $service->load($schema, [], $granted, 'en');
        self::assertArrayHasKey('sandbox_v3', $loaded->activeFeatures);
        self::assertSame('HasdrubinhoHard', $loaded->values['GameName']);

        $service->save(
            $schema,
            ['GameName' => 'A&B"C'],
            new ServerRuntime('offline', false, [], $granted),
            static fn (): ServerRuntime => new ServerRuntime('offline', false, [], $granted),
        );
        $saved = $files->files['serverconfig.xml'];
        self::assertStringContainsString('value="A&amp;B&quot;C"', $saved);
        self::assertStringContainsString('<!-- keep -->', $saved);
        self::assertStringContainsString('UnknownFuture', $saved);
        self::assertStringContainsString('stay &amp; here', $saved);
        self::assertStringContainsString('value="A"', $saved);
    }

    public function test_sandbox_code_round_trip_uses_published_v3_vectors_and_keeps_unknown_blocks(): void
    {
        $codec = SevenDtdSandboxCodec::fromCatalog();
        self::assertSame('AAAGCDA', $codec->encode('A', [
            'RangedDamage' => '0.85',
            'BiomeProgression' => 'False',
        ], [], true));

        $sample = 'AAAGABGACGADGARJAMJBUEBHIBOACDACVDCFBCHCCOHDAGDKKEHKFFAETA';
        $blocks = $codec->blocks($sample);
        self::assertSame('RangedDamage', $blocks[0]['property']);
        self::assertSame('0.85', $blocks[0]['value']);
        self::assertSame($sample, $codec->encode($sample, ['RangedDamage' => '0.85'], [], true));

        $withUnknown = 'AAAGZZACDA';
        $kept = $codec->encode($withUnknown, ['RangedDamage' => '1'], [], true);
        self::assertStringContainsString('ZZA', $kept);
        self::assertStringNotContainsString('AAG', $kept);
        self::assertStringContainsString('CDA', $kept);

        $schema = (new JsonSchemaProvider(PluginPaths::schemasDirectory()))->find('7dtd');
        self::assertNotNull($schema);
        $files = new MemoryFileStore();
        $files->files['serverconfig.xml'] = '<ServerSettings><property name="SandboxCode" value="AAAGZZACDA"/></ServerSettings>';
        $service = new WorldSettingsService($files, new BackupService($files));
        $loaded = $service->load($schema, [], ['FileReadContent'], 'pt-BR');
        self::assertSame('0.85', $loaded->values['RangedDamage']);
        self::assertSame('False', $loaded->values['BiomeProgression']);
        $service->save(
            $schema,
            ['RangedDamage' => '1', 'BiomeProgression' => false],
            new ServerRuntime('exited', false, [], ['FileReadContent', 'FileUpdate']),
            static fn (): ServerRuntime => new ServerRuntime('exited', false, [], ['FileReadContent', 'FileUpdate']),
        );
        self::assertStringContainsString('ZZA', $files->files['serverconfig.xml']);
        self::assertDoesNotMatchRegularExpression('/AAAG/', $files->files['serverconfig.xml']);
    }

    /** @param list<array<string, mixed>> $fields */
    private function fieldByLabel(array $fields, string $label): array
    {
        foreach ($fields as $field) {
            if ($field['label'] === $label) {
                return $field;
            }
        }

        self::fail('Missing '.$label);
    }
}

final class ArrayServerVariables implements \FlyingTarrask\GameWorldSettings\Storage\ServerVariableGateway
{
    /** @var list<string> */
    public array $writes = [];

    /** @param array<string, string> $values */
    public function __construct(public array $values)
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
        $this->writes[] = $name;
        $this->values[$name] = $value;
    }
}
