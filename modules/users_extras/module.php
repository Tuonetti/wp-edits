<?php
/**
 * Users list extras: last login and registration date, with filters.
 *
 * @package WP_Edits_By_Tuonetti
 */

return array(
	'id'          => 'users_extras',
	'group'       => 'admin',
	'title'       => __( 'Users list extras', 'wpe-tuo' ),
	'description' => __( 'Adds "Last login" and "Registered" columns to the Users list, both sortable, and views for users who have never signed in or not for 180 days, so old accounts are easy to find and remove. Only the date of the last login is kept, written at most once a day; logins before the module was turned on are not known.', 'wpe-tuo' ),
	'min_wp'      => '6.6',
	'default_on'  => false,
	'settings'    => array(),
);
