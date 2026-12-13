#!/usr/bin/env bash
# Build dist/game-world-settings.zip with plugin.json at the archive root.
set -euo pipefail

root="$(cd "$(dirname "$0")/.." && pwd)"
cd "$root"
mkdir -p dist
rm -f dist/game-world-settings.zip

zip -r dist/game-world-settings.zip \
    plugin.json \
    composer.json \
    LICENSE \
    README.md \
    THIRD-PARTY-NOTICES \
    config \
    src \
    lang \
    resources \
    schemas \
    -x '*.DS_Store' '*/.DS_Store'

python3 - <<'PY'
import zipfile
names = zipfile.ZipFile("dist/game-world-settings.zip").namelist()
if "plugin.json" not in names:
    raise SystemExit("plugin.json is missing from the archive root")
banned = [name for name in names if name.startswith(("tests/", "scripts/", ".github/", "vendor/", ".git"))]
if banned:
    raise SystemExit("archive contains excluded paths: " + ", ".join(banned))
PY

echo "Wrote dist/game-world-settings.zip"
