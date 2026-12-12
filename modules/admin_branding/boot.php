<?php
/**
 * Admin branding: admin bar menu, footer line, dashboard box and their styles.
 *
 * @package WP_Edits_By_Tuonetti
 */

use Tuonetti\WPEdits\Modules\AdminBranding\Branding;
use Tuonetti\WPEdits\Modules\AdminBranding\Dashboard;

return static function ( array $settings ): void {
	unset( $settings );
	// Core adds its logo at priority 10; replace it right after.
	add_action( 'admin_bar_menu', array( Branding::class, 'admin_bar' ), 11 );
	add_filter( 'admin_footer_text', array( Branding::class, 'footer' ), 20 );
	add_action( 'admin_enqueue_scripts', array( Branding::class, 'assets' ) );
	add_action( 'wp_enqueue_scripts', array( Branding::class, 'assets' ) );
	add_action( 'wp_dashboard_setup', array( Dashboard::class, 'add' ), 1 );
};
