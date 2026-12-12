<?php
/**
 * Hardening: close the doors most sites never use.
 *
 * @package WP_Edits_By_Tuonetti
 */

return array(
	'id'            => 'hardening',
	'group'         => 'security',
	'title'         => __( 'Hardening', 'wpe-tuo' ),
	'description'   => __( 'Turns off the file editor, XML-RPC and application passwords where they are not needed, hides the WordPress version and shortens "Remember me".', 'wpe-tuo' ),
	'min_wp'        => '6.6',
	'default_on'    => false,
	'settings'      => array(
		'no_file_editor' => array(
			'type'    => 'bool',
			'default' => true,
			'label'   => __( 'File editor off', 'wpe-tuo' ),
			'help'    => __( 'Nobody can edit plugin or theme code from wp-admin, the same as DISALLOW_FILE_EDIT in wp-config.php. Installing and updating still work.', 'wpe-tuo' ),
		),
		'xmlrpc'         => array(
			'type'          => 'enum',
			'default'       => 'off',
			'choices'       => array( 'on', 'no_pingbacks', 'off' ),
			'choice_labels' => array(
				'on'           => __( 'On', 'wpe-tuo' ),
				'no_pingbacks' => __( 'Pingbacks off', 'wpe-tuo' ),
				'off'          => __( 'Off', 'wpe-tuo' ),
			),
			'label'         => __( 'XML-RPC', 'wpe-tuo' ),
			'help'          => __( 'An old remote interface, often used for password guessing. "Off" answers every request with 403 before WordPress does anything. "Pingbacks off" keeps it for apps that still need it.', 'wpe-tuo' ),
		),
		'app_passwords'  => array(
			'type'          => 'enum',
			'default'       => 'on',
			'choices'       => array( 'on', 'admins', 'off' ),
			'choice_labels' => array(
				'on'     => __( 'On', 'wpe-tuo' ),
				'admins' => __( 'Administrators only', 'wpe-tuo' ),
				'off'    => __( 'Off', 'wpe-tuo' ),
			),
			'label'         => __( 'Application passwords', 'wpe-tuo' ),
			'help'          => __( 'Passwords that let apps and services use the REST API as a user. Turn off only if nothing connects to the site that way.', 'wpe-tuo' ),
		),
		'hide_version'   => array(
			'type'    => 'bool',
			'default' => true,
			'label'   => __( 'Hide the WordPress version', 'wpe-tuo' ),
			'help'    => __( 'Removes the version from the page head and feeds. Version strings, in Speed, also hides it in the addresses of scripts and styles.', 'wpe-tuo' ),
		),
		'remember_days'  => array(
			'type'    => 'int',
			'default' => 0,
			'min'     => 0,
			'max'     => 14,
			'label'   => __( '"Remember me" lasts (days)', 'wpe-tuo' ),
			'help'    => __( '0 keeps WordPress\'s 14 days.', 'wpe-tuo' ),
		),
	),
	'overlaps'      => array( 'xmlrpc_users', 'security' ),
	'overlap_notes' => array(
		/* translators: %s: plugin names. */
		'xmlrpc_users' => __( '%s uses XML-RPC. Set XML-RPC to "Pingbacks off" instead of "Off".', 'wpe-tuo' ),
	),
);
