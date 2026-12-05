<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Completely disable comments and trackbacks across the site.
 */
wpe_register_feature([
	'id'          => 'remove_comments',
	'title'       => 'Disable Comments',
	'description' => 'Completely disables all comment and trackback functionality across WordPress.',
	'default'     => false,
	'callback'    => function( $settings ) {

		// Disable support for comments and trackbacks in all post types
		add_action( 'admin_init', function () {
			// Redirect any user trying to access comments page
			global $pagenow;
			if ( $pagenow === 'edit-comments.php' ) {
				wp_safe_redirect( admin_url() );
				exit;
			}

			// Remove dashboard "Recent Comments" widget
			remove_meta_box( 'dashboard_recent_comments', 'dashboard', 'normal' );

			// Disable support in all post types
			foreach ( get_post_types() as $post_type ) {
				if ( post_type_supports( $post_type, 'comments' ) ) {
					remove_post_type_support( $post_type, 'comments' );
					remove_post_type_support( $post_type, 'trackbacks' );
				}
			}
		}, 20 );

		// Close comments and pings on the frontend
		add_filter( 'comments_open', '__return_false', 20, 2 );
		add_filter( 'pings_open', '__return_false', 20, 2 );

		// Hide existing comments
		add_filter( 'comments_array', '__return_empty_array', 10, 2 );

		// Remove comments page from admin menu
		add_action( 'admin_menu', function () {
			remove_menu_page( 'edit-comments.php' );
		}, 999 );

		// Remove comments links from admin bar
		add_action( 'init', function () {
			if ( is_admin_bar_showing() ) {
				remove_action( 'admin_bar_menu', 'wp_admin_bar_comments_menu', 60 );
			}
		} );

		// Remove comment-related REST API endpoints
		add_filter( 'rest_endpoints', function( $endpoints ) {
			foreach ( array_keys( $endpoints ) as $route ) {
				if ( strpos( $route, '/comments' ) !== false ) {
					unset( $endpoints[ $route ] );
				}
			}
			return $endpoints;
		});

		// Remove comment feed links
		add_action( 'template_redirect', function() {
			if ( is_comment_feed() ) {
				wp_die( esc_html__( 'Comments are disabled.', 'wpe-tuo' ), '', [ 'response' => 404 ] );
			}
		});

	},
]);
