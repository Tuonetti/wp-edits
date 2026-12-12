<?php
/**
 * Client mode: keeping the allow-list sound when settings are saved.
 *
 * @package WP_Edits_By_Tuonetti
 */

declare(strict_types=1);

namespace Tuonetti\WPEdits\Modules\ClientMode;

use Tuonetti\WPEdits\Access;
use Tuonetti\WPEdits\Options;

/**
 * The list is never empty while Client mode is on, and only listed users change it.
 */
final class Allowlist {

	/**
	 * @param array<string, mixed> $settings Settings to store.
	 * @param int                  $actor    User ID; 0 means WP-CLI.
	 * @param bool                 $on       Whether the module will be on.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function normalize( array $settings, int $actor = 0, bool $on = true ): array|\WP_Error {
		if ( $actor > 0 && Access::client_mode_on() && ! Access::is_allowlisted( $actor ) ) {
			return new \WP_Error( 'wpe_tuo_not_allowlisted', __( 'Only users on the Tuonetti allow-list can change Client mode.', 'wpe-tuo' ) );
		}
		$users = self::ids( $settings['users'] ?? array() );
		if ( $on && ! Options::is_on( 'client_mode' ) ) {
			if ( $actor > 0 ) {
				$users[] = $actor;
			}
			$mainwp = MainWp::connected_admin_id();
			if ( null !== $mainwp ) {
				$users[] = $mainwp;
			}
			$users = array_values( array_unique( $users ) );
			MainWp::remember();
		}
		if ( $on && array() === $users ) {
			return new \WP_Error( 'wpe_tuo_empty_allowlist', __( 'Client mode needs at least one user on the Tuonetti allow-list.', 'wpe-tuo' ) );
		}
		$settings['users'] = $users;
		return $settings;
	}

	/**
	 * Who is on the list, and MainWP's connected admin.
	 *
	 * @return list<string>
	 */
	public static function info(): array {
		$out   = array();
		$names = array();
		foreach ( Access::allowlist() as $id ) {
			$user = get_userdata( $id );
			if ( false !== $user ) {
				$names[] = $user->user_login;
			}
		}
		if ( array() !== $names ) {
			/* translators: %s: comma-separated user names. */
			$out[] = sprintf( __( 'On the allow-list: %s', 'wpe-tuo' ), implode( ', ', $names ) );
		}
		$mainwp = MainWp::connected_admin_id();
		if ( null !== $mainwp ) {
			$user = get_userdata( $mainwp );
			if ( false !== $user ) {
				/* translators: %s: user name. */
				$out[] = sprintf( __( 'MainWP is connected as %s.', 'wpe-tuo' ), $user->user_login );
			}
		}
		return $out;
	}

	/**
	 * Positive user IDs, each once.
	 *
	 * @param mixed $users Stored or submitted list.
	 * @return list<int>
	 */
	private static function ids( mixed $users ): array {
		$out = array();
		foreach ( (array) $users as $user ) {
			if ( is_string( $user ) && 1 === preg_match( '/^[1-9][0-9]{0,18}$/', $user ) ) {
				$user = (int) $user;
			}
			if ( is_int( $user ) && $user > 0 && ! in_array( $user, $out, true ) ) {
				$out[] = $user;
			}
		}
		return $out;
	}
}
