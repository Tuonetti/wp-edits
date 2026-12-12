<?php
/**
 * Maintenance and coming soon: a Tuonetti-branded page for visitors, with an access link.
 *
 * @package WP_Edits_By_Tuonetti
 */

return array(
	'id'          => 'maintenance',
	'group'       => 'agency',
	'title'       => __( 'Maintenance and coming soon', 'wpe-tuo' ),
	'description' => __( 'Shows visitors a Tuonetti page instead of the site, with status 503 so search engines come back later. The chosen roles see the site as usual, and an access link lets people without an account see it too. The REST API is closed to visitors as well.', 'wpe-tuo' ),
	'min_wp'      => '6.6',
	'default_on'  => false,
	'settings'    => array(
		'mode'        => array(
			'type'          => 'enum',
			'default'       => 'maintenance',
			'choices'       => array( 'maintenance', 'coming_soon' ),
			'choice_labels' => array(
				'maintenance' => __( 'Maintenance: "We\'ll be back soon"', 'wpe-tuo' ),
				'coming_soon' => __( 'Coming soon: "Opening soon"', 'wpe-tuo' ),
			),
			'label'         => __( 'Page', 'wpe-tuo' ),
		),
		'roles'       => array(
			'type'    => 'roles',
			'default' => array( 'administrator', 'editor' ),
			'label'   => __( 'Who sees the site when signed in', 'wpe-tuo' ),
		),
		'access_key'  => array(
			'type'       => 'text',
			'default'    => '',
			'max_length' => 64,
			'secret'     => true,
			'label'      => __( 'Access key', 'wpe-tuo' ),
			'help'       => __( 'Part of the access link. Left empty, a new key is made when the module is turned on. Changing it ends access for everyone who used the old link.', 'wpe-tuo' ),
		),
		'cookie_days' => array(
			'type'    => 'int',
			'default' => 30,
			'min'     => 1,
			'max'     => 365,
			'label'   => __( 'Access lasts (days)', 'wpe-tuo' ),
			'help'    => __( 'How long the access link keeps working in the browser it was opened in.', 'wpe-tuo' ),
		),
	),
	'risk'        => __( 'Visitors see the Tuonetti page instead of the site until this module is turned off.', 'wpe-tuo' ),
	'normalize'   => 'Tuonetti\WPEdits\Modules\Maintenance\Gate::normalize',
	'info'        => 'Tuonetti\WPEdits\Modules\Maintenance\Gate::info',
);
