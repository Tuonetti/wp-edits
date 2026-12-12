<?php
/**
 * Client mode: the permission checks.
 *
 * @package WP_Edits_By_Tuonetti
 */

declare(strict_types=1);

namespace Tuonetti\WPEdits\Modules\ClientMode;

use Tuonetti\WPEdits\Access;
use Tuonetti\WPEdits\Options;

/**
 * Done in WordPress's own permission checks, so every screen, REST route and
 * AJAX action that asks for these rights is covered, not only the menus.
 */
final class Caps {

	/** Rights that users outside the allow-list lose. unfiltered_html is left alone on purpose. */
	public const LOST = array( 'install_plugins', 'activate_plugins', 'update_plugins', 'delete_plugins', 'edit_plugins', 'install_themes', 'switch_themes', 'update_themes', 'delete_themes', 'edit_themes', 'update_core' );

	/** Meta capabilities on another user that a listed user is protected from. */
	public const PROTECTED_USER_CAPS = array( 'edit_user', 'delete_user', 'promote_user', 'remove_user' );

	/**
	 * Take the plugin, theme and core rights from users outside the list.
	 *
	 * @param mixed $allcaps The user's capabilities.
	 * @param mixed $caps    Required primitive capabilities.
	 * @param mixed $args    Capability check arguments.
	 * @param mixed $user    The user.
	 * @return mixed
	 */
	public static function user_has_cap( $allcaps, $caps, $args, $user ) {
		unset( $caps, $args );
		if ( ! is_array( $allcaps ) || ! $user instanceof \WP_User || ! self::restricted( $user->ID ) ) {
			return $allcaps;
		}
		foreach ( self::LOST as $cap ) {
			if ( isset( $allcaps[ $cap ] ) ) {
				$allcaps[ $cap ] = false;
			}
		}
		return $allcaps;
	}

	/**
	 * Nobody outside the list can edit, delete, demote or remove a listed user. Editing covers
	 * the email, the password, a reset link and application passwords, which core maps to edit_user.
	 *
	 * @param mixed $caps    Primitive capabilities core requires.
	 * @param mixed $cap     The meta capability.
	 * @param mixed $user_id Who is asking.
	 * @param mixed $args    Arguments; the first is the target user.
	 * @return mixed
	 */
	public static function map_meta_cap( $caps, $cap, $user_id, $args ) {
		if ( ! in_array( $cap, self::PROTECTED_USER_CAPS, true ) || ! is_array( $args ) || ! isset( $args[0] ) ) {
			return $caps;
		}
		$target = (int) $args[0];
		$actor  = (int) $user_id;
		if ( $target === $actor || ! Access::is_allowlisted( $target ) || ! self::restricted( $actor ) ) {
			return $caps;
		}
		return array( 'do_not_allow' );
	}

	/**
	 * Remove the chosen menus for users outside the list.
	 */
	public static function hide_menus(): void {
		if ( ! self::restricted( get_current_user_id() ) ) {
			return;
		}
		$menus = Options::settings( 'client_mode' )['hide_menus'] ?? array();
		foreach ( (array) $menus as $slug ) {
			if ( is_string( $slug ) ) {
				remove_menu_page( $slug );
			}
		}
	}

	/**
	 * Whether a user is held back: Client mode is on, the user is not on the list, and this is
	 * neither WP-CLI nor a scheduled task.
	 *
	 * @param int $user_id User ID.
	 */
	private static function restricted( int $user_id ): bool {
		if ( ( defined( 'WP_CLI' ) && WP_CLI ) || wp_doing_cron() ) {
			return false;
		}
		return Access::client_mode_on() && ! Access::is_allowlisted( $user_id );
	}
}
