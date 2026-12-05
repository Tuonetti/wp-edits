<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Adds a [year] shortcode that outputs the current year.
 */
wpe_register_feature([
	'id'          => 'year_shortcode',
	'title'       => '[year] Shortcode',
	'description' => 'Outputs the current year using the [year] shortcode.',
	'default'     => false,
	'callback'    => function( $settings ) {

		add_shortcode( 'year', function() {
			return date_i18n( 'Y' ); // uses WP’s date with timezone
		});

	},
]);
