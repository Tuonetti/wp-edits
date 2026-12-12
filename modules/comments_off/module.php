<?php
/**
 * Comments off: no comments or pings anywhere.
 *
 * @package WP_Edits_By_Tuonetti
 */

return array(
	'id'          => 'comments_off',
	'group'       => 'speed',
	'title'       => __( 'Comments off', 'wpe-tuo' ),
	'description' => __( 'Closes comments and pings on every post type and hides the comment screens, menus and widgets. WordPress\'s own comment REST routes, comment feeds and the reply script go too, and comments posted straight to the server are refused. Existing comments are hidden, never deleted, and come back when this is turned off.', 'wpe-tuo' ),
	'min_wp'      => '6.6',
	'default_on'  => false,
	'settings'    => array(),
);
