<?php
/**
 * Feeds off: close the RSS and Atom feeds.
 *
 * @package WP_Edits_By_Tuonetti
 */

return array(
	'id'          => 'feeds_off',
	'group'       => 'speed',
	'title'       => __( 'Feeds off', 'wpe-tuo' ),
	'description' => __( 'Closes the RSS and Atom feeds of posts and comments, for sites that do not publish news. The feed links leave the page head too.', 'wpe-tuo' ),
	'min_wp'      => '6.6',
	'default_on'  => false,
	'settings'    => array(
		'mode' => array(
			'type'          => 'enum',
			'default'       => 'not_found',
			'choices'       => array( 'not_found', 'redirect' ),
			'choice_labels' => array(
				'not_found' => __( 'Answer "not found"', 'wpe-tuo' ),
				'redirect'  => __( 'Send to the front page', 'wpe-tuo' ),
			),
			'label'         => __( 'Feed addresses', 'wpe-tuo' ),
		),
	),
);
