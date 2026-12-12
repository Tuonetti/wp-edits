<?php
/**
 * Boot order.
 *
 * @package WP_Edits_By_Tuonetti
 */

declare(strict_types=1);

namespace Tuonetti\WPEdits;

/**
 * Wires the plugin into WordPress. Everything that is not needed on a normal
 * page view is loaded only where it is needed.
 */
final class Plugin {

	/**
	 * Called once from the main plugin file.
	 */
	public static function boot(): void {
		add_action( 'plugins_loaded', array( self::class, 'check_version' ), 1 );
		add_action( 'plugins_loaded', array( self::class, 'load_modules' ), 5 );
		add_action( 'init', array( self::class, 'load_textdomain' ), 1 );
		if ( is_admin() ) {
			Admin\Menu::register();
		}
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			Cli\Command::register();
		}
		// Update checks only where updates happen; a normal page view pays nothing.
		if ( is_admin() || wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			add_action( 'plugins_loaded', array( Updater::class, 'register' ), 6 );
		}
	}

	/**
	 * Run the one-time changes after an update, only when the stored version differs.
	 */
	public static function check_version(): void {
		if ( get_option( 'wpe_tuo_db_version' ) === WPE_TUO_VERSION ) {
			return;
		}
		if ( class_exists( Upgrade::class ) ) {
			Upgrade::maybe_upgrade();
		}
	}

	/**
	 * Boot the ticked modules.
	 */
	public static function load_modules(): void {
		$disable = defined( 'WPE_TUO_DISABLE_MODULES' ) ? (string) WPE_TUO_DISABLE_MODULES : '';
		( new Loader( Options::all(), (string) $GLOBALS['wp_version'], ModuleIndex::all(), $disable ) )->load();
	}

	/**
	 * Translations ship in the plugin's languages folder.
	 */
	public static function load_textdomain(): void {
		load_plugin_textdomain( 'wpe-tuo', false, dirname( plugin_basename( WPE_TUO_FILE ) ) . '/languages' );
	}
}
