<?php
/**
 * Agent abilities.
 *
 * @package WP_Edits_By_Tuonetti
 */

return array(
	'id'          => 'agent_abilities',
	'group'       => 'admin',
	'title'       => __( 'Agent abilities', 'wpe-tuo' ),
	'description' => __( 'Registers WP-Edits actions with the WordPress Abilities API, so AI agents and tools such as Agent Connector can list modules, read and change settings, run the hosting checks and preview a database cleanup. Only those who may change WP-Edits can use them. Agents can never read or set a secret, change Client mode, Admin alerts or this module, or run a cleanup, and every change sends an Admin alert.', 'wpe-tuo' ),
	'min_wp'      => '6.9',
	'default_on'  => false,
	'settings'    => array(),
);
