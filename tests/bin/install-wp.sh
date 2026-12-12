#!/usr/bin/env bash
# Sets up WordPress for the plugin's tests, on SQLite, with no database server.
#
#   bash tests/bin/install-wp.sh [<wordpress-version>|latest]
#
# Creates, under tests/tmp/:
#   wordpress-<v>/   WordPress <v> (from github.com/WordPress/WordPress) with the SQLite drop-in,
#                    used by the integration tests through the WordPress test library
#   wp-tests-<v>/    the WordPress test library of the same version (wordpress-develop, sparse)
#   site-<v>/        a second copy served by `php -S` for the HTTP tests, installed with WP-CLI
#   wp-cli.phar      WP-CLI
#   env.sh, env.php  which version the tests use
# Running it again for the same version only resets the HTTP site.
set -euo pipefail

SQLITE_TAG="v3.1.3"
WP_CLI_VERSION="3.0.1"
HTTP_PORT="${WPE_TEST_PORT:-8899}"

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
TMP="$ROOT/tests/tmp"
mkdir -p "$TMP"

version="${1:-latest}"
if [ "$version" = "latest" ]; then
	version="$(git ls-remote --tags https://github.com/WordPress/WordPress | awk -F/ '{print $3}' \
		| grep -E '^[0-9]+\.[0-9]+(\.[0-9]+)?$' | sort -V | tail -1)"
elif ! printf '%s' "$version" | grep -qE '^[0-9]+\.[0-9]+(\.[0-9]+)?$'; then
	echo "install-wp: version must look like 6.6 or 6.6.2, or be 'latest'" >&2
	exit 1
