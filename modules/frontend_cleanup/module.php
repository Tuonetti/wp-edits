<?php
/**
 * Front-end cleanup: remove what WordPress and plugins print into every page
 * that most sites do not use. Each tick is independent.
 *
 * @package WP_Edits_By_Tuonetti
 */

return array(
	'id'          => 'frontend_cleanup',
	'group'       => 'speed',
	'title'       => __( 'Front-end cleanup', 'wpe-tuo' ),
	'description' => __( 'Removes tags, scripts and styles that WordPress adds to every page and most sites never use. Tick only what you need gone.', 'wpe-tuo' ),
	'min_wp'      => '6.6',
	'default_on'  => false,
	'settings'    => array(
		'emojis'         => array(
			'type'    => 'bool',
			'default' => false,
			'label'   => __( 'Emoji script and styles', 'wpe-tuo' ),
			'help'    => __( 'Browsers show emoji on their own. Removes the detection script, its styles and the emoji images in feeds and emails.', 'wpe-tuo' ),
		),
		'embeds'         => array(
			'type'    => 'bool',
			'default' => false,
			'label'   => __( 'Embed discovery and script', 'wpe-tuo' ),
			'help'    => __( 'Other sites can no longer embed your posts as cards. YouTube and other embeds in your own posts keep working.', 'wpe-tuo' ),
		),
		'rsd'            => array(
			'type'    => 'bool',
			'default' => false,
			'label'   => __( 'RSD link', 'wpe-tuo' ),
			'help'    => __( 'Only old desktop blogging apps use it.', 'wpe-tuo' ),
		),
		'wlw'            => array(
			'type'    => 'bool',
			'default' => false,
			'label'   => __( 'Windows Live Writer link', 'wpe-tuo' ),
			'help'    => __( 'WordPress no longer prints it; this removes it when a theme still adds it.', 'wpe-tuo' ),
		),
		'shortlink'      => array(
			'type'    => 'bool',
			'default' => false,
			'label'   => __( 'Shortlink tag and header', 'wpe-tuo' ),
		),
		'rest_link'      => array(
			'type'    => 'bool',
			'default' => false,
			'label'   => __( 'REST API link tag and header', 'wpe-tuo' ),
			'help'    => __( 'The REST API itself keeps working.', 'wpe-tuo' ),
		),
		'feed_links'     => array(
			'type'    => 'bool',
			'default' => false,
			'label'   => __( 'Feed links', 'wpe-tuo' ),
			'help'    => __( 'Removes the RSS links from the page head. The feeds themselves stay; use Feeds off to close them.', 'wpe-tuo' ),
		),
		'adjacent_posts' => array(
			'type'    => 'bool',
			'default' => false,
			'label'   => __( 'Previous and next post links', 'wpe-tuo' ),
			'help'    => __( 'The hidden links in the page head, not the links your theme shows.', 'wpe-tuo' ),
		),
		'generators'     => array(
			'type'    => 'bool',
			'default' => false,
			'label'   => __( 'Generator tags', 'wpe-tuo' ),
			'help'    => __( 'Removes the tags that name WordPress and known plugins, with their versions.', 'wpe-tuo' ),
		),
		'jquery_migrate' => array(
			'type'    => 'bool',
			'default' => false,
			'label'   => __( 'jQuery Migrate on the front end', 'wpe-tuo' ),
			'help'    => __( 'Very old themes and plugins may need it. Check the site after ticking this.', 'wpe-tuo' ),
		),
		'dashicons'      => array(
			'type'    => 'bool',
			'default' => false,
			'label'   => __( 'Dashicons for visitors', 'wpe-tuo' ),
			'help'    => __( 'Logged-in users keep them for the admin bar. A theme or plugin that needs them still loads them.', 'wpe-tuo' ),
		),
		'global_styles'  => array(
			'type'    => 'bool',
			'default' => false,
			'label'   => __( 'Global styles and duotone filters', 'wpe-tuo' ),
			'help'    => __( 'For classic themes and page builders. Leave this off on a block theme: its colours, fonts and spacing come from global styles.', 'wpe-tuo' ),
		),
		'self_pingbacks' => array(
			'type'    => 'bool',
			'default' => false,
			'label'   => __( 'Pingbacks to your own posts', 'wpe-tuo' ),
		),
		'block_css'      => array(
			'type'          => 'enum',
			'default'       => 'keep',
			'choices'       => array( 'keep', 'per_block', 'remove' ),
			'choice_labels' => array(
				'keep'      => __( 'Keep', 'wpe-tuo' ),
				'per_block' => __( 'Per block', 'wpe-tuo' ),
				'remove'    => __( 'Remove', 'wpe-tuo' ),
			),
			'label'         => __( 'Block styles', 'wpe-tuo' ),
			'help'          => __( 'Keep: as WordPress does. Per block: load only the styles of blocks on the page. Remove: no block library styles at all, for sites built with a page builder.', 'wpe-tuo' ),
		),
	),
);
