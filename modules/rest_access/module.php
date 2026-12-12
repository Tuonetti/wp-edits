<?php
/**
 * REST API access: what visitors may call.
 *
 * @package WP_Edits_By_Tuonetti
 */

return array(
	'id'          => 'rest_access',
	'group'       => 'security',
	'title'       => __( 'REST API access', 'wpe-tuo' ),
	'description' => __( 'Limits what visitors can ask the REST API. In allow-list mode they can read posts and pages, use embeds and the routes known plugins need (forms, shop checkout, consent banner), and nothing else; the users list stays closed. Logged-in users are never limited, except in "Administrators only". New plugin routes raise a notice with Allow and Keep blocked buttons.', 'wpe-tuo' ),
	'min_wp'      => '6.6',
	'default_on'  => false,
	'settings'    => array(
		'mode'  => array(
			'type'          => 'enum',
			'default'       => 'allowlist',
			'choices'       => array( 'allowlist', 'logged_in', 'admins' ),
			'choice_labels' => array(
				'allowlist' => __( 'Allow-list for visitors (recommended)', 'wpe-tuo' ),
				'logged_in' => __( 'Logged-in users only', 'wpe-tuo' ),
				'admins'    => __( 'Administrators only', 'wpe-tuo' ),
			),
			'label'         => __( 'Mode', 'wpe-tuo' ),
			'help'          => __( '"Logged-in users only" stops forms and shops that use the REST API for visitors. "Administrators only" also stops the block editor for editors and authors.', 'wpe-tuo' ),
		),
		'allow' => array(
			'type'    => 'strings',
			'default' => array(),
			'pattern' => '#^/?[a-z0-9._-]+(/[a-z0-9._-]+)*/?$#i',
			'label'   => __( 'Also allow for visitors', 'wpe-tuo' ),
			'help'    => __( 'One REST namespace or route per line, such as myplugin/v1.', 'wpe-tuo' ),
		),
		'block' => array(
			'type'    => 'strings',
			'default' => array(),
			'pattern' => '#^/?[a-z0-9._-]+(/[a-z0-9._-]+)*/?$#i',
			'label'   => __( 'Always block for visitors', 'wpe-tuo' ),
			'help'    => __( 'Wins over everything above, including the built-in list.', 'wpe-tuo' ),
		),
	),
	'install'     => 'Tuonetti\WPEdits\Modules\RestAccess\Discovery::install',
	'uninstall'   => 'Tuonetti\WPEdits\Modules\RestAccess\Discovery::uninstall',
	'info'        => 'Tuonetti\WPEdits\Modules\RestAccess\Discovery::info',
);
