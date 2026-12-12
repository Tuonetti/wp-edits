<?php
/**
 * Database cleanup: weekly removal of the leftovers WordPress keeps.
 *
 * @package WP_Edits_By_Tuonetti
 */

return array(
	'id'          => 'db_cleanup',
	'group'       => 'speed',
	'title'       => __( 'Database cleanup', 'wpe-tuo' ),
	'description' => __( 'Once a week, removes the leftovers ticked below in small batches. The first cleanup runs a day after this is turned on, so check the counts on this card first. Deleted items cannot be brought back.', 'wpe-tuo' ),
	'min_wp'      => '6.6',
	'default_on'  => false,
	'settings'    => array(
		'revisions'      => array(
			'type'    => 'bool',
			'default' => true,
			'label'   => __( 'Old revisions', 'wpe-tuo' ),
			'help'    => __( 'Keeps the newest revisions of each post, as many as set below. Autosaves are left alone.', 'wpe-tuo' ),
		),
		'keep_revisions' => array(
			'type'    => 'int',
			'default' => 5,
			'min'     => 0,
			'max'     => 100,
			'label'   => __( 'Revisions to keep per post', 'wpe-tuo' ),
			'help'    => __( '0 removes every revision.', 'wpe-tuo' ),
		),
		'auto_drafts'    => array(
			'type'    => 'bool',
			'default' => true,
			'label'   => __( 'Auto-drafts older than 7 days', 'wpe-tuo' ),
			'help'    => __( 'Empty drafts the editor creates when it opens. WordPress removes them too, but only when someone writes a new post.', 'wpe-tuo' ),
		),
		'trash'          => array(
			'type'    => 'bool',
			'default' => true,
			'label'   => __( 'Trashed posts', 'wpe-tuo' ),
			'help'    => __( 'Posts, pages and other content in the trash for longer than the days below.', 'wpe-tuo' ),
		),
		'trash_days'     => array(
			'type'    => 'int',
			'default' => 30,
			'min'     => 1,
			'max'     => 365,
			'label'   => __( 'Days in the trash', 'wpe-tuo' ),
		),
		'transients'     => array(
			'type'    => 'bool',
			'default' => true,
			'label'   => __( 'Expired transients', 'wpe-tuo' ),
			'help'    => __( 'Cached values whose time ran out. Plugins create them again when needed.', 'wpe-tuo' ),
		),
		'orphan_meta'    => array(
			'type'    => 'bool',
			'default' => false,
			'label'   => __( 'Orphaned post meta', 'wpe-tuo' ),
			'help'    => __( 'Post meta whose post no longer exists. Can be slow on very large sites.', 'wpe-tuo' ),
		),
	),
	'install'     => 'Tuonetti\WPEdits\Modules\DbCleanup\Cleaner::install',
	'uninstall'   => 'Tuonetti\WPEdits\Modules\DbCleanup\Cleaner::uninstall',
	'info'        => 'Tuonetti\WPEdits\Modules\DbCleanup\Report::info',
);
