<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Performance tweaks — reduce server load and page weight.
 */
wpe_register_feature([
	'id'          => 'performance',
	'title'       => 'Performance Tweaks',
	'description' => 'Reduce unnecessary server load and page weight. Each option is independent.',
	'default'     => false,
	'fields'      => [
		[
			'id'      => 'heartbeat',
			'label'   => 'Heartbeat API',
			'type'    => 'select',
			'default' => 'default',
			'options' => [
				'default'    => 'Default (enabled everywhere)',
				'admin_only' => 'Admin pages only (disable on frontend)',
				'disabled'   => 'Disable entirely',
			],
			'help' => 'The Heartbeat API polls the server every 60 s. Disabling it on the frontend reduces AJAX load significantly. Disabling it entirely also turns off autosave and post locking in the editor.',
		],
		[
			'id'      => 'heartbeat_interval',
			'label'   => 'Heartbeat Interval (seconds)',
			'type'    => 'number',
			'default' => 60,
			'min'     => 15,
			'max'     => 300,
			'help'    => 'Only applies when Heartbeat is not fully disabled. 15–300, recommended 60–120.',
		],
		[
			'id'      => 'query_strings',
			'label'   => 'Remove Version Query Strings from Assets',
			'type'    => 'checkbox',
			'default' => 0,
			'help'    => 'Strips ?ver= from CSS/JS URLs so proxies and CDNs can cache them properly.',
		],
		[
			'id'      => 'self_pingbacks',
			'label'   => 'Disable Self-Pingbacks',
			'type'    => 'checkbox',
			'default' => 0,
			'help'    => 'Stops WordPress from sending pingbacks to other posts on the same site.',
		],
		[
			'id'      => 'block_css',
			'label'   => 'Remove Block Library CSS',
			'type'    => 'checkbox',
			'default' => 0,
			'help'    => 'Removes wp-block-library stylesheet. Safe if your theme or page builder handles block styles.',
		],
		[
			'id'      => 'global_styles',
			'label'   => 'Remove Global Styles CSS',
			'type'    => 'checkbox',
			'default' => 0,
			'help'    => 'Removes the inline wp-global-styles CSS injected by the block editor. Only disable if your theme doesn\'t rely on it.',
		],
		[
			'id'      => 'post_revisions',
			'label'   => 'Limit Post Revisions',
			'type'    => 'select',
			'default' => 'default',
			'options' => [
				'default' => 'Default (unlimited)',
				'10'      => 'Keep 10',
				'5'       => 'Keep 5',
				'3'       => 'Keep 3',
				'0'       => 'Disable revisions',
			],
			'help' => 'Unlimited revisions bloat the wp_posts table. Keeping 3–5 is a good balance.',
		],
	],
	'callback' => function( $settings ) {

		// --- Heartbeat ---
		$heartbeat          = $settings['heartbeat'] ?? 'default';
		$heartbeat_interval = min( 300, max( 15, absint( $settings['heartbeat_interval'] ?? 60 ) ) );

		if ( $heartbeat === 'disabled' ) {
			add_action( 'init', function() {
				wp_deregister_script( 'heartbeat' );
			} );
		} elseif ( $heartbeat === 'admin_only' ) {
			add_action( 'init', function() {
				if ( ! is_admin() ) {
					wp_deregister_script( 'heartbeat' );
				}
			} );
		}

		if ( $heartbeat !== 'disabled' && $heartbeat_interval !== 60 ) {
			add_filter( 'heartbeat_settings', function( $cfg ) use ( $heartbeat_interval ) {
				$cfg['interval'] = $heartbeat_interval;
				return $cfg;
			} );
		}

		// --- Version query strings ---
		if ( ! empty( $settings['query_strings'] ) ) {
			if ( ! function_exists( 'wpe_strip_ver_query_string' ) ) {
				function wpe_strip_ver_query_string( $src ) {
					if ( is_string( $src ) && strpos( $src, 'ver=' ) !== false ) {
						$src = remove_query_arg( 'ver', $src );
					}
					return $src;
				}
			}
			add_filter( 'style_loader_src',  'wpe_strip_ver_query_string', 15 );
			add_filter( 'script_loader_src', 'wpe_strip_ver_query_string', 15 );
		}

		// --- Self-pingbacks ---
		if ( ! empty( $settings['self_pingbacks'] ) ) {
			add_action( 'pre_ping', function( &$links ) {
				$home = home_url();
				foreach ( $links as $key => $link ) {
					if ( strpos( $link, $home ) === 0 ) {
						unset( $links[ $key ] );
					}
				}
			} );
		}

		// --- Block library CSS ---
		if ( ! empty( $settings['block_css'] ) ) {
			add_action( 'wp_enqueue_scripts', function() {
				wp_dequeue_style( 'wp-block-library' );
				wp_dequeue_style( 'wp-block-library-theme' );
				wp_dequeue_style( 'wc-block-style' );
			}, 100 );
		}

		// --- Global styles CSS ---
		if ( ! empty( $settings['global_styles'] ) ) {
			add_action( 'wp_enqueue_scripts', function() {
				wp_dequeue_style( 'global-styles' );
				wp_deregister_style( 'global-styles' );
			}, 100 );
		}

		// --- Post revisions ---
		$revisions = $settings['post_revisions'] ?? 'default';
		if ( $revisions !== 'default' ) {
			$limit = (int) $revisions;
			add_filter( 'wp_revisions_to_keep', function( $num, $post ) use ( $limit ) {
				return $limit;
			}, 10, 2 );
		}
	},
]);
