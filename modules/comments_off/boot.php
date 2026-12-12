<?php
/**
 * Comments off.
 *
 * @package WP_Edits_By_Tuonetti
 */

use Tuonetti\WPEdits\Modules\CommentsOff\Comments;

return static function ( array $settings ): void {
	unset( $settings );
	// Late, so a plugin that opens comments again does not win.
	add_filter( 'comments_open', '__return_false', 9999 );
	add_filter( 'pings_open', '__return_false', 9999 );
	add_filter( 'comments_array', '__return_empty_array', 9999 );
	add_filter( 'get_comments_number', '__return_zero', 9999 );
	add_action( 'pre_comment_on_post', array( Comments::class, 'refuse' ) );
	add_filter( 'render_block', array( Comments::class, 'render_block' ), 10, 2 );
	add_action( 'init', array( Comments::class, 'remove_support' ), 9999 );
	add_action( 'widgets_init', array( Comments::class, 'widgets' ), 99 );
	add_filter( 'rest_endpoints', array( Comments::class, 'rest_endpoints' ) );
	add_filter( 'feed_links_show_comments_feed', '__return_false' );
	add_action( 'template_redirect', array( Comments::class, 'template_redirect' ), 1 );
	add_action( 'wp_enqueue_scripts', array( Comments::class, 'dequeue' ), 100 );
	add_action( 'wp_footer', array( Comments::class, 'dequeue' ), 1 );
	add_action( 'admin_bar_menu', array( Comments::class, 'admin_bar' ), 999 );
	if ( is_admin() ) {
		add_action( 'admin_init', array( Comments::class, 'admin_redirect' ), 1 );
		add_action( 'admin_menu', array( Comments::class, 'menu' ), 999 );
		add_action( 'load-index.php', array( Comments::class, 'dashboard' ) );
	}
};
