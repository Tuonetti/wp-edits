<?php
/**
 * Who may manage WP-Edits.
 *
 * @package WP_Edits_By_Tuonetti
 */

declare(strict_types=1);

namespace Tuonetti\WPEdits;

/**
 * Managing WP-Edits needs manage_options and, while Client mode is on, a place
 * on the Tuonetti allow-list. The allow-list never adds rights a user lacks.
 */
final class Access {

	/**
	 * Whether Client mode is ticked and not switched off with the kill switch.
	 */
	public static function client_mode_on(): bool {
		return Options::is_on( 'client_mode' ) && ! Options::killed( 'client_mode' );
	}

	/**
	 * User IDs on the Tuonetti allow-list. Anything that is not a positive ID is ignored.
	 *
	 * @return list<int>
	 */
	public static function allowlist(): array {
		$users = Options::stored( 'client_mode' )['users'] ?? array();
		if ( ! is_array( $users ) ) {
			return array();
		}
		$out = array();
		foreach ( $users as $user ) {
			if ( is_string( $user ) && 1 === preg_match( '/^[1-9][0-9]{0,18}$/', $user ) ) {
				$user = (int) $user;
			}
			if ( is_int( $user ) && $user > 0 && ! in_array( $user, $out, true ) ) {
				$out[] = $user;
			}
		}
		return $out;
	}

	/**
	 * @param int $user_id User ID.
	 */
	public static function is_allowlisted( int $user_id ): bool {
		return $user_id > 0 && in_array( $user_id, self::allowlist(), true );
	}

	/**
	 * Whether a user may see and change WP-Edits.
	 *
	 * @param int $user_id User ID; 0 means the current user.
	 */
	public static function can_manage( int $user_id = 0 ): bool {
		if ( 0 === $user_id ) {
			$user_id = get_current_user_id();
		}
		if ( $user_id < 1 || ! user_can( $user_id, 'manage_options' ) ) {
			return false;
		}
		return ! self::client_mode_on() || self::is_allowlisted( $user_id );
	}
}
