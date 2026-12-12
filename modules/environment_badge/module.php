<?php
/**
 * Environment badge and staging safety.
 *
 * @package WP_Edits_By_Tuonetti
 */

return array(
	'id'          => 'environment_badge',
	'group'       => 'agency',
	'title'       => __( 'Environment badge and staging safety', 'wpe-tuo' ),
	'description' => __( 'A coloured badge in the admin bar shows whether this is the production, staging, development or local site, from WordPress\'s environment type. Off production, search engines are kept out and outgoing email is held or sent to one address. A warning appears when the site\'s address differs from the production address it was first set up on, which usually means a copy.', 'wpe-tuo' ),
	'min_wp'      => '6.6',
	'default_on'  => false,
	'settings'    => array(
		'production_url' => array(
			'type'       => 'url',
			'default'    => '',
			'allow_http' => true,
			'local'      => true,
			'label'      => __( 'Production address', 'wpe-tuo' ),
			'help'       => __( 'Filled in with this site\'s address when the module is first turned on in production. It is never exported, so a copy of the site does not take it. Change it if the site moved for good.', 'wpe-tuo' ),
		),
		'mail'           => array(
			'type'          => 'enum',
			'default'       => 'hold',
			'choices'       => array( 'hold', 'redirect', 'send' ),
			'choice_labels' => array(
				'hold'     => __( 'Hold: send nothing, keep a list of the last 20', 'wpe-tuo' ),
				'redirect' => __( 'Send everything to one address', 'wpe-tuo' ),
				'send'     => __( 'Send as usual', 'wpe-tuo' ),
			),
			'label'         => __( 'Email off production', 'wpe-tuo' ),
		),
		'mail_to'        => array(
			'type'    => 'email',
			'default' => '',
			'label'   => __( 'Address for email off production', 'wpe-tuo' ),
			'help'    => __( 'Needed for "Send everything to one address". With "Hold", used when the site\'s mail plugin can\'t hold email.', 'wpe-tuo' ),
		),
		'noindex'        => array(
			'type'    => 'bool',
			'default' => true,
			'label'   => __( 'Keep search engines out off production', 'wpe-tuo' ),
		),
	),
	'normalize'   => 'Tuonetti\WPEdits\Modules\EnvironmentBadge\Safety::normalize',
	'uninstall'   => 'Tuonetti\WPEdits\Modules\EnvironmentBadge\Safety::uninstall',
	'info'        => 'Tuonetti\WPEdits\Modules\EnvironmentBadge\Safety::info',
);
