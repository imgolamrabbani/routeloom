#!/usr/bin/env bash
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
PLUGIN_DIR="$(cd "$SCRIPT_DIR/.." && pwd)"
mkdir -p "$PLUGIN_DIR/../dist-packages"
OUT_DIR="$(cd "$PLUGIN_DIR/../dist-packages" && pwd)"
STAGE_DIR="$PLUGIN_DIR/.pkg-stage"
VERSION="$(grep -E "define\('ROUTELOOM_VERSION'" "$PLUGIN_DIR/routeloom.php" | sed -E "s/.*'([^']+)'\);/\1/")"
VERSION="${VERSION:-1.0.0}"
ZIP_PATH="$OUT_DIR/routeloom-${VERSION}.zip"

rm -rf "$STAGE_DIR" "$ZIP_PATH"
mkdir -p "$STAGE_DIR/routeloom"

cp "$PLUGIN_DIR/routeloom.php" "$STAGE_DIR/routeloom/"
cp "$PLUGIN_DIR/readme.txt" "$STAGE_DIR/routeloom/"
cp "$PLUGIN_DIR/uninstall.php" "$STAGE_DIR/routeloom/"
cp "$PLUGIN_DIR/LICENSE" "$STAGE_DIR/routeloom/"
cp -R "$PLUGIN_DIR/src" "$STAGE_DIR/routeloom/"
cp -R "$PLUGIN_DIR/includes" "$STAGE_DIR/routeloom/"
cp -R "$PLUGIN_DIR/assets" "$STAGE_DIR/routeloom/"

(cd "$STAGE_DIR" && zip -r -q "$ZIP_PATH" routeloom)
rm -rf "$STAGE_DIR"

ls -lh "$ZIP_PATH"
