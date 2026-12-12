<?php
/**
 * Duplicate posts.
 *
 * @package WP_Edits_By_Tuonetti
 */

use Tuonetti\WPEdits\Modules\DuplicatePosts\Duplicator;

return static function ( array $settings ): void {
	unset( $settings );
	add_action( 'admin_post_' . Duplicator::ACTION, array( Duplicator::class, 'handle' ) );
	if ( ! is_admin() ) {
		return;
	}
	add_filter( 'post_row_actions', array( Duplicator::class, 'row_action' ), 10, 2 );
	add_filter( 'page_row_actions', array( Duplicator::class, 'row_action' ), 10, 2 );
	add_action( 'admin_bar_menu', array( Duplicator::class, 'admin_bar' ), 80 );
	add_action( 'admin_init', array( Duplicator::class, 'register_bulk' ) );
	add_action( 'admin_notices', array( Duplicator::class, 'notice' ) );
};
