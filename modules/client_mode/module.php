<?php
/**
 * Client mode: the Tuonetti allow-list, and what everyone else may not do.
 *
 * @package WP_Edits_By_Tuonetti
 */

return array(
	'id'          => 'client_mode',
	'group'       => 'agency',
	'title'       => __( 'Client mode', 'wpe-tuo' ),
	'description' => __( 'Only users on the Tuonetti allow-list may install, activate, update, delete or edit plugins and themes, update WordPress, and see or change WP-Edits; MainWP does the updates. Nobody outside the list can edit, demote, delete or reset the password of a listed user. The person who turns it on and MainWP\'s connected admin join the list automatically. It guards against mistakes and account takeovers; client admins keep unfiltered HTML for their page builders. WP-CLI and scheduled tasks are never restricted.', 'wpe-tuo' ),
	'min_wp'      => '6.6',
	'default_on'  => false,
	'settings'    => array(
		'users'      => array(
			'type'    => 'users',
			'default' => array(),
			'local'   => true,
			'label'   => __( 'Tuonetti allow-list', 'wpe-tuo' ),
			'help'    => __( 'Administrators who keep every right. The list is never empty while Client mode is on.', 'wpe-tuo' ),
		),
		'hide_menus' => array(
			'type'          => 'strings',
			'default'       => array(),
			'choices'       => array( 'tools.php', 'options-general.php', 'edit-comments.php', 'users.php', 'themes.php' ),
			'choice_labels' => array(
				'tools.php'           => __( 'Tools', 'wpe-tuo' ),
				'options-general.php' => __( 'Settings', 'wpe-tuo' ),
				'edit-comments.php'   => __( 'Comments', 'wpe-tuo' ),
				'users.php'           => __( 'Users', 'wpe-tuo' ),
				'themes.php'          => __( 'Appearance', 'wpe-tuo' ),
			),
			'label'         => __( 'Menus to hide from users not on the list', 'wpe-tuo' ),
			'help'          => __( 'Hiding a menu only tidies the admin; the pages still open for users who have the rights.', 'wpe-tuo' ),
		),
	),
	'normalize'   => 'Tuonetti\WPEdits\Modules\ClientMode\Allowlist::normalize',
	'install'     => 'Tuonetti\WPEdits\Modules\ClientMode\MainWp::install',
	'uninstall'   => 'Tuonetti\WPEdits\Modules\ClientMode\MainWp::uninstall',
	'info'        => 'Tuonetti\WPEdits\Modules\ClientMode\Allowlist::info',
);
