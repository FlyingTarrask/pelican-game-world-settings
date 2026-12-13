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

        $workbench = $schema->field('noworkbench');
        self::assertNotNull($workbench);
        self::assertSame('noworkbench', $workbench->token);
        self::assertSame('No workbench', $workbench->label['en']);
        self::assertSame('Sem bancada', $workbench->label['pt-BR']);
        self::assertFalse($loaded->values['noworkbench']);

        $service->save($schema, ['preset' => 'hard', 'nomap' => true, 'fire' => true, 'noworkbench' => true], $runtime, static fn (): ServerRuntime => $runtime);
        self::assertSame('hard', $gateway->values['GWS_VALHEIM_PRESET']);
        self::assertSame('nomap fire noworkbench', $gateway->values['GWS_VALHEIM_SETKEYS']);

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
        $outcome = $missingService->save($schema, ['preset' => 'easy'], $runtime, static fn (): ServerRuntime => $runtime);
        self::assertSame([], $missing->writes);
        self::assertTrue($outcome->nothingWritable);
        self::assertFalse($outcome->wrote);
        self::assertContains('GWS_VALHEIM_PRESET', $outcome->missingVariables);
        self::assertContains('GWS_VALHEIM_SETKEYS', $outcome->missingVariables);
        $loadedMissing = $missingService->load($schema, [], $granted, 'en');
        self::assertTrue($loadedMissing->allServerVariablesMissing);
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
        $withoutNewline = "Enabled = true";
        self::assertSame($withoutNewline, $parser->serialize($parser->parse($withoutNewline)));
        $withNewline = "Enabled = true\n";
        self::assertSame($withNewline, $parser->serialize($parser->parse($withNewline)));
        self::assertSame("Enabled = true\r\n", $parser->serialize($parser->parse("Enabled = true\r\n")));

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

    public function test_bepinex_writes_only_dirty_files_and_checks_runtime_first(): void
    {
        $parser = new BepInExCfgParser();
        $untouched = "Enabled = true\n";
        $files = new MemoryFileStore();
        $files->files['BepInEx/config/a.cfg'] = $untouched;
        $files->files['BepInEx/config/b.cfg'] = "Count = 1\n";
        $provider = new BepInExSchemaProvider();
        $onlyB = $provider->plan($files, 'en', 'BepInEx/config/b.cfg');
        self::assertSame(['BepInEx/config/a.cfg', 'BepInEx/config/b.cfg'], $onlyB['files']);
        self::assertSame('BepInEx/config/b.cfg', $onlyB['selected']);
        self::assertCount(1, $onlyB['tabs'][0]['sections']);
        self::assertSame('Count', $onlyB['tabs'][0]['sections'][0]['fields'][0]['label']);

        $backups = new BackupService($files, static fn (): DateTimeImmutable => new DateTimeImmutable('2026-12-13T11:22:00Z'));
        $offline = new ServerRuntime('offline', false, [], ['FileReadContent', 'FileUpdate']);
        $noop = $provider->save($files, $backups, [], $offline, static fn (): ServerRuntime => $offline);
        self::assertSame(0, $noop);
        self::assertSame([], $files->puts);
        self::assertSame($untouched, $files->files['BepInEx/config/a.cfg']);

        $submitted = [];
        foreach ($provider->plan($files, 'en', 'BepInEx/config/b.cfg')['values'] as $id => $value) {
            $submitted[$id] = is_string($value) ? '9' : $value;
        }
        $written = $provider->save($files, $backups, $submitted, $offline, static fn (): ServerRuntime => $offline);
        self::assertSame(1, $written);
        self::assertSame($untouched, $files->files['BepInEx/config/a.cfg']);
        self::assertStringContainsString('Count = 9', $files->files['BepInEx/config/b.cfg']);
        self::assertSame(
            ['.game-world-settings-backups/b.cfg.20261213T112200Z.bak'],
            array_values(array_filter(array_keys($files->files), static fn (string $path): bool => str_contains($path, '.bak'))),
        );

        $puts = count($files->puts);
        try {
            $provider->save(
                $files,
                $backups,
                $submitted,
                new ServerRuntime('running', false, [], ['FileReadContent', 'FileUpdate']),
                static function (): ServerRuntime {
                    self::fail('The fresh status check must not run when the passed runtime is already running.');
                },
            );
            self::fail('A running server must block BepInEx saves.');
        } catch (ServerNotOfflineException) {
            self::assertSame($puts, count($files->puts));
        }

        self::assertSame($untouched, $parser->serialize($parser->parse($untouched)));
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

        $killing = $schema->field('PlayerKillingMode');
        self::assertNotNull($killing);
        self::assertSame('2', $killing->default);
        self::assertSame(['0', '1', '2', '3'], array_map(
            static fn (array $option): string => (string) $option['value'],
            $killing->constraints['options'],
        ));
        $files->files['serverconfig.xml'] = str_replace(
            '<property name="SandboxCode" value="A"/>',
            '<property name="PlayerKillingMode" value="2"/>'."\n".'    <property name="SandboxCode" value="A"/>',
            $files->files['serverconfig.xml'],
        );
        $service->save(
            $schema,
            ['PlayerKillingMode' => '2', 'GameName' => 'A&B"C'],
            new ServerRuntime('offline', false, [], $granted),
            static fn (): ServerRuntime => new ServerRuntime('offline', false, [], $granted),
        );
        self::assertStringContainsString('name="PlayerKillingMode" value="2"', $files->files['serverconfig.xml']);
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
