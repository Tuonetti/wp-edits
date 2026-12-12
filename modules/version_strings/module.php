<?php
/**
 * Version strings: hide WordPress and plugin versions in asset URLs.
 *
 * @package WP_Edits_By_Tuonetti
 */

return array(
	'id'          => 'version_strings',
	'group'       => 'speed',
	'title'       => __( 'Version strings', 'wpe-tuo' ),
	'description' => __( 'Replaces the version number at the end of this site\'s CSS and JavaScript addresses with a short code. Browsers still fetch new files after an update, but nobody can read which WordPress or plugin versions run here.', 'wpe-tuo' ),
	'min_wp'      => '6.6',
	'default_on'  => false,
	'settings'    => array(),
);
