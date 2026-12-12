<?php
return array(
	'id'          => 'beta',
	'group'       => 'security',
	'title'       => __( 'Beta', 'wpe-tuo' ),
	'description' => __( 'Second fixture module.', 'wpe-tuo' ),
	'min_wp'      => '6.6',
	'default_on'  => true,
	'settings'    => array(
		'secret_key' => array( 'type' => 'text', 'default' => '', 'max_length' => 64, 'secret' => true, 'label' => 'Key' ),
		'z'          => array( 'type' => 'bool', 'default' => false, 'label' => 'Z' ),
	),
);
