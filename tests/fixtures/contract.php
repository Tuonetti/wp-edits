<?php
/**
 * The module settings contract from the 2.0 plan, as data. CatalogueTest
 * checks every real module's catalogue against it; the upgrade, export and
 * import, WP-CLI and the agent abilities rely on these keys.
 *
 * A field without 'default' has a default the module task decides (noted).
 */

declare(strict_types=1);

$b = static fn( bool $default ): array => array( 'type' => 'bool', 'default' => $default );
$i = static fn( int $min, int $max, int $default ): array => array( 'type' => 'int', 'min' => $min, 'max' => $max, 'default' => $default );
$e = static fn( array $choices, string $default ): array => array( 'type' => 'enum', 'choices' => $choices, 'default' => $default );
$s = static fn( array $default = array() ): array => array( 'type' => 'strings', 'default' => $default );
$t = static fn( int $max, string $default = '' ): array => array( 'type' => 'text', 'max_length' => $max, 'default' => $default );

$module = static fn( string $group, array $settings = array(), string $min_wp = '6.6', bool $default_on = false ): array => array(
	'group'      => $group,
	'min_wp'     => $min_wp,
	'default_on' => $default_on,
	'settings'   => $settings,
);

$cleanup = array();
foreach ( array( 'emojis', 'embeds', 'rsd', 'wlw', 'shortlink', 'rest_link', 'feed_links', 'adjacent_posts', 'generators', 'jquery_migrate', 'dashicons', 'global_styles', 'self_pingbacks' ) as $key ) {
	$cleanup[ $key ] = $b( false );
}
$cleanup['block_css'] = $e( array( 'keep', 'per_block', 'remove' ), 'keep' );

$heartbeat = array( 'normal', 'custom', 'off' );

