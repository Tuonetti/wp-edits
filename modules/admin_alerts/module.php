<?php
/**
 * Admin alerts: tell the owner when someone gains power over the site.
 *
 * @package WP_Edits_By_Tuonetti
 */

$wpe_tuo_events = array( 'admin_created', 'admin_promoted', 'plugin_installed', 'plugin_activated', 'theme_switched', 'settings_changed', 'health_critical', 'ability_change' );

return array(
	'id'          => 'admin_alerts',
	'group'       => 'security',
	'title'       => __( 'Admin alerts', 'wpe-tuo' ),
	'description' => __( 'Sends an email, and optionally a webhook message such as Slack, when an administrator account is created, a user becomes administrator, a plugin is installed or activated, the theme is switched or WP-Edits settings change. At most 20 alerts an hour, so an attack can\'t flood the inbox. Sent from a background event, so a slow mail server never slows the action.', 'wpe-tuo' ),
	'min_wp'      => '6.6',
	'default_on'  => false,
	'settings'    => array(
		'emails'  => array(
			'type'    => 'email_list',
			'default' => array(),
			'label'   => __( 'Send alerts to', 'wpe-tuo' ),
			'help'    => __( 'One address per line. Empty: the site\'s administration email address.', 'wpe-tuo' ),
		),
		'webhook' => array(
			'type'    => 'url',
			'default' => '',
			'secret'  => true,
			'label'   => __( 'Webhook (optional)', 'wpe-tuo' ),
			'help'    => __( 'An https:// address, such as a Slack incoming webhook. Each alert is posted as {"text": "..."}. Never exported.', 'wpe-tuo' ),
		),
		'events'  => array(
			'type'          => 'strings',
			'default'       => $wpe_tuo_events,
			'choices'       => $wpe_tuo_events,
			'choice_labels' => array(
				'admin_created'    => __( 'An administrator account is created', 'wpe-tuo' ),
				'admin_promoted'   => __( 'A user becomes administrator', 'wpe-tuo' ),
				'plugin_installed' => __( 'A plugin is installed', 'wpe-tuo' ),
				'plugin_activated' => __( 'A plugin is activated', 'wpe-tuo' ),
				'theme_switched'   => __( 'The theme is switched', 'wpe-tuo' ),
				'settings_changed' => __( 'WP-Edits settings change', 'wpe-tuo' ),
				'health_critical'  => __( 'A hosting check turns critical (Site health)', 'wpe-tuo' ),
				'ability_change'   => __( 'An agent changes something through WP-Edits abilities', 'wpe-tuo' ),
			),
			'label'         => __( 'Alert when', 'wpe-tuo' ),
		),
	),
	'uninstall'   => 'Tuonetti\WPEdits\Modules\AdminAlerts\Queue::uninstall',
	'info'        => 'Tuonetti\WPEdits\Modules\AdminAlerts\Sender::info',
);
