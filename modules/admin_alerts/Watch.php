<?php
/**
 * Admin alerts: the WordPress events that raise an alert.
 *
 * @package WP_Edits_By_Tuonetti
 */

declare(strict_types=1);

namespace Tuonetti\WPEdits\Modules\AdminAlerts;

use Tuonetti\WPEdits\Alerts;

/**
 * Turns WordPress actions into alerts. Each handler only queues; nothing is sent here.
 */
final class Watch {

	/** Login of the account wp_insert_user() is creating, so its first role is not also a promotion. */
	private static string $creating = '';

	/**
	 * Note the login of an account about to be created (wp_pre_insert_user_data).
	 *
	 * @param mixed $data   User row.
	 * @param mixed $update Whether an existing user is updated.
	 * @return mixed
	 */
	public static function before_insert( $data, $update ) {
		if ( ! $update && is_array( $data ) ) {
			self::$creating = (string) ( $data['user_login'] ?? '' );
		}
		return $data;
	}

	/**
	 * A new account that is an administrator (user_register).
	 *
	 * @param int $user_id User ID.
	 */
	public static function registered( $user_id ): void {
		self::$creating = '';
		$user           = get_userdata( (int) $user_id );
		if ( $user instanceof \WP_User && in_array( 'administrator', (array) $user->roles, true ) ) {
			Alerts::notify(
				'admin_created',
				array(
					'target'    => (string) $user->user_login,
					'target_id' => (int) $user->ID,
				)
			);
		}
	}

	/**
	 * An existing user gets the administrator role (add_user_role, which set_role() fires too,
	 * and only when the user did not have the role).
	 *
	 * @param int    $user_id User ID.
	 * @param string $role    Role added.
	 */
	public static function role_added( $user_id, $role ): void {
		if ( 'administrator' !== $role ) {
			return;
		}
		$user = get_userdata( (int) $user_id );
		if ( ! $user instanceof \WP_User || ( '' !== self::$creating && self::$creating === $user->user_login ) ) {
			return;
		}
		self::promoted( $user, 'administrator' );
	}

	/**
	 * A user becomes a network super admin (granted_super_admin).
	 *
	 * @param int $user_id User ID.
	 */
	public static function super_admin( $user_id ): void {
		$user = get_userdata( (int) $user_id );
		if ( $user instanceof \WP_User ) {
			self::promoted( $user, 'super_admin' );
		}
	}

	/**
	 * A plugin was installed, from the directory or an uploaded zip (upgrader_process_complete).
	 *
	 * @param mixed $upgrader   The upgrader.
	 * @param mixed $hook_extra Type and action.
	 */
	public static function upgraded( $upgrader, $hook_extra ): void {
		if ( ! is_array( $hook_extra ) || 'plugin' !== ( $hook_extra['type'] ?? '' ) || 'install' !== ( $hook_extra['action'] ?? '' ) ) {
			return;
		}
		$data = $upgrader instanceof \Plugin_Upgrader ? $upgrader->new_plugin_data : array();
		$name = is_string( $data['Name'] ?? null ) && '' !== $data['Name'] ? $data['Name'] : '';
		if ( '' === $name && is_object( $upgrader ) && isset( $upgrader->result ) && is_array( $upgrader->result ) ) {
			$name = (string) ( $upgrader->result['destination_name'] ?? '' );
		}
		Alerts::notify(
			'plugin_installed',
			array(
				'plugin'  => '' === $name ? __( 'unknown plugin', 'wpe-tuo' ) : $name,
				'version' => is_string( $data['Version'] ?? null ) ? $data['Version'] : '',
			)
		);
	}

	/**
	 * A plugin was activated (activated_plugin).
	 *
	 * @param string $plugin       Plugin file, relative to the plugins folder.
	 * @param bool   $network_wide Whether network wide.
	 */
	public static function activated( $plugin, $network_wide ): void {
		$plugin = (string) $plugin;
		$name   = $plugin;
		$file   = WP_PLUGIN_DIR . '/' . $plugin;
		if ( 0 === validate_file( $plugin ) && is_file( $file ) ) {
			if ( ! function_exists( 'get_plugin_data' ) ) {
				require_once ABSPATH . 'wp-admin/includes/plugin.php'; // @phpstan-ignore requireOnce.fileNotFound (WordPress's own file, absent from the analysis stubs.)
			}
			$data = get_plugin_data( $file, false, false );
			$name = '' !== $data['Name'] ? $data['Name'] : $plugin;
		}
		Alerts::notify(
			'plugin_activated',
			array(
				'plugin'  => $name,
				'network' => (bool) $network_wide,
			)
		);
	}

	/**
	 * The theme was switched (switch_theme).
	 *
	 * @param string $new_name  New theme name.
	 * @param mixed  $new_theme New theme.
	 * @param mixed  $old_theme Old theme.
	 */
	public static function theme( $new_name, $new_theme, $old_theme ): void {
		Alerts::notify(
			'theme_switched',
			array(
				'theme' => (string) $new_name,
				'old'   => $old_theme instanceof \WP_Theme ? (string) $old_theme->get( 'Name' ) : '',
			)
		);
	}

	/**
	 * What changed in a WP-Edits settings save, without values (wpe_tuo_settings_changed gives no secrets).
	 *
	 * @param string               $id    Module id.
	 * @param array<string, mixed> $was   {on, settings} before.
	 * @param array<string, mixed> $now   The same after.
	 * @param int                  $actor User ID, 0 for WP-CLI.
	 * @return array<string, mixed>
	 */
	public static function settings_context( string $id, array $was, array $now, int $actor ): array {
		$was_on = ! empty( $was['on'] );
		$is_on  = ! empty( $now['on'] );
		$before = is_array( $was['settings'] ?? null ) ? $was['settings'] : array();
		$after  = is_array( $now['settings'] ?? null ) ? $now['settings'] : array();
		$keys   = array();
		foreach ( array_keys( $before + $after ) as $key ) {
			if ( ( $before[ $key ] ?? null ) !== ( $after[ $key ] ?? null ) ) {
				$keys[] = (string) $key;
			}
		}
		return array(
			'module' => $id,
			'change' => $was_on === $is_on ? 'settings' : ( $is_on ? 'on' : 'off' ),
			'keys'   => $keys,
			'by'     => 0 === $actor ? 'WP-CLI' : Queue::who( $actor ),
		);
	}

	/**
	 * Queue an "is now administrator" alert.
	 *
	 * @param \WP_User $user User.
	 * @param string   $role "administrator" or "super_admin".
	 */
	private static function promoted( \WP_User $user, string $role ): void {
		Alerts::notify(
			'admin_promoted',
			array(
				'target'    => (string) $user->user_login,
				'target_id' => (int) $user->ID,
				'role'      => $role,
			)
		);
	}
}
