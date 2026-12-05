<?php
/**
 * Plugin Name:       WP-Edits by Tuonetti
 * Plugin URI:        https://github.com/Tuonetti/wp-edits
 * Description:       Modular site tweaks with per-feature toggles under Settings → WP-Edits by Tuonetti.
 * Version:           1.1.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Tuonetti
 * Author URI:        https://tuonetti.fi
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       wpe-tuo
 * Update URI:        https://github.com/Tuonetti/wp-edits
 *
 * @package WP_Edits_By_Tuonetti
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'WPE_TUO_VERSION', '1.1.0' );
define( 'WPE_TUO_FILE', __FILE__ );
define( 'WPE_TUO_DIR', plugin_dir_path( __FILE__ ) );
define( 'WPE_TUO_URL', plugin_dir_url( __FILE__ ) );
define( 'WPE_TUO_SLUG', 'wp-edits-by-tuonetti' );

/*
 * Where sites look for new versions: a metadata file attached to the latest
 * release of the public repository. Reading it needs no account or token.
 */
define( 'WPE_TUO_UPDATE_METADATA_URL', 'https://github.com/Tuonetti/wp-edits/releases/latest/download/wp-edits-by-tuonetti.json' );

// On a PHP older than 7.4 do nothing, rather than break the site.
if ( version_compare( PHP_VERSION, '7.4', '<' ) ) {
	add_action(
		'admin_notices',
		function () {
			if ( current_user_can( 'activate_plugins' ) ) {
				echo '<div class="notice notice-error"><p>' . esc_html__( 'WP-Edits by Tuonetti needs PHP 7.4 or newer and is not running.', 'wpe-tuo' ) . '</p></div>';
			}
		}
	);
	return;
}

if ( is_readable( WPE_TUO_DIR . 'vendor/autoload.php' ) ) {
	require_once WPE_TUO_DIR . 'vendor/autoload.php';
}

require_once WPE_TUO_DIR . 'includes/class-feature-registry.php';
require_once WPE_TUO_DIR . 'includes/class-upgrade.php';
require_once WPE_TUO_DIR . 'includes/updater.php';
require_once WPE_TUO_DIR . 'includes/admin/settings.php';

// One-time data changes after an update. Runs before the features load.
add_action( 'plugins_loaded', array( 'WPE_Tuo_Upgrade', 'maybe_upgrade' ), 1 );

add_action(
	'init',
	function () {
		load_plugin_textdomain( 'wpe-tuo', false, dirname( plugin_basename( WPE_TUO_FILE ) ) . '/languages' );
	},
	1
);

wpe_tuo_register_updater();

// Boot: load feature files, then run the enabled ones.
add_action(
	'plugins_loaded',
	function () {
		foreach ( glob( WPE_TUO_DIR . 'features/*.php' ) ?: array() as $feature_file ) {
			require_once $feature_file;
		}
		WPE_Tuo_Features::run_enabled_features();
	},
	5
);
