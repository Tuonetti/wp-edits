<?php
/**
 * Block control: hide blocks, classic editor per post type, classic widgets.
 *
 * @package WP_Edits_By_Tuonetti
 */

return array(
	'id'            => 'block_control',
	'group'         => 'content',
	'title'         => __( 'Block control', 'wpe-tuo' ),
	'description'   => __( 'Hides chosen blocks from the block inserter for everyone, so clients pick from the blocks the site is built with. Blocks already in content keep working. Can also bring back the classic editor for chosen post types, and the classic widgets screen.', 'wpe-tuo' ),
	'min_wp'        => '6.6',
	'default_on'    => false,
	'settings'      => array(
		'hidden_blocks'   => array(
			'type'    => 'strings',
			'default' => array(),
			'pattern' => '#^[a-z0-9-]+/[a-z0-9-]+$#',
			'label'   => __( 'Blocks to hide', 'wpe-tuo' ),
			'help'    => __( 'One block name per line, such as core/verse or core/freeform.', 'wpe-tuo' ),
		),
		'classic_editor'  => array(
			'type'    => 'strings',
			'default' => array(),
			'pattern' => '#^[a-z0-9_-]{1,20}$#',
			'label'   => __( 'Classic editor for these post types', 'wpe-tuo' ),
			'help'    => __( 'One post type per line, such as post or page. Empty: the block editor everywhere.', 'wpe-tuo' ),
		),
		'classic_widgets' => array(
			'type'    => 'bool',
			'default' => false,
			'label'   => __( 'Classic widgets screen', 'wpe-tuo' ),
		),
	),
	'overlaps'      => array( 'classic' ),
	'overlap_notes' => array(
		/* translators: %s: plugin names. */
		'classic' => __( '%s also switches editors. Keep one of them, so it is clear which setting decides.', 'wpe-tuo' ),
	),
);
