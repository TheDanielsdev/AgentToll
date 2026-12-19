#!/usr/bin/env bash
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT_DIR"

VERSION="$(grep -E '^\s*\*\s*Version:' agenttoll.php | head -n1 | sed -E 's/.*Version:\s*([^ ]+).*/\1/')"
if [[ -z "$VERSION" ]]; then
  echo "Could not determine plugin version from agenttoll.php" >&2
  exit 1
fi

STAGE_ONLY=false
if [[ "${1:-}" == "--stage-only" ]]; then
  STAGE_ONLY=true
fi

ZIP_NAME="agenttoll-${VERSION}.zip"
BUILD_DIR="$ROOT_DIR/build"
STAGE_DIR="$BUILD_DIR/agenttoll"

rm -rf "$BUILD_DIR"
mkdir -p "$STAGE_DIR"
rsync -a --exclude-from=.distignore --exclude="build/" --exclude="dist/" --exclude="*.zip" ./ "$STAGE_DIR/"

if [[ "$STAGE_ONLY" == "true" ]]; then
  echo "Staged $STAGE_DIR"
  exit 0
fi

rm -f "$ZIP_NAME"
(cd "$BUILD_DIR" && zip -qr "$ROOT_DIR/$ZIP_NAME" agenttoll)
rm -rf "$BUILD_DIR"
echo "Built $ROOT_DIR/$ZIP_NAME"
