<?php
/**
 * WordPress 7 controls: the AI switch and the Connectors screen.
 *
 * @package WP_Edits_By_Tuonetti
 */

return array(
	'id'          => 'wp7_controls',
	'group'       => 'admin',
	'title'       => __( 'WordPress 7 controls', 'wpe-tuo' ),
	'description' => __( 'Turns off the AI features WordPress 7 brings, unless WP_AI_SUPPORT in wp-config.php says otherwise, and hides Settings > Connectors (where AI and other service keys are entered) from everyone but the Tuonetti allow-list when Client mode is on.', 'wpe-tuo' ),
	'min_wp'      => '7.0',
	'default_on'  => false,
	'settings'    => array(
		'ai_off'          => array(
			'type'    => 'bool',
			'default' => true,
			'label'   => __( 'AI features off', 'wpe-tuo' ),
			'help'    => __( 'WP_AI_SUPPORT in wp-config.php always wins over this box.', 'wpe-tuo' ),
		),
		'hide_connectors' => array(
			'type'    => 'bool',
			'default' => true,
			'label'   => __( 'Connectors screen for the Tuonetti allow-list only', 'wpe-tuo' ),
			'help'    => __( 'Takes effect with Client mode on; without it, administrators keep the screen.', 'wpe-tuo' ),
		),
	),
);
