<?php
/**
 * Plugin Name:       WP-Edits by Tuonetti
 * Plugin URI:        https://github.com/Tuonetti/wp-edits
 * Description:       Tuonetti's site toolkit: speed, cleanup, security and agency modules that load nothing until switched on. Settings are under the Tuonetti menu.
 * Version:           2.0.0
 * Requires at least: 6.6
 * Requires PHP:      8.2
 * Author:            Tuonetti
 * Author URI:        https://tuonetti.fi
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       wpe-tuo
 * Domain Path:       /languages
 * Update URI:        https://github.com/Tuonetti/wp-edits
 *
 * @package WP_Edits_By_Tuonetti
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'WPE_TUO_VERSION', '2.0.0' );
define( 'WPE_TUO_FILE', __FILE__ );
define( 'WPE_TUO_DIR', plugin_dir_path( __FILE__ ) );
define( 'WPE_TUO_URL', plugin_dir_url( __FILE__ ) );
define( 'WPE_TUO_SLUG', 'wp-edits-by-tuonetti' );

/*
 * Where sites look for new versions: a metadata file attached to the latest
 * release of the public repository. Reading it needs no account or token.
 */
define( 'WPE_TUO_UPDATE_METADATA_URL', 'https://github.com/Tuonetti/wp-edits/releases/latest/download/wp-edits-by-tuonetti.json' );

// On an older PHP or WordPress, do nothing but say so, rather than break the site.
if ( version_compare( PHP_VERSION, '8.2', '<' ) || version_compare( (string) ( $GLOBALS['wp_version'] ?? '0' ), '6.6', '<' ) ) {
	add_action(
		'admin_notices',
		static function () {
			if ( current_user_can( 'activate_plugins' ) ) {
				echo '<div class="notice notice-error"><p>' . esc_html__( 'WP-Edits by Tuonetti needs PHP 8.2 and WordPress 6.6 or newer, and is not running.', 'wpe-tuo' ) . '</p></div>';
			}
		}
	);
	return;
}

require_once WPE_TUO_DIR . 'src/Autoloader.php';
\Tuonetti\WPEdits\Autoloader::register( WPE_TUO_DIR );
\Tuonetti\WPEdits\Plugin::boot();
