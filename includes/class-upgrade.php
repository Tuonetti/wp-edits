<?php
/**
 * One-time data changes when the plugin is updated.
 *
 * @package WP_Edits_By_Tuonetti
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Runs each change once, after an update, on the first request.
 */
class WPE_Tuo_Upgrade {

	/** Option that remembers the last version whose changes have run. */
	const VERSION_OPTION = 'wpe_tuo_db_version';

	/** Notice shown once to administrators after the Coming Soon key changed. */
	const KEY_NOTICE_OPTION = 'wpe_tuo_notice_access_key_changed';

	/** Coming Soon access key that versions before 1.1.0 used by default. */
	const OLD_DEFAULT_ACCESS_KEY = 'tuonetti-dev';

	/**
	 * Run the changes that the stored version has not had yet.
	 */
	public static function maybe_upgrade() {
		$stored = (string) get_option( self::VERSION_OPTION, '0' );
		if ( version_compare( $stored, WPE_TUO_VERSION, '>=' ) ) {
			return;
		}

		if ( version_compare( $stored, '1.1.0', '<' ) ) {
			self::upgrade_to_1_1_0();
		}

		update_option( self::VERSION_OPTION, WPE_TUO_VERSION, true );
	}

	/**
	 * 1.1.0: updates come from a public repository, so no access token is
	 * kept; the Coming Soon key no longer has a shared default.
	 */
	private static function upgrade_to_1_1_0() {
		$opts = get_option( 'wpe_tuo_options', array() );
		if ( ! is_array( $opts ) ) {
			$opts = array();
		}

		// Remove the GitHub token that 1.0.14 kept in the settings, with the
		// rest of the plugin-level settings, which held nothing else.
		unset( $opts['plugin'] );

		// Replace an empty or shared default Coming Soon key with a random one.
		$key = isset( $opts['feature_settings']['coming_soon']['access_key'] )
			? (string) $opts['feature_settings']['coming_soon']['access_key']
			: '';
		$coming_soon_used = ! empty( $opts['features']['coming_soon'] ) || isset( $opts['feature_settings']['coming_soon'] );
		if ( $coming_soon_used && ( '' === trim( $key ) || self::OLD_DEFAULT_ACCESS_KEY === $key ) ) {
			$opts['feature_settings']['coming_soon']['access_key'] = self::new_access_key();
			if ( ! empty( $opts['features']['coming_soon'] ) ) {
				update_option( self::KEY_NOTICE_OPTION, 1, false );
			}
		}

		update_option( 'wpe_tuo_options', $opts );

		// Forget what the old update checker cached about the private repository.
		delete_option( 'external_updates-' . WPE_TUO_SLUG );
		delete_site_option( 'external_updates-' . WPE_TUO_SLUG );
	}

	/**
	 * A random Coming Soon access key.
	 *
	 * @return string
	 */
	public static function new_access_key() {
		return strtolower( wp_generate_password( 20, false, false ) );
	}
}
