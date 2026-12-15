# pelican-game-world-settings

Open-source Pelican Panel plugin that reproduces a game's in-game world and difficulty screens from a JSON DSL.

v1.0.0 covers three games. The UI is localized in English and Brazilian Portuguese (`en`, `pt-BR`), following the panel locale and falling back to English.

- **Palworld 1.0.** Seven tabs, 122 fields, presets Casual, Normal, Hard / Difícil, and Hardcore. Edits `Pal/Saved/Config/LinuxServer/PalWorldSettings.ini`. A trailing comma before `)` is kept. A save that does not change the file does not write and does not create a backup. Egg hatch time uses a piecewise slider (0–2 in steps of 0.5, then coarser steps up to 240) so 0.5, 1 and 2 stay easy to pick.
- **Valheim.** The in-game World Modifiers screen (Normal, Casual, Easy, Hard, Hardcore, Immersive, Hammer Mode, plus combat, death penalty, resources, raids, portals, and the setkeys for no build cost, player-based events, passive enemies, no map, fire hazards, and no workbench). Values go to dedicated `GWS_VALHEIM_*` egg variables. The plugin does not edit `servers.startup`. If a variable is missing, the field stays read-only and names the variable to add.
- **7 Days to Die V 3.4.x.** General, Basic, Advanced, and Multiplayer. `serverconfig.xml` properties stay in place, including comments and unknown properties. Gameplay options are the V3 `SandboxCode` and appear only when that property exists. The codec follows the MIT specification from BoQsc/7dtd-sandbox-code-tools (see `THIRD-PARTY-NOTICES`).
- **BepInEx.** Any server with `BepInEx/config/*.cfg` gets a Mods / BepInEx tab. Comments and unknown lines are preserved. This is not part of the static JSON DSL.

Plugin id: `game-world-settings`. License: MIT. This is a clean-room implementation. It does not copy code or assets from `JanPauw/palworld-settings-editor`.

## Pelican v1.0.0

