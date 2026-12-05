<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Custom excerpt length feature.
 */
wpe_register_feature([
	'id'          => 'excerpt_length',
	'title'       => 'Custom Excerpt Length',
	'description' => 'Set the number of words used in WordPress excerpts.',
	'default'     => false,
	'fields'      => [
		[
			'id'      => 'length',
			'label'   => 'Excerpt length (words)',
			'type'    => 'number',
			'default' => 55,
			'min'     => 1,
			'max'     => 1000,
			'help'    => 'Default WordPress excerpt length is 55 words.',
		],
	],
	'callback'    => function( $settings ) {
		$length = isset( $settings['length'] ) && is_numeric( $settings['length'] )
			? absint( $settings['length'] )
			: 55;

		add_filter( 'excerpt_length', function() use ( $length ) {
			return $length;
		}, 999 );
	},
]);
