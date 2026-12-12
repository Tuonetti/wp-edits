<?php
/**
 * Front-end cleanup: adds only the hooks for the ticked items.
 *
 * @package WP_Edits_By_Tuonetti
 */

use Tuonetti\WPEdits\Modules\FrontendCleanup\Cleanup;

return static function ( array $settings ): void {
	$on = static fn( string $key ): bool => ! empty( $settings[ $key ] );

	if ( $on( 'emojis' ) ) {
		Cleanup::remove_emojis();
		add_action( 'admin_init', array( Cleanup::class, 'remove_admin_emojis' ) );
		add_filter( 'emoji_svg_url', '__return_false' );
		add_filter( 'tiny_mce_plugins', array( Cleanup::class, 'without_tinymce_emoji' ) );
		add_filter( 'wp_resource_hints', array( Cleanup::class, 'without_emoji_hint' ), 10, 2 );
	}
	if ( $on( 'embeds' ) ) {
		remove_action( 'wp_head', 'wp_oembed_add_discovery_links', 4 );
		remove_action( 'wp_head', 'wp_oembed_add_discovery_links' );
		remove_action( 'wp_head', 'wp_oembed_add_host_js' );
		add_filter( 'embed_oembed_discover', '__return_false' );
		add_action( 'wp_enqueue_scripts', array( Cleanup::class, 'dequeue_embed' ), 100 );
		add_action( 'wp_footer', array( Cleanup::class, 'dequeue_embed' ), 1 );
	}
	if ( $on( 'rsd' ) ) {
		remove_action( 'wp_head', 'rsd_link' );
	}
	if ( $on( 'wlw' ) ) {
		remove_action( 'wp_head', 'wlwmanifest_link' );
	}
	if ( $on( 'shortlink' ) ) {
		remove_action( 'wp_head', 'wp_shortlink_wp_head', 10 );
		remove_action( 'template_redirect', 'wp_shortlink_header', 11 );
	}
	if ( $on( 'rest_link' ) ) {
		remove_action( 'wp_head', 'rest_output_link_wp_head', 10 );
		remove_action( 'template_redirect', 'rest_output_link_header', 11 );
	}
	if ( $on( 'feed_links' ) ) {
		remove_action( 'wp_head', 'feed_links', 2 );
		remove_action( 'wp_head', 'feed_links_extra', 3 );
	}
	if ( $on( 'adjacent_posts' ) ) {
		remove_action( 'wp_head', 'adjacent_posts_rel_link_wp_head', 10 );
	}
	if ( $on( 'generators' ) ) {
		remove_action( 'wp_head', 'wp_generator' );
		foreach ( Cleanup::generators()['filters'] as $filter ) {
			add_filter( $filter, '__return_empty_string', 99 );
		}
		// Plugins add their own printers late; take them out just before the head is printed.
		add_action( 'wp_head', array( Cleanup::class, 'remove_plugin_generators' ), 0 );
	}
	if ( $on( 'jquery_migrate' ) ) {
		add_action( 'wp_default_scripts', array( Cleanup::class, 'without_jquery_migrate' ), 20 );
		if ( isset( $GLOBALS['wp_scripts'] ) && $GLOBALS['wp_scripts'] instanceof WP_Scripts ) {
			Cleanup::without_jquery_migrate( $GLOBALS['wp_scripts'] );
		}
	}
	if ( $on( 'dashicons' ) ) {
		add_action( 'wp_enqueue_scripts', array( Cleanup::class, 'dequeue_dashicons' ), 100 );
	}
	if ( $on( 'global_styles' ) ) {
		remove_action( 'wp_enqueue_scripts', 'wp_enqueue_global_styles' );
		remove_action( 'wp_footer', 'wp_enqueue_global_styles', 1 );
		// Block style variations depend on the global styles stylesheet.
		remove_action( 'wp_enqueue_scripts', 'wp_enqueue_block_style_variation_styles', 1 );
		remove_action( 'wp_enqueue_scripts', array( 'WP_Duotone', 'output_block_styles' ), 9 );
		remove_action( 'wp_enqueue_scripts', array( 'WP_Duotone', 'output_global_styles' ), 11 );
		remove_action( 'wp_footer', array( 'WP_Duotone', 'output_footer_assets' ), 10 );
		remove_filter( 'render_block', array( 'WP_Duotone', 'render_duotone_support' ), 10 );
	}
	if ( $on( 'self_pingbacks' ) ) {
		add_action( 'pre_ping', array( Cleanup::class, 'skip_self_pings' ) );
	}

	$block_css = (string) ( $settings['block_css'] ?? 'keep' );
	if ( 'per_block' === $block_css ) {
		add_filter( 'should_load_separate_core_block_assets', '__return_true' );
	} elseif ( 'remove' === $block_css ) {
		add_action( 'wp_enqueue_scripts', array( Cleanup::class, 'dequeue_block_library' ), 100 );
	}
};