Built against the public [pelican/panel v1.0.0](https://github.com/pelican/panel/tree/v1.0.0) plugin contract:

| Piece | What this plugin does |
| --- | --- |
| `plugin.json` | `id` `game-world-settings`, `panels: ["server"]`, `panel_version: ^1.0.0`, `api_version: 1`. The `meta` block is omitted so an import stays **not installed** until an admin runs Install. |
| Class | `FlyingTarrask\GameWorldSettings\GameWorldSettingsPlugin` implements `Filament\Contracts\Plugin` and `App\Contracts\Plugins\HasPluginSettings`. |
| Page discovery | `discoverPages()` on `src/Filament/Server/Pages` for the server panel. |
| Files | `App\Repositories\Daemon\DaemonFileRepository` (Wings). Paths are relative in the plugin and sent with a leading slash, which is what the panel file API uses. |
| Permissions | Open the page with read access to at least one tab. File-backed games and BepInEx need `FileReadContent`. Valheim world modifiers need `StartupRead` (`startup.read`). Save needs that target's write permission (`FileUpdate`, or `StartupUpdate` / `startup.update` for Valheim). Owners, and admins who can update the server, receive every subuser permission from `$user->can()` — including startup — the same way Pelican v1.0.0 `User::hasPermission()` does. A missing permission locks that tab; it does not return HTTP 500. |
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

`SettingsProvider` returns normalized DTOs. `BepInExSchemaProvider` implements `RuntimeTabProvider` and adds one mod file at a time from `BepInEx/config/*.cfg` without changing `schemas/games/*.json`.

## Valheim egg variables

The plugin never edits `servers.startup`. On an existing Valheim egg, add these seven variables in the egg's variable list (`user_editable` on, empty default for the setkeys) and append the flags below to the startup command you already use. Keep `-world`, `-savedir`, and any log redirect.

| Environment variable | Default | Allowed values |
| --- | --- | --- |
| `GWS_VALHEIM_PRESET` | `normal` | `normal`, `casual`, `easy`, `hard`, `hardcore`, `immersive`, `hammer` |
| `GWS_VALHEIM_COMBAT` | `default` | `veryeasy`, `easy`, `default`, `hard`, `veryhard` |
| `GWS_VALHEIM_DEATH_PENALTY` | `default` | `casual`, `veryeasy`, `easy`, `default`, `hard`, `hardcore` |
| `GWS_VALHEIM_RESOURCES` | `default` | `muchless`, `less`, `default`, `more`, `muchmore`, `most` |
| `GWS_VALHEIM_RAIDS` | `default` | `none`, `muchless`, `less`, `default`, `more`, `muchmore` |
| `GWS_VALHEIM_PORTALS` | `default` | `casual`, `default`, `hard`, `veryhard` |
| `GWS_VALHEIM_SETKEYS` | empty | space-separated `nobuildcost`, `playerevents`, `passivemobs`, `nomap`, `fire`, `noworkbench` |

Suggested rules, one per variable: `required|in:...` using the list above. `GWS_VALHEIM_SETKEYS` can be `nullable`.

Append this to the dedicated-server command, after the existing arguments:

```bash
-preset ${GWS_VALHEIM_PRESET} \
-modifier combat ${GWS_VALHEIM_COMBAT} \
-modifier deathpenalty ${GWS_VALHEIM_DEATH_PENALTY} \
-modifier resources ${GWS_VALHEIM_RESOURCES} \
-modifier raids ${GWS_VALHEIM_RAIDS} \
-modifier portals ${GWS_VALHEIM_PORTALS} \
$(for key in ${GWS_VALHEIM_SETKEYS}; do printf -- '-setkey %s ' "$key"; done)
```

`-modifier` stays after `-preset`. An empty `GWS_VALHEIM_SETKEYS` adds no `-setkey`. Until these variables exist on the server, the World Modifiers fields stay locked and Save does not pretend they were written.

## Development

```bash
composer install
vendor/bin/phpunit
python3 -m pip install jsonschema
python3 scripts/validate_schema.py
bash scripts/package-plugin.sh
```

`scripts/gen_palworld.py` regenerates `schemas/games/palworld.json`. Re-run the validator after changing a schema. CI (`.github/workflows/ci.yml`) runs PHPUnit, the validator, and uploads `game-world-settings.zip`. `.github/workflows/release.yml` publishes that zip on a `v*` tag.

The unit tests do not boot Pelican or Filament. They cover the Palworld INI parser (including the trailing comma and no-op save), backup retention, the TOCTOU cleanup, Valheim variables, BepInEx cfg files, `serverconfig.xml`, and the V3 SandboxCode vectors from the MIT catalog.

## What to verify on a live panel

- Import accepts the zip and Install enables the plugin with no crash on boot.
- The server page is hidden until the egg matches Palworld, Valheim, or 7 Days to Die, an admin mapping matches, or `BepInEx/config` contains `.cfg` files.
- A subuser without the storage write permission can read that tab but cannot save it. Palworld and 7 Days to Die need file update. Valheim world modifiers need startup read to view and startup update to save. On a Valheim server that also has BepInEx configs, file read alone still opens Mods / BepInEx; the world-modifier tab shows a permission notice instead of failing the page. A user who cannot read any tab does not see the page.
- Saving while the server is running is rejected. If the server starts after the backup is created and before the write, that backup is deleted.
- A field with a non-empty egg variable (for example `SERVER_NAME`) stays disabled and unchanged on disk.
- `.game-world-settings-backups/` gains a timestamped copy and drops the oldest past 10. An unchanged Palworld form does not write and does not add a backup. A trailing `,)` in `OptionSettings` stays.
- Valheim fields stay read-only, with the variable name, until the matching `GWS_VALHEIM_*` egg variable exists. Wire those variables into the egg startup yourself.
- On 7 Days to Die V3, Basic and Advanced show up when `SandboxCode` is present. Unknown blocks in that code stay put.
- PT-BR labels follow a `pt_BR` / `pt-BR` panel locale. They are translations, not a dump of the game client's own strings.
