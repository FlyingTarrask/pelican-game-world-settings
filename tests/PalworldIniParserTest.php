<?php

declare(strict_types=1);

namespace FlyingTarrask\GameWorldSettings\Tests;

use FlyingTarrask\GameWorldSettings\Exception\IniParseException;
use FlyingTarrask\GameWorldSettings\Exception\PathTraversalException;
use FlyingTarrask\GameWorldSettings\Schema\DocumentMapper;
use FlyingTarrask\GameWorldSettings\Storage\PalworldCodec;
use FlyingTarrask\GameWorldSettings\Storage\PalworldIniAdapter;
use FlyingTarrask\GameWorldSettings\Storage\PalworldIniParser;
use FlyingTarrask\GameWorldSettings\Support\PathGuard;
use PHPUnit\Framework\TestCase;

final class PalworldIniParserTest extends TestCase
{
    private const SECTION = '/Script/Pal.PalGameWorldSettings';

    private const SAMPLE = <<<'INI'
; keep me
[/Script/Pal.PalGameWorldSettings]
OptionSettings=(ServerName="Hello, \"World\"",ServerPassword="a,b",ExpRate=1.500000,CrossplayPlatforms=(Steam,Xbox,PS5,Mac),UnknownFutureKey=1.25,PlayerStomachDecreaceRate=1.000000,bEnableInvaderEnemy=True,PalAutoHpRegeneRateInSleep=2.000000,DeathPenalty=Item,DenyTechnologyList=)

[OtherSection]
Keep=Yes
INI;

    public function test_round_trip_preserves_quotes_commas_lists_and_unknown_keys(): void
    {
        $parser = new PalworldIniParser();
        $document = $parser->parse(self::SAMPLE, self::SECTION, 'OptionSettings');

        self::assertSame('Hello, "World"', PalworldCodec::decode('quoted_string', (string) $document->rawFor('ServerName')));
        self::assertSame('a,b', PalworldCodec::decode('quoted_string', (string) $document->rawFor('ServerPassword')));
        self::assertSame(['Steam', 'Xbox', 'PS5', 'Mac'], PalworldCodec::decode('paren_list', (string) $document->rawFor('CrossplayPlatforms')));
        self::assertSame('1.25', $document->rawFor('UnknownFutureKey'));
        self::assertSame('1.000000', $document->rawFor('PlayerStomachDecreaceRate'));
        self::assertTrue(PalworldCodec::decode('bool_true_false', (string) $document->rawFor('bEnableInvaderEnemy')));
        self::assertSame(self::SAMPLE, $parser->serialize($document));
    }

    public function test_updating_one_key_keeps_typos_unknown_keys_and_other_sections(): void
    {
        $parser = new PalworldIniParser();
        $document = $parser->parse(self::SAMPLE, self::SECTION, 'OptionSettings');
        $updated = $parser->applyRaw($document, [
            'ExpRate' => PalworldCodec::encode('float_fixed6', 2),
        ], ['PlayerStomachDecreaceRate']);
        $serialized = $parser->serialize($updated);

        self::assertStringContainsString('ExpRate=2.000000', $serialized);
        self::assertStringContainsString('UnknownFutureKey=1.25', $serialized);
        self::assertStringContainsString('PlayerStomachDecreaceRate=1.000000', $serialized);
        self::assertStringContainsString('PalAutoHpRegeneRateInSleep=2.000000', $serialized);
        self::assertStringContainsString('ServerName="Hello, \\"World\\""', $serialized);
        self::assertStringContainsString("[OtherSection]\nKeep=Yes", $serialized);
        self::assertStringNotContainsString('PlayerStomachDecreaseRate', $serialized);
    }

    public function test_codecs_encode_bools_floats_and_parenthesized_lists(): void
    {
        self::assertSame('True', PalworldCodec::encode('bool_true_false', true));
        self::assertSame('False', PalworldCodec::encode('bool_true_false', false));
        self::assertSame('1.500000', PalworldCodec::encode('float_fixed6', 1.5));
        self::assertSame('15', PalworldCodec::encode('integer', 15));
        self::assertSame('(Steam,Xbox)', PalworldCodec::encode('paren_list', ['Steam', 'Xbox']));
        self::assertSame('("A","B, C")', PalworldCodec::encode('paren_list_quoted', ['A', 'B, C']));
        self::assertSame([], PalworldCodec::decode('paren_list_quoted', ''));
    }

