<?php
/**
 * Generator tags printed by WordPress and by plugins seen on Tuonetti's sites.
 *
 * callbacks: printers to unhook, by function name or by class and method
 *            (matched against the object the plugin registered).
 * filters:   filters whose value is the tag itself; they are emptied.
 *
 * The WordPress tag also covers WooCommerce, which adds its version to it.
 *
 * @package WP_Edits_By_Tuonetti
 */

return array(
	'callbacks' => array(
		// WPML.
		array(
			'hook'     => 'wp_head',
			'callback' => array( 'SitePress', 'meta_generator_tag' ),
			'priority' => 10,
		),
		// Slider Revolution.
		array(
			'hook'     => 'wp_head',
			'callback' => array( 'RevSliderFront', 'add_meta_generator' ),
			'priority' => 10,
		),
		// WPBakery Page Builder.
		array(
			'hook'     => 'wp_head',
			'callback' => array( 'Vc_Base', 'addMetaData' ),
			'priority' => 10,
		),
	),
	'filters'   => array(
		'the_generator',
		// Site Kit by Google prints its tag through this filter.
		'googlesitekit_generator',
	),
);
