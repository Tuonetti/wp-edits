<?php
/**
 * Content tweaks: excerpts, a few shortcodes, attachment pages and editor extras.
 *
 * @package WP_Edits_By_Tuonetti
 */

return array(
	'id'          => 'content_tweaks',
	'group'       => 'content',
	'title'       => __( 'Content tweaks', 'wpe-tuo' ),
	'description' => __( 'Small things most sites set by hand: excerpt length and the "read more" link, the shortcodes [year], [site_name] and [copyright], no separate pages for uploaded files, and no Openverse images, remote patterns or block directory in the editor.', 'wpe-tuo' ),
	'min_wp'      => '6.6',
	'default_on'  => false,
	'settings'    => array(
		'excerpt_length'      => array(
			'type'    => 'int',
			'default' => 0,
			'min'     => 0,
			'max'     => 500,
			'label'   => __( 'Excerpt length (words)', 'wpe-tuo' ),
			'help'    => __( '0 keeps the WordPress default (55).', 'wpe-tuo' ),
		),
		'read_more'           => array(
			'type'       => 'text',
			'default'    => '',
			'max_length' => 100,
			'label'      => __( '"Read more" link text after an excerpt', 'wpe-tuo' ),
			'help'       => __( 'Empty keeps the WordPress default […] without a link.', 'wpe-tuo' ),
		),
		'shortcodes'          => array(
			'type'    => 'bool',
			'default' => false,
			'label'   => __( 'Shortcodes [year], [site_name] and [copyright]', 'wpe-tuo' ),
			'help'    => __( 'For footers: [copyright] shows "© 2019–2026 Site name". A shortcode another plugin already has is left to it.', 'wpe-tuo' ),
		),
		'copyright_from'      => array(
			'type'    => 'int',
			'default' => 0,
			'min'     => 0,
			'max'     => 2100,
			'label'   => __( 'First year in [copyright]', 'wpe-tuo' ),
			'help'    => __( '0 shows the current year only.', 'wpe-tuo' ),
		),
		'no_attachment_pages' => array(
			'type'    => 'bool',
			'default' => false,
			'label'   => __( 'No separate pages for uploaded files', 'wpe-tuo' ),
			'help'    => __( 'Links to an upload go to the file itself. Left to SEOPress when it already redirects them.', 'wpe-tuo' ),
		),
		'no_editor_extras'    => array(
			'type'    => 'bool',
			'default' => false,
			'label'   => __( 'No Openverse, remote patterns or block directory in the editor', 'wpe-tuo' ),
			'help'    => __( 'The editor then offers only what is on this site, and loads faster.', 'wpe-tuo' ),
		),
	),
	'info'        => 'Tuonetti\WPEdits\Modules\ContentTweaks\Tweaks::info',
);
