<?php
/**
 * Google Fonts: stop loading fonts from Google's servers.
 *
 * @package WP_Edits_By_Tuonetti
 */

return array(
	'id'            => 'google_fonts',
	'group'         => 'speed',
	'title'         => __( 'Google Fonts', 'wpe-tuo' ),
	'description'   => __( 'Removes stylesheets loaded from Google Fonts and the connections opened for them. Visitors\' browsers no longer contact Google for fonts, which also helps with privacy rules. Fonts then fall back to what the theme lists next, so check how the site looks.', 'wpe-tuo' ),
	'min_wp'        => '6.6',
	'default_on'    => false,
	'settings'      => array(),
	'overlaps'      => array( 'builder' ),
	'overlap_notes' => array(
		/* translators: %s: names of page builders or themes. */
		'builder' => __( '%s can load Google Fonts from this site\'s own server. Turn that on in its settings first; this module then removes whatever Google Fonts are left.', 'wpe-tuo' ),
	),
	'info'          => 'Tuonetti\WPEdits\Modules\GoogleFonts\GoogleFonts::info',
);
