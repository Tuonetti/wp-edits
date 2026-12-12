<?php
return array(
	'id'          => 'gamma',
	'group'       => 'content',
	'title'       => __( 'Gamma', 'wpe-tuo' ),
	'description' => __( 'Fixture module with every kind of setting and a risk.', 'wpe-tuo' ),
	'min_wp'      => '6.6',
	'default_on'  => false,
	'risk'        => 'Fixture risk text.',
	'install'     => 'Tuonetti\WPEdits\Tests\Fixtures\GammaHooks::install',
	'uninstall'   => 'Tuonetti\WPEdits\Tests\Fixtures\GammaHooks::uninstall',
	'normalize'   => 'Tuonetti\WPEdits\Tests\Fixtures\GammaHooks::normalize',
	'settings'    => array(
		'count'    => array( 'type' => 'int', 'default' => 60, 'min' => 15, 'max' => 300, 'label' => 'Count' ),
		'place'    => array( 'type' => 'enum', 'default' => 'here', 'choices' => array( 'here', 'there' ), 'choice_labels' => array( 'there' => 'Over there' ), 'label' => 'Place' ),
		'link'     => array( 'type' => 'url', 'default' => '', 'label' => 'Link' ),
		'paths'    => array( 'type' => 'strings', 'default' => array(), 'pattern' => '#^/#', 'label' => 'Paths' ),
		'who'      => array( 'type' => 'roles', 'default' => array( 'administrator' ), 'label' => 'Who' ),
		'snippet'  => array( 'type' => 'code', 'default' => '', 'max_length' => 65536, 'label' => 'Snippet' ),
		'hook_url' => array( 'type' => 'url', 'default' => '', 'secret' => true, 'label' => 'Hook URL' ),
		'kinds'    => array( 'type' => 'strings', 'default' => array( 'ant' ), 'choices' => array( 'ant', 'bee' ), 'choice_labels' => array( 'bee' => 'Bumble bee' ), 'label' => 'Kinds' ),
	),
);
