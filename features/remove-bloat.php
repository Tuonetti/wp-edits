<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Remove individual WordPress "bloat" items.
 */
wpe_register_feature([
	'id'          => 'remove_bloat',
	'title'       => 'Remove Frontend & Dashboard Bloat',
	'description' => 'Disable default WordPress items that add weight without benefit on most sites.',
	'default'     => false,
	'fields'      => [
		// --- Frontend <head> tags ---
		[ 'id' => 'emojis',            'label' => 'Disable Emojis',             'type' => 'checkbox', 'default' => 0, 'help' => 'Removes emoji JS + CSS loaded on every page.' ],
		[ 'id' => 'embeds',            'label' => 'Disable oEmbed',             'type' => 'checkbox', 'default' => 0, 'help' => 'Removes the embed JS and discovery links.' ],
		[ 'id' => 'wlw',               'label' => 'Remove WLW Manifest Link',   'type' => 'checkbox', 'default' => 0, 'help' => 'Windows Live Writer link — unused on modern sites.' ],
		[ 'id' => 'rsd',               'label' => 'Remove RSD Link',            'type' => 'checkbox', 'default' => 0, 'help' => 'Really Simple Discovery — only needed for XML-RPC clients.' ],
		[ 'id' => 'shortlink',         'label' => 'Remove Shortlink Tag',       'type' => 'checkbox', 'default' => 0 ],
		[ 'id' => 'generator',         'label' => 'Remove WP Version Meta',     'type' => 'checkbox', 'default' => 0, 'help' => 'Hides WordPress version from the <head> (minor security hardening).' ],
		[ 'id' => 'rest_output_link',  'label' => 'Remove REST API Link Tag',   'type' => 'checkbox', 'default' => 0 ],
		[ 'id' => 'feed_links',        'label' => 'Remove Feed Links',          'type' => 'checkbox', 'default' => 0, 'help' => 'Removes RSS/Atom feed <link> tags from <head>. Only if you don\'t use feeds.' ],
		[ 'id' => 'adjacent_posts',    'label' => 'Remove Prev/Next Post Links','type' => 'checkbox', 'default' => 0, 'help' => 'Removes relational prev/next <link> tags from single post pages.' ],

		// --- Dashboard widgets ---
		[ 'id' => 'dashboard_quick_press',    'label' => 'Remove Quick Draft Widget',    'type' => 'checkbox', 'default' => 0 ],
		[ 'id' => 'dashboard_activity',       'label' => 'Remove Activity Widget',       'type' => 'checkbox', 'default' => 0 ],
		[ 'id' => 'dashboard_incoming_links', 'label' => 'Remove Incoming Links Widget', 'type' => 'checkbox', 'default' => 0 ],
		[ 'id' => 'dashboard_primary',        'label' => 'Remove WordPress News Widget', 'type' => 'checkbox', 'default' => 0 ],
		[ 'id' => 'dashboard_secondary',      'label' => 'Remove Secondary News Widget', 'type' => 'checkbox', 'default' => 0 ],
		[ 'id' => 'dashboard_right_now',      'label' => 'Remove At a Glance Widget',    'type' => 'checkbox', 'default' => 0 ],
		[ 'id' => 'dashboard_recent_drafts',  'label' => 'Remove Recent Drafts Widget',  'type' => 'checkbox', 'default' => 0 ],
	],
	'callback'    => function( $settings ) {

		// -------- FRONTEND <HEAD> CLEANUP --------

		if ( ! empty( $settings['emojis'] ) ) {
			add_action( 'init', function() {
				remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
				remove_action( 'admin_print_scripts', 'print_emoji_detection_script' );
				remove_action( 'wp_print_styles', 'print_emoji_styles' );
				remove_action( 'admin_print_styles', 'print_emoji_styles' );
				remove_filter( 'the_content_feed', 'wp_staticize_emoji' );
				remove_filter( 'comment_text_rss', 'wp_staticize_emoji' );
				remove_filter( 'wp_mail', 'wp_staticize_emoji_for_email' );
				add_filter( 'emoji_svg_url', '__return_false' );
			} );
		}

		if ( ! empty( $settings['embeds'] ) ) {
			add_action( 'init', function() {
				remove_action( 'wp_head', 'wp_oembed_add_discovery_links' );
				remove_action( 'wp_head', 'wp_oembed_add_host_js' );
				add_filter( 'embed_oembed_discover', '__return_false' );
			} );
			// Also dequeue the wp-embed script on the frontend
			add_action( 'wp_enqueue_scripts', function() {
				wp_dequeue_script( 'wp-embed' );
			} );
		}

		if ( ! empty( $settings['wlw'] ) )             remove_action( 'wp_head', 'wlwmanifest_link' );
		if ( ! empty( $settings['rsd'] ) )              remove_action( 'wp_head', 'rsd_link' );
		if ( ! empty( $settings['shortlink'] ) )        remove_action( 'wp_head', 'wp_shortlink_wp_head' );
		if ( ! empty( $settings['generator'] ) )        remove_action( 'wp_head', 'wp_generator' );
		if ( ! empty( $settings['rest_output_link'] ) ) remove_action( 'wp_head', 'rest_output_link_wp_head', 10 );
		if ( ! empty( $settings['feed_links'] ) )       remove_action( 'wp_head', 'feed_links', 2 );
		if ( ! empty( $settings['adjacent_posts'] ) )   remove_action( 'wp_head', 'adjacent_posts_rel_link_wp_head', 10 );

		// -------- DASHBOARD WIDGET CLEANUP --------

		add_action( 'wp_dashboard_setup', function() use ( $settings ) {
			$widgets = [
				'dashboard_quick_press'    => [ 'dashboard', 'side' ],
				'dashboard_activity'       => [ 'dashboard', 'normal' ],
				'dashboard_incoming_links' => [ 'dashboard', 'normal' ],
				'dashboard_primary'        => [ 'dashboard', 'side' ],
				'dashboard_secondary'      => [ 'dashboard', 'side' ],
				'dashboard_right_now'      => [ 'dashboard', 'normal' ],
				'dashboard_recent_drafts'  => [ 'dashboard', 'side' ],
			];
			foreach ( $widgets as $id => $args ) {
				if ( ! empty( $settings[ $id ] ) ) {
					remove_meta_box( $id, $args[0], $args[1] );
				}
			}
		} );
	},
]);
