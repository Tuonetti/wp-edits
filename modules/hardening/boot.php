<?php
/**
 * Hardening.
 *
 * @package WP_Edits_By_Tuonetti
 */

use Tuonetti\WPEdits\Modules\Hardening\Hardening;

return static function ( array $settings ): void {
	if ( ! empty( $settings['no_file_editor'] ) ) {
		add_filter( 'map_meta_cap', array( Hardening::class, 'no_file_editor' ), 10, 2 );
	}

	$xmlrpc = (string) ( $settings['xmlrpc'] ?? 'off' );
	if ( 'off' === $xmlrpc ) {
		// Before init: a refused request costs as little as possible.
		add_action( 'plugins_loaded', array( Hardening::class, 'refuse_xmlrpc' ), 99 );
		add_filter( 'xmlrpc_enabled', '__return_false' );
		add_filter( 'xmlrpc_methods', '__return_empty_array', 9999 );
		remove_action( 'wp_head', 'rsd_link' );
	} elseif ( 'no_pingbacks' === $xmlrpc ) {
		add_filter( 'xmlrpc_methods', array( Hardening::class, 'no_pingback_methods' ), 9999 );
	}
	if ( 'on' !== $xmlrpc ) {
		add_filter( 'wp_headers', array( Hardening::class, 'no_pingback_header' ) );
		remove_action( 'wp_head', 'pingback_header' );
	}

	$app_passwords = (string) ( $settings['app_passwords'] ?? 'on' );
	if ( 'off' === $app_passwords ) {
		add_filter( 'wp_is_application_passwords_available', '__return_false', 9999 );
	} elseif ( 'admins' === $app_passwords ) {
		add_filter( 'wp_is_application_passwords_available_for_user', array( Hardening::class, 'app_passwords_for' ), 9999, 2 );
	}

	if ( ! empty( $settings['hide_version'] ) ) {
		add_filter( 'the_generator', '__return_empty_string', 9999 );
		remove_action( 'wp_head', 'wp_generator' );
	}

	$days = (int) ( $settings['remember_days'] ?? 0 );
	if ( $days > 0 ) {
		add_filter(
			'auth_cookie_expiration',
			static function ( $length, $user_id = 0, $remember = false ) use ( $days ) {
				unset( $user_id );
				return Hardening::cookie_length( (int) $length, (bool) $remember, $days );
			},
			9999,
			3
		);
	}
};
