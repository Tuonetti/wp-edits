<?php
/**
 * Branded login page: styles, logo link and the footer line.
 *
 * @package WP_Edits_By_Tuonetti
 */

use Tuonetti\WPEdits\Modules\LoginBranding\Login;

return static function ( array $settings ): void {
	unset( $settings );
	add_action( 'login_enqueue_scripts', array( Login::class, 'assets' ) );
	add_filter( 'login_headerurl', array( Login::class, 'logo_url' ), 20 );
	add_filter( 'login_headertext', array( Login::class, 'logo_text' ), 20 );
	add_action( 'login_footer', array( Login::class, 'footer' ) );
};
