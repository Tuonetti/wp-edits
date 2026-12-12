<?php
/**
 * Public preview links.
 *
 * @package WP_Edits_By_Tuonetti
 */

use Tuonetti\WPEdits\Modules\PublicPreviews\Links;

return static function ( array $settings ): void {
	unset( $settings );
	add_action( 'parse_request', array( Links::class, 'parse_request' ) );
	add_action( 'transition_post_status', array( Links::class, 'ended' ), 10, 3 );
	add_action( 'wp_ajax_' . Links::AJAX, array( Links::class, 'handle_ajax' ) );
	if ( ! is_admin() ) {
		return;
	}
	add_action( 'add_meta_boxes', array( Links::class, 'add_box' ), 10, 2 );
	add_action( 'admin_enqueue_scripts', array( Links::class, 'assets' ) );
};
