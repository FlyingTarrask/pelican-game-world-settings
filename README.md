# pelican-game-world-settings

Open-source Pelican Panel plugin that reproduces a game's in-game world and difficulty screens from a JSON DSL.

Phase 1 is Palworld 1.0 end to end: seven tabs, 122 fields, four presets (`Casual`, `Normal`, `Hard` / `Difícil`, `Hardcore`), and the single-line `OptionSettings=(...)` file. The UI is localized in English and Brazilian Portuguese (`en`, `pt-BR`), following the panel locale and falling back to English.

Plugin id: `game-world-settings`. License: MIT. This is a clean-room implementation. It does not copy code or assets from `JanPauw/palworld-settings-editor`.

## Pelican v1.0.0

Built against the public [pelican/panel v1.0.0](https://github.com/pelican/panel/tree/v1.0.0) plugin contract:

| Piece | What this plugin does |
| --- | --- |
| `plugin.json` | `id` `game-world-settings`, `panels: ["server"]`, `panel_version: ^1.0.0`, `api_version: 1`. The `meta` block is omitted so an import stays **not installed** until an admin runs Install. |
| Class | `FlyingTarrask\GameWorldSettings\GameWorldSettingsPlugin` implements `Filament\Contracts\Plugin` and `App\Contracts\Plugins\HasPluginSettings`. |
| Page discovery | `discoverPages()` on `src/Filament/Server/Pages` for the server panel. |
| Files | `App\Repositories\Daemon\DaemonFileRepository` (Wings). Paths are relative in the plugin and sent with a leading slash, which is what the panel file API uses. |
| Permissions | `FileReadContent` to open the page, `FileReadContent` + `FileUpdate` to save or restore, taken from each storage target. |
| Offline writes | Save and restore require `retrieveStatus()` of `offline` or `exited` and `!$server->isInConflictState()`. `save()` calls `forgetStatus()` and checks again **immediately before** `putContent()`, because `retrieveStatus()` caches for 15 seconds. |

Pelican v1.0.0 requires **PHP 8.4** and **Filament 5** (`filament/filament: ^5.12` in that tag's `composer.json`). The blueprint text that says Filament 3 does not match the v1.0.0 tree. This plugin uses Filament 5 schema components (`Tabs`, `Section`, `Toggle`, `Slider`, `Select`, `TextInput`) so it can boot on that panel. The domain code itself is PHP 8.2+ and is what the unit tests run.

`DaemonFileRepository`, Filament internals, and the server model are not a stable plugin API. Pin the panel image to v1.0.0 and retest before upgrading the panel.

## Install

1. Download `game-world-settings.zip` from the GitHub Release, or from the `game-world-settings` artifact on the CI run.
2. In the admin panel, import the zip (Plugins → Import), then Install.
3. The zip has `plugin.json` at the archive root. Pelican also accepts a single top-level folder.
4. Open a server whose egg matches Palworld (see below). The page is **World settings** / **Opções do mundo**.

The server must have been started at least once so `Pal/Saved/Config/LinuxServer/PalWorldSettings.ini` exists, or Wings must be able to create that directory. A missing file is created on the first save. `Pal/Saved/Config/WindowsServer/PalWorldSettings.ini` is the fallback read path.

### When the page shows up

Automatic match, any one signal is enough:

- egg name matches `(?i)palworld`
- startup command matches `PalServer(-Linux|-Win64)?-Shipping`
- one of the probe files exists (`PalWorldSettings.ini` under LinuxServer or WindowsServer, or `DefaultPalWorldSettings.ini`)

Egg tags and docker image patterns are supported by the matcher for later games. Palworld's schema does not set them.

An admin override wins over those rules. On the plugin's settings screen (admin → the plugin → settings):

- **Egg ID** and/or **Egg UUID** → schema id `palworld`
- **Debug mode** includes the underlying error in a failed save notification
- **Strict mode** refuses to save when a stored value cannot be decoded with its codec

Overrides are stored in `settings.json` inside the plugin directory (not committed). Defaults live in `config/game-world-settings.php`.

### Saving

- Subusers need **read file contents** and **update files**. The server owner already has both.
- The page shows a warning and disables Save while the server is running, starting, or in a conflict state (suspended, installing, restoring a backup, transferring, node maintenance).
- The same check runs again inside the write, after the backup is stored and before `putContent()`.
- Fields whose `managedByEnv` variable is set to a non-empty value are read-only, show which variable owns them, and are not written. An empty or missing value stays editable. A null server value falls back to the egg default, which is what Wings injects on boot. `behavior: warn` shows the notice and still allows editing.
- Presets apply on the form only, with a preview. Locked fields stay as they are. Nothing is written until Save.
- **Restore backup** lists files in `.game-world-settings-backups/` and uses the same offline and permission checks.

Backups are named `PalWorldSettings.ini.<UTC timestamp>.bak`, kept at `maxKeep` (10) per source file. Unknown `OptionSettings` keys are copied verbatim, including official typos such as `PlayerStomachDecreaceRate` and `PalAutoHpRegeneRateInSleep`.

## Layout

```
plugin.json
config/game-world-settings.php
src/GameWorldSettingsPlugin.php          Filament plugin + admin settings
src/Filament/Server/Pages/WorldSettingsPage.php
src/Schema/SettingsProvider.php          JSON DSL → tabs / sections / fields / presets
src/Schema/RuntimeTabProvider.php        Phase 2 hook (BepInEx), does not edit the DSL
src/Schema/JsonSchemaProvider.php
src/Storage/StorageAdapter.php
src/Storage/PalworldIniAdapter.php       Wings read/write
src/Storage/DaemonRemoteFileStore.php
schemas/schema.v1.json
schemas/games/palworld.json
lang/en/ui.php
lang/pt-BR/ui.php
scripts/validate_schema.py
scripts/gen_palworld.py
```

`SettingsProvider` returns normalized DTOs. A future `BepInExSchemaProvider` implements `RuntimeTabProvider` and adds its own tab from `BepInEx/config/*.cfg` without changing `schemas/games/*.json`.

## Development

```bash
composer install
vendor/bin/phpunit
python3 -m pip install jsonschema
python3 scripts/validate_schema.py
bash scripts/package-plugin.sh
```

`scripts/gen_palworld.py` regenerates `schemas/games/palworld.json`. Re-run the validator after changing a schema. CI (`.github/workflows/ci.yml`) runs PHPUnit, the validator, and uploads `game-world-settings.zip`. `.github/workflows/release.yml` publishes that zip on a `v*` tag.

The unit tests do not boot Pelican or Filament. They cover the INI parser and adapter, `managedByEnv`, `dependsOn`, presets, backup retention, and egg matching. Confirm the live page on a v1.0.0 panel: import, install, open a stopped Palworld server, apply a preset, save, and restore a backup.

## What to verify on a live panel

- Import accepts the zip and Install enables the plugin with no crash on boot.
- The server page is hidden on a non-Palworld egg and visible when the egg name, startup, probe file, or an admin mapping matches.
- A subuser without `file.update` can read but cannot save.
- Saving while the server is running is rejected, including if it starts between the button press and the Wings write.
- A field with a non-empty egg variable (for example `SERVER_NAME`) stays disabled and unchanged on disk.
- `.game-world-settings-backups/` gains a timestamped copy and drops the oldest past 10.
- PT-BR labels follow a `pt_BR` / `pt-BR` panel locale. They are translations, not a dump of the Palworld client's own strings.
