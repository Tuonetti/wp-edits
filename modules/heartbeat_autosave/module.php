<?php
/**
 * Heartbeat and autosave: how often the browser talks to the server, how
 * often the editor saves a draft, and how many revisions are kept.
 *
 * @package WP_Edits_By_Tuonetti
 */

$wpe_tuo_heartbeat = array(
	'type'          => 'enum',
	'default'       => 'normal',
	'choices'       => array( 'normal', 'custom', 'off' ),
	'choice_labels' => array(
		'normal' => __( 'Normal', 'wpe-tuo' ),
		'custom' => __( 'Custom interval', 'wpe-tuo' ),
		'off'    => __( 'Off', 'wpe-tuo' ),
	),
);

return array(
	'id'          => 'heartbeat_autosave',
	'group'       => 'speed',
	'title'       => __( 'Heartbeat and autosave', 'wpe-tuo' ),
	'description' => __( 'Fewer background requests from open browser tabs, a chosen autosave interval and a limit on stored revisions.', 'wpe-tuo' ),
	'min_wp'      => '6.6',
	'default_on'  => false,
	'risk'        => __( 'If the heartbeat is off in the editor, post locking stops: two people can edit the same post and overwrite each other. The classic editor also stops autosaving, and expired logins are not noticed until saving.', 'wpe-tuo' ),
	'settings'    => array(
		'heartbeat_dashboard' => $wpe_tuo_heartbeat + array(
			'label' => __( 'Heartbeat on admin screens', 'wpe-tuo' ),
			'help'  => __( 'Every admin screen except the editor.', 'wpe-tuo' ),
		),
		'heartbeat_editor'    => $wpe_tuo_heartbeat + array(
			'label' => __( 'Heartbeat in the editor', 'wpe-tuo' ),
			'help'  => __( 'Keep it on unless the server struggles: it locks posts while someone edits them.', 'wpe-tuo' ),
		),
		'heartbeat_front'     => $wpe_tuo_heartbeat + array(
			'label' => __( 'Heartbeat on the site', 'wpe-tuo' ),
			'help'  => __( 'Only plugins that need it load it for visitors.', 'wpe-tuo' ),
		),
		'interval'            => array(
			'type'    => 'int',
			'default' => 60,
			'min'     => 15,
			'max'     => 300,
			'label'   => __( 'Custom interval (seconds)', 'wpe-tuo' ),
			'help'    => __( 'Used where the heartbeat is set to a custom interval. WordPress uses 60.', 'wpe-tuo' ),
		),
		'autosave'            => array(
			'type'    => 'int',
			'default' => 0,
			'min'     => 0,
			'max'     => 600,
			'label'   => __( 'Autosave interval (seconds)', 'wpe-tuo' ),
			'help'    => __( '0 keeps WordPress\'s own interval (60 seconds).', 'wpe-tuo' ),
		),
		'revisions'           => array(
			'type'    => 'int',
			'default' => -1,
			'min'     => -1,
			'max'     => 100,
			'label'   => __( 'Revisions to keep', 'wpe-tuo' ),
			'help'    => __( '-1 keeps WordPress\'s own limit (unlimited unless wp-config.php sets one). 0 keeps none.', 'wpe-tuo' ),
		),
		'revisions_by_type'   => array(
			'type'    => 'int_map',
			'default' => array(),
			'min'     => -1,
			'max'     => 100,
			'label'   => __( 'Revisions per post type', 'wpe-tuo' ),
			'help'    => __( 'One per line, like page=10. Overrides the number above for that post type; -1 is unlimited.', 'wpe-tuo' ),
		),
	),
);
