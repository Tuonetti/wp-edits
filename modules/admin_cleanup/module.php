<?php
/**
 * Admin cleanup: dashboard widgets, "Howdy", the front-end admin bar and notices.
 *
 * @package WP_Edits_By_Tuonetti
 */

return array(
	'id'          => 'admin_cleanup',
	'group'       => 'admin',
	'title'       => __( 'Admin cleanup', 'wpe-tuo' ),
	'description' => __( 'A calmer admin for clients: hide dashboard widgets nobody uses, drop "Howdy" from the admin bar, show the admin bar on the site to administrators only, and keep admin notices for administrators.', 'wpe-tuo' ),
	'min_wp'      => '6.6',
	'default_on'  => false,
	'settings'    => array(
		'widgets'               => array(
			'type'          => 'strings',
			'default'       => array(),
			'choices'       => array( 'dashboard_right_now', 'dashboard_activity', 'dashboard_quick_press', 'dashboard_primary', 'dashboard_site_health', 'welcome_panel', 'dashboard_recent_drafts' ),
			'choice_labels' => array(
				'dashboard_right_now'     => __( 'At a Glance', 'wpe-tuo' ),
				'dashboard_activity'      => __( 'Activity', 'wpe-tuo' ),
				'dashboard_quick_press'   => __( 'Quick Draft', 'wpe-tuo' ),
				'dashboard_primary'       => __( 'WordPress Events and News', 'wpe-tuo' ),
				'dashboard_site_health'   => __( 'Site Health Status', 'wpe-tuo' ),
				'welcome_panel'           => __( 'Welcome panel', 'wpe-tuo' ),
				'dashboard_recent_drafts' => __( 'Recent Drafts (older WordPress)', 'wpe-tuo' ),
			),
			'label'         => __( 'Dashboard widgets to hide', 'wpe-tuo' ),
		),
		'no_howdy'              => array(
			'type'    => 'bool',
			'default' => false,
			'label'   => __( 'Just the name in the admin bar, without "Howdy"', 'wpe-tuo' ),
		),
		'admin_bar_admins_only' => array(
			'type'    => 'bool',
			'default' => false,
			'label'   => __( 'Admin bar on the site for administrators only', 'wpe-tuo' ),
		),
		'notices_admins_only'   => array(
			'type'    => 'bool',
			'default' => false,
			'label'   => __( 'Admin notices for administrators only', 'wpe-tuo' ),
			'help'    => __( 'Editors and other users no longer see plugin and update notices.', 'wpe-tuo' ),
		),
	),
);
