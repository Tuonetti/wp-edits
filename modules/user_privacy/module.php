<?php
/**
 * User privacy: account names stay private.
 *
 * @package WP_Edits_By_Tuonetti
 */

return array(
	'id'          => 'user_privacy',
	'group'       => 'security',
	'title'       => __( 'User privacy', 'wpe-tuo' ),
	'description' => __( 'Keeps visitors from finding out the names people log in with: author lookups, author archives, the users REST route, the users sitemap and author details in embeds. Accounts whose public address name is their login name are listed below with a one-click fix.', 'wpe-tuo' ),
	'min_wp'      => '6.6',
	'default_on'  => false,
	'settings'    => array(
		'authors'       => array(
			'type'          => 'enum',
			'default'       => 'archives',
			'choices'       => array( 'lookup', 'archives' ),
			'choice_labels' => array(
				'lookup'   => __( 'Block ?author= lookups only', 'wpe-tuo' ),
				'archives' => __( 'Block lookups and author archives', 'wpe-tuo' ),
			),
			'label'         => __( 'Author pages for visitors', 'wpe-tuo' ),
			'help'          => __( 'Both answer "not found". Keep author archives only if the site uses them, for example on a blog with several writers.', 'wpe-tuo' ),
		),
		'users_rest'    => array(
			'type'    => 'bool',
			'default' => true,
			'label'   => __( 'Hide the users REST route from visitors', 'wpe-tuo' ),
			'help'    => __( 'People who can edit posts still get it, so the editor\'s author picker keeps working.', 'wpe-tuo' ),
		),
		'users_sitemap' => array(
			'type'    => 'bool',
			'default' => true,
			'label'   => __( 'Remove the users sitemap', 'wpe-tuo' ),
		),
		'embed_author'  => array(
			'type'    => 'bool',
			'default' => true,
			'label'   => __( 'Remove author details from embeds', 'wpe-tuo' ),
			'help'    => __( 'When another site embeds a post, it no longer gets the author\'s name and address.', 'wpe-tuo' ),
		),
	),
	'info'        => 'Tuonetti\WPEdits\Modules\UserPrivacy\Nicenames::info',
);
