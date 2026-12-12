<?php
/**
 * Duplicate posts: copy a post, page or custom post as a draft.
 *
 * @package WP_Edits_By_Tuonetti
 */

return array(
	'id'          => 'duplicate_posts',
	'group'       => 'content',
	'title'       => __( 'Duplicate posts', 'wpe-tuo' ),
	'description' => __( 'Adds Duplicate to the post lists (as a link and a bulk action) and to the admin bar on the edit screen. The copy is a draft owned by you, with the content, excerpt, categories and tags, custom fields, featured image, template, parent and order. Users can copy only what they may edit.', 'wpe-tuo' ),
	'min_wp'      => '6.6',
	'default_on'  => false,
	'settings'    => array(
		'post_types' => array(
			'type'    => 'strings',
			'default' => array(),
			'pattern' => '#^[a-z0-9_-]{1,20}$#',
			'label'   => __( 'Post types', 'wpe-tuo' ),
			'help'    => __( 'One post type per line, such as post, page or product. Empty: every type with an admin screen.', 'wpe-tuo' ),
		),
	),
);
