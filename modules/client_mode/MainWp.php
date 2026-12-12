<?php
/**
 * Client mode: MainWP's connected admin joins the allow-list.
 *
 * @package WP_Edits_By_Tuonetti
 */

declare(strict_types=1);

namespace Tuonetti\WPEdits\Modules\ClientMode;

use Tuonetti\WPEdits\Options;

/**
 * MainWP Child stores the login of the admin it connected as in the option
 * `mainwp_child_connected_admin`, and the Dashboard's public key in `mainwp_child_pubkey`
 * (base64); both are written together when the Dashboard connects (mainwp-child 6.5.1,
 * class-mainwp-connect.php, commit 83c9b3b).
 */
final class MainWp {

	public const ADMIN_OPTION = 'mainwp_child_connected_admin';

	public const KEY_OPTION = 'mainwp_child_pubkey';

	/** The connection last seen: array{login: string, key: string (hash)}. Not autoloaded. */
	public const STATE = 'wpe_tuo_client_mode_mainwp';

	public const EVENT = 'wpe_tuo_client_mode_check';

	/**
	 * The connected admin's user ID, when that user exists and is an administrator.
	 */
	public static function connected_admin_id(): ?int {
		$login = get_option( self::ADMIN_OPTION, '' );
		if ( ! is_string( $login ) || '' === $login ) {
			return null;
		}
		$user = get_user_by( 'login', $login );
		if ( ! $user instanceof \WP_User || ! user_can( $user, 'manage_options' ) ) {
			return null;
		}
		return $user->ID;
	}

	/**
	 * Note the current connection, so the daily check can tell a real reconnect from an edited option.
	 */
	public static function remember(): void {
		update_option( self::STATE, self::current(), false );
	}

	/**
	 * Daily: add the connected admin after MainWP reconnected as someone new. A changed login
	 * alone is ignored, because any administrator can edit options on wp-admin/options.php;
	 * a real reconnect also brings a new Dashboard key.
	 */
	public static function sync(): void {
		$all = Options::all();
		if ( ! isset( $all['modules']['client_mode'] ) ) {
			return;
		}
		$now  = self::current();
		$seen = get_option( self::STATE, array() );
		$seen = is_array( $seen ) ? $seen : array();
		if ( $now === $seen ) {
			return;
		}
		$reconnected = ( $seen['key'] ?? '' ) !== $now['key'] && '' !== $now['key'];
		$id          = self::connected_admin_id();
		if ( $reconnected && null !== $id ) {
			$users = (array) ( $all['settings']['client_mode']['users'] ?? array() );
			if ( ! in_array( $id, array_map( 'intval', $users ), true ) ) {
				$users[]                                 = $id;
				$all['settings']['client_mode']['users'] = array_values( $users );
				Options::write( $all );
			}
		}
		if ( $reconnected ) {
			update_option( self::STATE, $now, false );
		}
	}

	/**
	 * Schedule the daily check.
	 *
	 * @param mixed $settings Module settings (unused).
	 */
	public static function install( mixed $settings = null ): void {
		unset( $settings );
		if ( false === wp_next_scheduled( self::EVENT ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::EVENT );
		}
	}

	/**
	 * Remove the check and what it stored.
	 *
	 * @param mixed $settings Module settings (unused).
	 */
	public static function uninstall( mixed $settings = null ): void {
		unset( $settings );
		wp_clear_scheduled_hook( self::EVENT );
		delete_option( self::STATE );
	}

	/**
	 * @return array{login: string, key: string}
	 */
	private static function current(): array {
		$login = get_option( self::ADMIN_OPTION, '' );
		$key   = get_option( self::KEY_OPTION, '' );
		return array(
			'login' => is_string( $login ) ? $login : '',
			'key'   => is_string( $key ) && '' !== $key ? hash( 'sha256', $key ) : '',
		);
	}
}
