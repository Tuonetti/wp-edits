#!/usr/bin/env bash
# Runs PHPStan from its pinned release file (checked against the SHA-256 below),
# kept in tests/tmp/. Usage: bash scripts/phpstan.sh [extra phpstan arguments]
set -euo pipefail

PHPSTAN_VERSION="2.4.0"
PHPSTAN_SHA256="1c11abdb3f030d51decea6c533be6d1f7145c672a06bb1213e466857c2a57b76"

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
PHAR="$ROOT/tests/tmp/phpstan-$PHPSTAN_VERSION.phar"
mkdir -p "$ROOT/tests/tmp"

if [ ! -f "$PHAR" ]; then
	curl -sSfL -o "$PHAR.part" "https://github.com/phpstan/phpstan/releases/download/$PHPSTAN_VERSION/phpstan.phar"
	mv "$PHAR.part" "$PHAR"
fi
echo "$PHPSTAN_SHA256  $PHAR" | sha256sum --check --status || {
	echo "phpstan.sh: $PHAR does not match the pinned SHA-256; deleting it" >&2
	rm -f "$PHAR"
	exit 1
}

cd "$ROOT"
# The update checker in lib/ is loaded with require_once; build it so its path resolves.
if [ ! -f lib/plugin-update-checker/plugin-update-checker.php ]; then
	php scripts/build-lib.php
fi
php -d memory_limit=1G "$PHAR" analyse --no-progress "$@"
