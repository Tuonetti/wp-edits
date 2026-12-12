<?php
/**
 * Login protection.
 *
 * @package WP_Edits_By_Tuonetti
 */

use Tuonetti\WPEdits\Modules\LoginProtection\Limiter;
use Tuonetti\WPEdits\Modules\LoginProtection\Messages;
use Tuonetti\WPEdits\Modules\LoginProtection\Store;

return static function ( array $settings ): void {
	Limiter::setup( $settings );
	// After core's checks, so a lock wins over a right password.
	add_filter( 'authenticate', array( Limiter::class, 'authenticate' ), 99, 2 );
	add_action( 'wp_login_failed', array( Limiter::class, 'login_failed' ), 10, 2 );
	add_action( 'wp_login', array( Limiter::class, 'signed_in' ), 10, 2 );
	add_action( 'application_password_failed_authentication', array( Limiter::class, 'app_password_failed' ) );
	add_action( 'wp_authenticate_application_password_errors', array( Limiter::class, 'app_password_errors' ), 10, 2 );
	add_action( 'application_password_did_authenticate', array( Limiter::class, 'signed_in' ) );
	add_action( 'lostpassword_post', array( Messages::class, 'lost_password' ), 99, 2 );
	add_action( Store::PURGE_EVENT, array( Store::class, 'purge' ) );
	if ( is_admin() ) {
		// Puts the table and the purge back if something removed them.
		add_action( 'admin_init', array( Store::class, 'install' ) );
	}
};
