<?php
/**
 * Constants that WordPress defines at run time, for static analysis only.
 */

define( 'ABSPATH', '/tmp/wordpress/' );
define( 'WPINC', 'wp-includes' );
define( 'ARRAY_A', 'ARRAY_A' );
define( 'WP_CONTENT_DIR', ABSPATH . 'wp-content' );
define( 'WP_PLUGIN_DIR', WP_CONTENT_DIR . '/plugins' );
define( 'WPMU_PLUGIN_DIR', WP_CONTENT_DIR . '/mu-plugins' );
define( 'WP_UNINSTALL_PLUGIN', 'wp-edits-by-tuonetti/wp-edits-by-tuonetti.php' );
define( 'COOKIEPATH', '/' );
define( 'COOKIE_DOMAIN', '' );
define( 'WP_CLI', false );
define( 'WPE_TUO_VERSION', '2.0.0' );
define( 'WPE_TUO_FILE', WP_PLUGIN_DIR . '/wp-edits-by-tuonetti/wp-edits-by-tuonetti.php' );
// The repository itself, so files that require_once resolves (lib/ is built by scripts/phpstan.sh).
define( 'WPE_TUO_DIR', dirname( __DIR__ ) . '/' );
define( 'WPE_TUO_URL', 'https://example.org/wp-content/plugins/wp-edits-by-tuonetti/' );
define( 'WPE_TUO_SLUG', 'wp-edits-by-tuonetti' );
define( 'WPE_TUO_UPDATE_METADATA_URL', 'https://github.com/Tuonetti/wp-edits/releases/latest/download/wp-edits-by-tuonetti.json' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );
define( 'WEEK_IN_SECONDS', 604800 );
define( 'KB_IN_BYTES', 1024 );
define( 'MB_IN_BYTES', 1048576 );
define( 'DB_NAME', 'wordpress' );