return array(
	'frontend_cleanup'    => $module( 'speed', $cleanup ),
	'heartbeat_autosave'  => $module(
		'speed',
		array(
			'heartbeat_dashboard' => $e( $heartbeat, 'normal' ),
			'heartbeat_editor'    => $e( $heartbeat, 'normal' ),
			'heartbeat_front'     => $e( $heartbeat, 'normal' ),
			'interval'            => $i( 15, 300, 60 ),
			'autosave'            => $i( 0, 600, 0 ),
			'revisions'           => $i( -1, 100, -1 ),
			'revisions_by_type'   => array( 'type' => 'int_map', 'min' => -1, 'max' => 100, 'default' => array() ),
		)
	),
	'version_strings'     => $module( 'speed' ),
	'speculative_loading' => $module(
		'speed',
		array(
			'mode'    => $e( array( 'default', 'off', 'prerender_moderate' ), 'prerender_moderate' ),
			'exclude' => $s(),
		),
		'6.8'
	),
	'feeds_off'           => $module( 'speed', array( 'mode' => $e( array( 'not_found', 'redirect' ), 'not_found' ) ) ),
	'google_fonts'        => $module( 'speed' ),
	'db_cleanup'          => $module(
		'speed',
		array(
			'revisions'      => $b( true ),
			'keep_revisions' => $i( 0, 100, 5 ),
			'auto_drafts'    => $b( true ),
			'trash'          => $b( true ),
			'trash_days'     => $i( 1, 365, 30 ),
			'transients'     => $b( true ),
			'orphan_meta'    => $b( false ),
		)
	),
	'comments_off'        => $module( 'speed' ),

	'hardening'           => $module(
		'security',
		array(
			'no_file_editor' => $b( true ),
			'xmlrpc'         => $e( array( 'on', 'no_pingbacks', 'off' ), 'off' ),
			'app_passwords'  => $e( array( 'on', 'admins', 'off' ), 'on' ),
			'hide_version'   => $b( true ),
			'remember_days'  => $i( 0, 14, 0 ),
		)
	),
	'user_privacy'        => $module(
		'security',
		array(
			'authors'       => $e( array( 'lookup', 'archives' ), 'archives' ),
			'users_rest'    => $b( true ),
			'users_sitemap' => $b( true ),
			'embed_author'  => $b( true ),
		)
	),
	'rest_access'         => $module(
		'security',
		array(
			'mode'  => $e( array( 'allowlist', 'logged_in', 'admins' ), 'allowlist' ),
			'allow' => $s(),
			'block' => $s(),
		)
	),
	'login_protection'    => $module(
		'security',
		array(
			'allow_ips'       => $s(),
			'proxy'           => $e( array( 'auto', 'remote_addr', 'cloudflare', 'forwarded' ), 'auto' ),
			'trusted_proxies' => $s(),
			'log'             => $b( true ),
		)
	),
	'admin_alerts'        => $module(
		'security',
		array(
			'emails'  => array( 'type' => 'email_list', 'default' => array() ),
			'webhook' => array( 'type' => 'url', 'default' => '', 'secret' => true ),
			'events'  => array( 'type' => 'strings' ), // Default: every event of Task 19.
		)
	),
	'security_headers'    => $module(
		'security',
		array(
			'nosniff'          => $b( true ),
			'referrer'         => $e( array( 'strict-origin-when-cross-origin', 'same-origin', 'no-referrer', 'off' ), 'strict-origin-when-cross-origin' ),
			'frames'           => $e( array( 'sameorigin', 'deny', 'off' ), 'sameorigin' ),
			'permissions'      => $t( 500, 'camera=(), microphone=(), geolocation=(), payment=()' ),
			'hsts'             => $e( array( 'off', '300', '86400', '31536000' ), 'off' ),
			'hsts_subdomains'  => $b( false ),
			'csp'              => $e( array( 'off', 'report_only', 'enforce' ), 'off' ),
			'csp_policy'       => array( 'type' => 'text', 'max_length' => 4000 ), // Default: starting policy of Task 20.
			'add_when_unknown' => $b( false ),
		)
	),
	'svg_uploads'         => $module( 'security', array( 'roles' => array( 'type' => 'roles', 'default' => array( 'administrator' ) ) ) ),
	'site_health'         => $module( 'security', array( 'hosted_by_tuonetti' => $e( array( 'unknown', 'yes', 'no' ), 'unknown' ) ), '6.6', true ),

	'duplicate_posts'     => $module( 'content', array( 'post_types' => $s() ) ),
	'public_previews'     => $module( 'content', array( 'hours' => $i( 1, 720, 48 ) ) ),
	'media_filenames'     => $module(
		'content',
		array(
			'lowercase'     => $b( true ),
			'transliterate' => $b( true ),
			'dashes'        => $b( true ),
		)
	),
	'image_settings'      => $module(
		'content',
		array(
			'big_image'      => $e( array( 'default', 'off', '1920', '2560', 'custom' ), 'default' ),
			'big_image_px'   => $i( 800, 10000, 2560 ),
			'jpeg_quality'   => $i( 0, 100, 0 ),
			'webp_quality'   => $i( 0, 100, 0 ),
			'output'         => $e( array( 'none', 'webp', 'avif' ), 'none' ),
			'disabled_sizes' => $s(),
		)
	),
	'content_tweaks'      => $module(
		'content',
		array(
			'excerpt_length'      => $i( 0, 500, 0 ),
			'read_more'           => $t( 100 ),
			'shortcodes'          => $b( false ),
			'copyright_from'      => $i( 0, 2100, 0 ),
			'no_attachment_pages' => $b( false ),
			'no_editor_extras'    => $b( false ),
		)
	),
	'block_control'       => $module(
		'content',
		array(
			'hidden_blocks'   => $s(),
			'classic_editor'  => $s(),
			'classic_widgets' => $b( false ),
		)
	),
	'header_footer_code'  => $module(
		'content',
		array(
			'head'        => array( 'type' => 'code', 'max_length' => 65536, 'default' => '' ),
			'body'        => array( 'type' => 'code', 'max_length' => 65536, 'default' => '' ),
			'footer'      => array( 'type' => 'code', 'max_length' => 65536, 'default' => '' ),
			'skip_admins' => $b( true ),
		)
	),

	'admin_cleanup'       => $module(
		'admin',
		array(
			'widgets'               => $s(),
			'no_howdy'              => $b( false ),
			'admin_bar_admins_only' => $b( false ),
			'notices_admins_only'   => $b( false ),
		)
	),
	'users_extras'        => $module( 'admin' ),
	'wp7_controls'        => $module(
		'admin',
		array(
			'ai_off'          => $b( true ),
			'hide_connectors' => $b( true ),
		),
		'7.0'
	),
	'agent_abilities'     => $module( 'admin', array(), '6.9' ),

	'maintenance'         => $module(
		'agency',
		array(
			'mode'        => $e( array( 'maintenance', 'coming_soon' ), 'maintenance' ),
			'roles'       => array( 'type' => 'roles', 'default' => array( 'administrator', 'editor' ) ),
			'access_key'  => array( 'type' => 'text', 'max_length' => 64, 'default' => '', 'secret' => true ),
			'cookie_days' => $i( 1, 365, 30 ),
		)
	),
	'login_branding'      => $module( 'agency' ),
	'admin_branding'      => $module( 'agency', array(), '6.6', true ),
	'client_mode'         => $module(
		'agency',
		array(
			'users'      => array( 'type' => 'users', 'default' => array(), 'local' => true ),
			'hide_menus' => $s(),
		)
	),
	'environment_badge'   => $module(
		'agency',
		array(
			'production_url' => array( 'type' => 'url', 'default' => '', 'allow_http' => true, 'local' => true ),
			'mail'           => $e( array( 'hold', 'redirect', 'send' ), 'hold' ),
			'mail_to'        => array( 'type' => 'email', 'default' => '' ),
			'noindex'        => $b( true ),
		)
	),
);
