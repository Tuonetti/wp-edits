<?php
/**
 * Branded login page: the Tuonetti logo and colours on wp-login.php.
 *
 * @package WP_Edits_By_Tuonetti
 */

return array(
	'id'          => 'login_branding',
	'group'       => 'agency',
	'title'       => __( 'Branded login page', 'wpe-tuo' ),
	'description' => __( 'The Tuonetti logo and colours on the login page. The logo links to the site\'s home page, and a small line under the form says the site is maintained by Tuonetti, with the support address.', 'wpe-tuo' ),
	'min_wp'      => '6.6',
	'default_on'  => false,
	'settings'    => array(),
);