elif ! printf '%s' "$version" | grep -qE '^[0-9]+\.[0-9]+\.[0-9]+$'; then
	# 6.6 -> newest 6.6.x
	version="$(git ls-remote --tags https://github.com/WordPress/WordPress | awk -F/ '{print $3}' \
		| grep -E "^${version//./\\.}(\.[0-9]+)?$" | sort -V | tail -1)"
fi
echo "WordPress $version"

wp_dir="$TMP/wordpress-$version"
tests_dir="$TMP/wp-tests-$version"
site_dir="$TMP/site-$version"

# WordPress itself.
if [ ! -f "$wp_dir/wp-settings.php" ]; then
	rm -rf "$wp_dir"
	git clone --quiet --depth 1 --branch "$version" https://github.com/WordPress/WordPress "$wp_dir" 2>/dev/null
	rm -rf "$wp_dir/.git"
fi

# The test library of the same version.
if [ ! -f "$tests_dir/tests/phpunit/includes/bootstrap.php" ]; then
	rm -rf "$tests_dir"
	git clone --quiet --depth 1 --branch "$version" --filter=blob:none --sparse \
		https://github.com/WordPress/wordpress-develop "$tests_dir" 2>/dev/null
	git -C "$tests_dir" sparse-checkout set tests/phpunit/includes tests/phpunit/data >/dev/null
fi

# The SQLite database integration, with its links resolved.
if [ ! -f "$TMP/sqlite-plugin/load.php" ]; then
	rm -rf "$TMP/sqlite-src" "$TMP/sqlite-plugin"
	git clone --quiet --depth 1 --branch "$SQLITE_TAG" https://github.com/WordPress/sqlite-database-integration "$TMP/sqlite-src" 2>/dev/null
	cp -rL "$TMP/sqlite-src/packages/plugin-sqlite-database-integration" "$TMP/sqlite-plugin"
	rm -rf "$TMP/sqlite-src"
fi

# WP-CLI.
if [ ! -f "$TMP/wp-cli.phar" ]; then
	curl -sSfL -o "$TMP/wp-cli.phar" \
		"https://github.com/wp-cli/wp-cli/releases/download/v${WP_CLI_VERSION}/wp-cli-${WP_CLI_VERSION}.phar"
fi

add_sqlite() { # <wordpress dir>
	rm -rf "$1/wp-content/plugins/sqlite-database-integration"
	cp -r "$TMP/sqlite-plugin" "$1/wp-content/plugins/sqlite-database-integration"
	sed -e "s#{SQLITE_IMPLEMENTATION_FOLDER_PATH}#$1/wp-content/plugins/sqlite-database-integration#" \
		-e "s#{SQLITE_PLUGIN}#sqlite-database-integration/load.php#" \
		"$TMP/sqlite-plugin/db.copy" > "$1/wp-content/db.php"
}

# Integration tests: the test library installs its own tables on every run.
add_sqlite "$wp_dir"
rm -f "$wp_dir/wp-content/plugins/wp-edits-by-tuonetti"
ln -sfn "$ROOT" "$wp_dir/wp-content/plugins/wp-edits-by-tuonetti"
cat > "$tests_dir/wp-tests-config.php" <<PHP
<?php
define( 'ABSPATH', '$wp_dir/' );
define( 'DB_PATH', '$TMP/integration-$version.sqlite' );
define( 'DB_NAME', 'wordpress_tests' );
define( 'DB_USER', 'root' );
define( 'DB_PASSWORD', '' );
define( 'DB_HOST', 'localhost' );
define( 'DB_CHARSET', 'utf8mb4' );
define( 'DB_COLLATE', '' );
define( 'WP_DEFAULT_THEME', 'default' );
define( 'WP_TESTS_DOMAIN', 'example.org' );
define( 'WP_TESTS_EMAIL', 'admin@example.org' );
define( 'WP_TESTS_TITLE', 'Test Blog' );
define( 'WP_PHP_BINARY', 'php' );
define( 'WPLANG', '' );
define( 'WP_DEBUG', true );
\$table_prefix = 'wptests_';
PHP

# HTTP tests: a fresh site every time this script runs.
rm -rf "$site_dir" "$TMP/site-$version.sqlite" "$TMP/site-debug.log"
cp -r "$wp_dir" "$site_dir"
add_sqlite "$site_dir"
mkdir -p "$site_dir/wp-content/mu-plugins"
cp "$ROOT"/tests/Http/fixtures/mu-plugins/*.php "$site_dir/wp-content/mu-plugins/"
rm -f "$site_dir/wp-content/plugins/wp-edits-by-tuonetti"
ln -sfn "$ROOT" "$site_dir/wp-content/plugins/wp-edits-by-tuonetti"
root_flag=""
[ "$(id -u)" = "0" ] && root_flag="--allow-root"
wp() { php "$TMP/wp-cli.phar" --path="$site_dir" --quiet $root_flag "$@"; }
cat > "$site_dir/wp-config.php" <<PHP
<?php
define( 'DB_PATH', '$TMP/site-$version.sqlite' );
define( 'DB_NAME', 'site' );
define( 'DB_USER', 'root' );
define( 'DB_PASSWORD', '' );
define( 'DB_HOST', 'localhost' );
define( 'DB_CHARSET', 'utf8mb4' );
define( 'DB_COLLATE', '' );
define( 'WP_DEBUG', true );
define( 'WP_DEBUG_LOG', '$TMP/site-debug.log' );
define( 'WP_DEBUG_DISPLAY', false );
define( 'DISABLE_WP_CRON', true );
define( 'WP_ENVIRONMENT_TYPE', 'production' );
\$table_prefix = 'wp_';
if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/' );
}
require_once ABSPATH . 'wp-settings.php';
PHP
wp core install --url="http://127.0.0.1:$HTTP_PORT" --title="Test Site" --admin_user=admin \
	--admin_password=admin-test-password --admin_email=admin@example.org --skip-email
# The installer guesses the address from WP-CLI's own location (it came out as /site-<v>); php -S serves the site at the root.
wp option update home "http://127.0.0.1:$HTTP_PORT"
wp option update siteurl "http://127.0.0.1:$HTTP_PORT"
wp plugin activate wp-edits-by-tuonetti
wp rewrite structure '/%postname%/'
wp post create --post_title='Hello test' --post_status=publish --post_content='Test content.'

cat > "$TMP/env.sh" <<SH
WPE_WP_VERSION="$version"
WPE_SITE_DIR="$site_dir"
WPE_TEST_PORT="$HTTP_PORT"
SH
cat > "$TMP/env.php" <<PHP
<?php
return array(
	'version'   => '$version',
	'tests_dir' => '$tests_dir/tests/phpunit',
	'site_dir'  => '$site_dir',
	'port'      => $HTTP_PORT,
	'wp_cli'    => '$TMP/wp-cli.phar',
	'debug_log' => '$TMP/site-debug.log',
);
PHP
echo "OK: WordPress $version ready for tests"
