<?php
/**
 * Admin branding: the Tuonetti logo, menu, footer line and dashboard box in wp-admin.
 *
 * @package WP_Edits_By_Tuonetti
 */

return array(
	'id'          => 'admin_branding',
	'group'       => 'agency',
	'title'       => __( 'Admin branding', 'wpe-tuo' ),
	'description' => __( 'The Tuonetti logo replaces the WordPress logo in the admin bar and opens a menu with support and the client portal. The admin footer says the site is maintained by Tuonetti, and a Tuonetti box on the dashboard tells everyone how to get help.', 'wpe-tuo' ),
	'min_wp'      => '6.6',
	'default_on'  => true,
	'settings'    => array(),
);
