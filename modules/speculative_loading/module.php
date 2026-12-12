<?php
/**
 * Speculative loading: how eagerly browsers load the next page in advance.
 *
 * @package WP_Edits_By_Tuonetti
 */

return array(
	'id'          => 'speculative_loading',
	'group'       => 'speed',
	'title'       => __( 'Speculative loading', 'wpe-tuo' ),
	'description' => __( 'Lets browsers load the page a visitor is about to open, so it appears at once. WordPress does this for logged-out visitors; this sets how eagerly, or turns it off.', 'wpe-tuo' ),
	'min_wp'      => '6.8',
	'default_on'  => false,
	'settings'    => array(
		'mode'    => array(
			'type'          => 'enum',
			'default'       => 'prerender_moderate',
			'choices'       => array( 'default', 'off', 'prerender_moderate' ),
			'choice_labels' => array(
				'default'            => __( 'WordPress default', 'wpe-tuo' ),
				'off'                => __( 'Off', 'wpe-tuo' ),
				'prerender_moderate' => __( 'Prerender when a visitor points at a link', 'wpe-tuo' ),
			),
			'label'         => __( 'Mode', 'wpe-tuo' ),
			'help'          => __( 'Prerendering makes pages appear instantly but uses more server time. Logged-in users never get it.', 'wpe-tuo' ),
		),
		'exclude' => array(
			'type'    => 'strings',
			'default' => array(),
			'pattern' => '#^/#',
			'label'   => __( 'Paths never loaded in advance', 'wpe-tuo' ),
			'help'    => __( 'One per line, starting with /. A * matches anything, like /cart/* or /shop/checkout/*. Pages that change something when opened belong here.', 'wpe-tuo' ),
		),
	),
);
