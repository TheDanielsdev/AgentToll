#!/usr/bin/env bash
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT_DIR"

VERSION="$(grep -E '^\s*\*\s*Version:' agenttoll-wp.php | head -n1 | sed -E 's/.*Version:\s*([^ ]+).*/\1/')"
if [[ -z "$VERSION" ]]; then
  echo "Could not determine plugin version from agenttoll-wp.php" >&2
  exit 1
fi

ZIP_NAME="agenttoll-wp-${VERSION}.zip"
STAGE_DIR="$(mktemp -d)"
trap 'rm -rf "$STAGE_DIR"' EXIT

mkdir -p "$STAGE_DIR/agenttoll-wp"
rsync -a --exclude-from=.distignore --exclude="dist/" --exclude="*.zip" ./ "$STAGE_DIR/agenttoll-wp/"

rm -f "$ZIP_NAME"
(cd "$STAGE_DIR" && zip -qr "$ROOT_DIR/$ZIP_NAME" agenttoll-wp)
echo "Built $ROOT_DIR/$ZIP_NAME"
