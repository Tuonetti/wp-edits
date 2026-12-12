<?php
/**
 * Login messages that do not tell which accounts exist.
 *
 * @package WP_Edits_By_Tuonetti
 */

declare(strict_types=1);

namespace Tuonetti\WPEdits\Modules\LoginProtection;

/**
 * A wrong user name and a wrong password get the same text, and the lost
 * password form always shows "check your email".
 */
final class Messages {

	/** Core error codes that would say whether the account exists. */
	private const CODES = array( 'invalid_username', 'invalid_email', 'incorrect_password' );

	/**
	 * The same error for a wrong user name, email or password. The error
	 * code stays, for plugins that look at it.
	 *
	 * @param mixed $user Result of authentication so far.
	 * @return mixed
	 */
	public static function generic( mixed $user ): mixed {
		if ( ! is_wp_error( $user ) ) {
			return $user;
		}
		$code = (string) $user->get_error_code();
		if ( ! in_array( $code, self::CODES, true ) ) {
			return $user;
		}
		return new \WP_Error(
			$code,
			sprintf(
				'<strong>%1$s</strong> %2$s <a href="%3$s">%4$s</a>',
				esc_html__( 'Error:', 'wpe-tuo' ),
				esc_html__( 'The username, email address or password is incorrect.', 'wpe-tuo' ),
				esc_url( wp_lostpassword_url() ),
				esc_html__( 'Lost your password?', 'wpe-tuo' )
			)
		);
	}

	/**
	 * lostpassword_post on wp-login.php: when no account matches, go to the
	 * same "check your email" page a real account gets.
	 *
	 * @param mixed $errors    Errors so far.
	 * @param mixed $user_data The account found, or false.
	 */
	public static function lost_password( mixed $errors, mixed $user_data = false ): void {
		if ( $user_data instanceof \WP_User || ! $errors instanceof \WP_Error || 'wp-login.php' !== ( $GLOBALS['pagenow'] ?? '' ) ) {
			return;
		}
		$codes = $errors->get_error_codes();
		if ( array() !== array_diff( $codes, array( 'invalid_email' ) ) ) {
			return; // An empty form or another plugin's error is shown as it is.
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- wp-login.php's own form, which has no nonce; wp_safe_redirect() keeps it on this site.
		$to = isset( $_REQUEST['redirect_to'] ) && is_string( $_REQUEST['redirect_to'] ) ? sanitize_url( wp_unslash( $_REQUEST['redirect_to'] ) ) : '';
		$to = '' !== $to ? $to : 'wp-login.php?checkemail=confirm';
		wp_safe_redirect( $to );
		exit;
	}
}
