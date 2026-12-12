<?php
/**
 * Lasting admin notices that each user can dismiss.
 *
 * @package WP_Edits_By_Tuonetti
 */

declare(strict_types=1);

namespace Tuonetti\WPEdits\Admin;

use Tuonetti\WPEdits\Access;

/**
 * Notices live in one option that is not autoloaded; dismissals are kept per user.
 */
final class Notices {

	public const OPTION = 'wpe_tuo_notices';
	public const META   = 'wpe_tuo_dismissed_notices';

	/** Pass as $cap to show a notice only to users who may manage WP-Edits. */
	public const MANAGERS = 'wpe_tuo_manage';

	private const TYPES = array( 'info', 'success', 'warning', 'error' );

	/**
	 * Add or replace a notice.
	 *
	 * @param string $id      Notice id.
	 * @param string $message Plain text.
	 * @param string $type    info, success, warning or error.
	 * @param string $cap     Capability needed to see it, or MANAGERS.
	 */
	public static function add( string $id, string $message, string $type, string $cap = 'manage_options' ): void {
		$all                        = self::all();
		$all[ sanitize_key( $id ) ] = array(
			'message' => $message,
			'type'    => in_array( $type, self::TYPES, true ) ? $type : 'info',
			'cap'     => $cap,
		);
		update_option( self::OPTION, $all, false );
	}

	/**
	 * Remove a notice for everyone.
	 *
	 * @param string $id Notice id.
	 */
	public static function remove( string $id ): void {
		$all = self::all();
		unset( $all[ sanitize_key( $id ) ] );
		update_option( self::OPTION, $all, false );
	}

	/**
	 * Hide a notice from one user.
	 *
	 * @param string $id      Notice id.
	 * @param int    $user_id User ID.
	 */
	public static function dismiss( string $id, int $user_id ): void {
		$dismissed = self::dismissed( $user_id );
		if ( ! in_array( sanitize_key( $id ), $dismissed, true ) ) {
			$dismissed[] = sanitize_key( $id );
			update_user_meta( $user_id, self::META, array_slice( $dismissed, -200 ) );
		}
	}

	/**
	 * Print the notices the current user may see (admin_notices).
	 */
	public static function render(): void {
		$user = get_current_user_id();
		if ( $user < 1 ) {
			return;
		}
		$dismissed = self::dismissed( $user );
		foreach ( self::all() as $id => $notice ) {
			$allowed = self::MANAGERS === $notice['cap'] ? Access::can_manage() : current_user_can( $notice['cap'] );
			if ( ! $allowed || in_array( $id, $dismissed, true ) ) {
				continue;
			}
			$url = wp_nonce_url( admin_url( 'admin-post.php?action=wpe_tuo_dismiss&id=' . rawurlencode( $id ) ), 'wpe_tuo_dismiss_' . $id );
			printf(
				'<div class="notice notice-%1$s"><p>%2$s <a href="%3$s">%4$s</a></p></div>',
				esc_attr( $notice['type'] ),
				esc_html( $notice['message'] ),
				esc_url( $url ),
				esc_html__( 'Dismiss', 'wpe-tuo' )
			);
		}
	}

	/**
	 * Dismiss link target (admin-post wpe_tuo_dismiss).
	 */
	public static function handle_dismiss(): void {
		$id = isset( $_GET['id'] ) ? sanitize_key( wp_unslash( $_GET['id'] ) ) : '';
		check_admin_referer( 'wpe_tuo_dismiss_' . $id );
		self::dismiss( $id, get_current_user_id() );
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url() );
		exit;
	}

	/**
	 * @return array<string, array{message: string, type: string, cap: string}>
	 */
	private static function all(): array {
		$all = get_option( self::OPTION, array() );
		$out = array();
		foreach ( is_array( $all ) ? $all : array() as $id => $notice ) {
			if ( is_string( $id ) && is_array( $notice ) && is_string( $notice['message'] ?? null ) && is_string( $notice['type'] ?? null ) && is_string( $notice['cap'] ?? null ) ) {
				$out[ $id ] = array(
					'message' => $notice['message'],
					'type'    => $notice['type'],
					'cap'     => $notice['cap'],
				);
			}
		}
		return $out;
	}

	/**
	 * @param int $user_id User ID.
	 * @return list<string>
	 */
	private static function dismissed( int $user_id ): array {
		$list = get_user_meta( $user_id, self::META, true );
		return is_array( $list ) ? array_values( array_filter( $list, 'is_string' ) ) : array();
	}
}
