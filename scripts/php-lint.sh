#!/usr/bin/env bash
# Syntax-check the plugin's own PHP files (not vendor/).
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT"

php -v | head -1

count=0
while IFS= read -r -d '' file; do
  php -l "$file" >/dev/null
  count=$((count + 1))
done < <(find . \
  -path './.git' -prune -o \
  -path './vendor' -prune -o \
  -path './build' -prune -o \
  -path './lib' -prune -o \
  -path './tests/tmp' -prune -o \
  -type f -name '*.php' -print0)

printf 'OK: linted %d PHP file(s)\n' "$count"
