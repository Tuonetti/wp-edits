<?php
/**
 * Callbacks for the Hardening module.
 *
 * @package WP_Edits_By_Tuonetti
 */

declare(strict_types=1);

namespace Tuonetti\WPEdits\Modules\Hardening;

/**
 * Small callbacks; boot.php decides which are hooked.
 */
final class Hardening {

	/** XML-RPC methods that send or list pingbacks. */
	private const PINGBACK_METHODS = array( 'pingback.ping', 'pingback.extensions.getPingbacks' );

	/**
	 * The same as DISALLOW_FILE_EDIT: nobody may edit code from wp-admin.
	 *
	 * @param mixed  $caps Primitive caps.
	 * @param string $cap  Capability checked.
	 * @return mixed
	 */
	public static function no_file_editor( mixed $caps, string $cap ): mixed {
		return in_array( $cap, array( 'edit_files', 'edit_plugins', 'edit_themes' ), true ) ? array( 'do_not_allow' ) : $caps;
	}

	/**
	 * Answer XML-RPC requests with 403 before any method or the RSD document runs.
	 */
	public static function refuse_xmlrpc(): void {
		if ( ! defined( 'XMLRPC_REQUEST' ) || ! XMLRPC_REQUEST ) {
			return;
		}
		status_header( 403 );
		nocache_headers();
		header( 'Content-Type: text/plain; charset=UTF-8' );
		// Plain text for machines, sent before init: translating here would load the text domain too early.
		echo 'XML-RPC is turned off on this site.';
		exit;
	}

	/**
	 * @param mixed $methods XML-RPC methods.
	 * @return mixed
	 */
	public static function no_pingback_methods( mixed $methods ): mixed {
		if ( ! is_array( $methods ) ) {
			return $methods;
		}
		return array_diff_key( $methods, array_flip( self::PINGBACK_METHODS ) );
	}

	/**
	 * @param mixed $headers Response headers.
	 * @return mixed
	 */
	public static function no_pingback_header( mixed $headers ): mixed {
		if ( is_array( $headers ) ) {
			unset( $headers['X-Pingback'] );
		}
		return $headers;
	}

	/**
	 * Application passwords only for administrators.
	 *
	 * @param mixed $available Whether available.
	 * @param mixed $user      The user.
	 */
	public static function app_passwords_for( mixed $available, mixed $user ): bool {
		return (bool) $available && $user instanceof \WP_User && user_can( $user, 'manage_options' );
	}

	/**
	 * "Remember me" lasts the chosen days; a login without it never lasts longer.
	 *
	 * @param int  $length   Seconds WordPress would use.
	 * @param bool $remember Whether "Remember me" was ticked.
	 * @param int  $days     Chosen days, 1 to 14.
	 */
	public static function cookie_length( int $length, bool $remember, int $days ): int {
		$chosen = $days * DAY_IN_SECONDS;
		return $remember ? $chosen : min( $length, $chosen );
	}
}
