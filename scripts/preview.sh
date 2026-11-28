#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
# Serve only review material. Keep repository metadata and local configuration private.
root=$(mktemp -d)
trap 'rm -rf "$root"' EXIT
mkdir -p "$root/wp-content/themes/qotbimeh"
cp -R preview "$root/"
cp -R wp-content/themes/qotbimeh/{assets,style.css} "$root/wp-content/themes/qotbimeh/"
echo "Open http://localhost:${PORT:-3000}/preview/"
python3 -m http.server "${PORT:-3000}" --bind 127.0.0.1 --directory "$root"
