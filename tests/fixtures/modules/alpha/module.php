<?php
return array(
	'id'          => 'alpha',
	'group'       => 'speed',
	'title'       => __( 'Alpha', 'wpe-tuo' ),
	'description' => __( 'Fixture module for loader tests.', 'wpe-tuo' ),
	'min_wp'      => '6.6',
	'default_on'  => false,
	'settings'    => array(
		'x' => array( 'type' => 'int', 'default' => 1, 'min' => 0, 'max' => 9, 'label' => 'X' ),
		'y' => array( 'type' => 'int', 'default' => 3, 'min' => 0, 'max' => 9, 'label' => 'Y' ),
	),
);