    public function test_trailing_comma_is_preserved(): void
    {
        $parser = new PalworldIniParser();
        $original = "[/Script/Pal.PalGameWorldSettings]\nOptionSettings=(ExpRate=1.000000,BuildingNameDisplayCacheTTLSeconds=60,)\n";
        $document = $parser->parse($original, self::SECTION, 'OptionSettings');

        self::assertTrue($document->trailingComma);
        self::assertSame($original, $parser->serialize($document));
    }

    public function test_malformed_and_duplicate_files_are_rejected(): void
    {
        $parser = new PalworldIniParser();

        $this->expectException(IniParseException::class);
        $parser->parse('OptionSettings=(ExpRate=1', self::SECTION, 'OptionSettings');
    }

    public function test_duplicate_keys_are_rejected(): void
    {
        $parser = new PalworldIniParser();

        $this->expectException(IniParseException::class);
        $parser->parse('OptionSettings=(ExpRate=1.000000,ExpRate=2.000000)', self::SECTION, 'OptionSettings');
    }

    public function test_missing_tuple_is_rejected_and_empty_file_is_creatable(): void
    {
        $parser = new PalworldIniParser();
        $empty = $parser->parse("   \n", self::SECTION, 'OptionSettings');
        self::assertFalse($empty->existed);
        self::assertStringContainsString('['.self::SECTION.']', $parser->serialize($empty));

        $this->expectException(IniParseException::class);
        $parser->parse("[Other]\nFoo=Bar\n", self::SECTION, 'OptionSettings');
    }

    public function test_adapter_rejects_path_traversal_before_touching_files(): void
    {
        $store = new MemoryFileStore();
        $storage = DocumentMapper::toSchema($this->schemaWithPath('../etc/passwd'))->storage('palworld_ini');
        self::assertNotNull($storage);

        try {
            (new PalworldIniAdapter($storage))->read($store);
            self::fail('Expected path traversal to be rejected.');
        } catch (PathTraversalException) {
            self::assertSame([], $store->reads);
            self::assertSame([], $store->puts);
        }

        $this->expectException(PathTraversalException::class);
        PathGuard::assertRelative('/etc/passwd');
    }

    public function test_adapter_reads_windows_fallback_and_writes_a_missing_file(): void
    {
        $store = new MemoryFileStore();
        $store->files['Pal/Saved/Config/WindowsServer/PalWorldSettings.ini'] = "OptionSettings=(ExpRate=1.000000)\n";
        $storage = DocumentMapper::toSchema($this->schemaWithPath(
            'Pal/Saved/Config/LinuxServer/PalWorldSettings.ini',
            ['Pal/Saved/Config/WindowsServer/PalWorldSettings.ini'],
        ))->storage('palworld_ini');
        self::assertNotNull($storage);

        $adapter = new PalworldIniAdapter($storage);
        $snapshot = $adapter->read($store);
        self::assertSame('Pal/Saved/Config/WindowsServer/PalWorldSettings.ini', $snapshot->path);
        self::assertSame(1.0, PalworldCodec::decode('float_fixed6', (string) $snapshot->document->rawFor('ExpRate')));

        $empty = new MemoryFileStore();
        $created = $adapter->read($empty);
        $rendered = $adapter->render($created, ['ExpRate' => 1.5], ['ExpRate' => 'float_fixed6'], [], false);
        self::assertStringContainsString('ExpRate=1.500000', $rendered);
        self::assertStringContainsString('['.self::SECTION.']', $rendered);
    }

    /** @param list<string> $fallbacks
     *  @return array<string, mixed>
     */
    private function schemaWithPath(string $path, array $fallbacks = []): array
    {
        return [
            'id' => 'palworld',
            'game' => ['name' => ['en' => 'Palworld']],
            'match' => ['eggNamePatterns' => ['palworld']],
            'storage' => [[
                'id' => 'palworld_ini',
                'adapter' => 'palworld_ini',
                'requiredPermissions' => [
                    'read' => ['FileReadContent'],
                    'write' => ['FileReadContent', 'FileUpdate'],
                ],
                'config' => [
                    'path' => $path,
                    'fallbackPaths' => $fallbacks,
                    'section' => self::SECTION,
                    'wrapper' => 'OptionSettings',
                ],
            ]],
            'tabs' => [[
                'id' => 'main',
                'label' => ['en' => 'Main'],
                'sections' => [[
                    'id' => 'main.s',
                    'fields' => [[
                        'id' => 'ExpRate',
                        'type' => 'slider',
                        'label' => ['en' => 'EXP'],
                        'binding' => ['storage' => 'palworld_ini', 'key' => 'ExpRate', 'codec' => 'float_fixed6'],
                    ]],
                ]],
            ]],
        ];
    }
}
