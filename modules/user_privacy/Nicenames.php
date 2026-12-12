<?php
/**
 * Accounts whose public address name is their login name.
 *
 * @package WP_Edits_By_Tuonetti
 */

declare(strict_types=1);

namespace Tuonetti\WPEdits\Modules\UserPrivacy;

use Tuonetti\WPEdits\Access;
use Tuonetti\WPEdits\Admin\Page;

/**
 * WordPress makes the address name ("nicename", as in /author/<name>/)
 * from the login, so author links tell everyone half of what they need to
 * log in. The fix sets it from the display name, or to user-<ID>.
 */
final class Nicenames {

	/** admin-post action and nonce action prefix. */
	public const ACTION = 'wpe_tuo_fix_nicename';

	/**
	 * Accounts that can write posts and whose nicename comes from the login.
	 *
	 * @return list<\WP_User>
	 */
	public static function flagged(): array {
		$users = get_users(
			array(
				'capability' => 'edit_posts',
				'fields'     => 'all',
				'number'     => 200,
				'orderby'    => 'ID',
			)
		);
		return array_values(
			array_filter(
				$users,
				static fn( \WP_User $u ): bool => sanitize_title( $u->user_login ) === $u->user_nicename
			)
		);
	}

	/**
	 * Card lines: one per flagged account, with its fix link.
	 *
	 * @return list<string|array{text: string, url: string, link: string}>
	 */
	public static function info(): array {
		$flagged = self::flagged();
		if ( array() === $flagged ) {
			return array( __( 'No account uses its login name in its public address.', 'wpe-tuo' ) );
		}
		$lines = array();
		foreach ( $flagged as $user ) {
			$lines[] = array(
				/* translators: %s: login name. */
				'text' => sprintf( __( '%s: the public address shows the login name.', 'wpe-tuo' ), $user->user_login ),
				'url'  => wp_nonce_url(
					add_query_arg(
						array(
							'action' => self::ACTION,
							'user'   => $user->ID,
						),
						admin_url( 'admin-post.php' )
					),
					self::ACTION . '_' . $user->ID
				),
				'link' => __( 'Fix', 'wpe-tuo' ),
			);
		}
		return $lines;
	}

	/**
	 * admin-post handler: change one account's nicename.
	 */
	public static function fix(): void {
		$id = isset( $_GET['user'] ) ? absint( $_GET['user'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- checked next, the nonce names this user.
		check_admin_referer( self::ACTION . '_' . $id );
		if ( ! Access::can_manage() || ! current_user_can( 'edit_user', $id ) ) {
			wp_die( esc_html__( 'You are not allowed to change this account.', 'wpe-tuo' ), 403 );
		}
		$user = get_userdata( $id );
		if ( ! $user instanceof \WP_User ) {
			wp_die( esc_html__( 'No such account.', 'wpe-tuo' ), 404 );
		}
		$result = wp_update_user(
			array(
				'ID'            => $id,
				'user_nicename' => self::new_nicename( $user ),
			)
		);
		Page::finish(
			'security',
			array(
				is_wp_error( $result )
					? array(
						'type'    => 'error',
						'message' => $result->get_error_message(),
					)
					: array(
						'type'    => 'success',
						/* translators: %s: login name. */
						'message' => sprintf( __( 'The public address of %s no longer shows the login name.', 'wpe-tuo' ), $user->user_login ),
					),
			)
		);
	}

	/**
	 * From the display name, or user-<ID> when that is empty, the login again or taken.
	 *
	 * @param \WP_User $user Account.
	 */
	private static function new_nicename( \WP_User $user ): string {
		$name  = sanitize_title( $user->display_name );
		$owner = '' === $name ? false : get_user_by( 'slug', $name );
		if ( '' === $name || sanitize_title( $user->user_login ) === $name || ( $owner instanceof \WP_User && $owner->ID !== $user->ID ) || mb_strlen( $name ) > 50 ) {
			return 'user-' . $user->ID;
		}
		return $name;
	}
}
