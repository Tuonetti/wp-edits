<?php
/**
 * Additional security hardening options.
 *
 * @package WP_Edits_By_Tuonetti
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

wpe_register_feature([
	'id'          => 'security_hardening',
	'title'       => 'Security Hardening',
	'description' => 'Extra security measures beyond the defaults.',
	'default'     => false,
	'fields'      => [
		[
			'id'      => 'disable_file_editor',
			'label'   => 'Disable Theme & Plugin File Editor',
			'type'    => 'checkbox',
			'default' => 0,
			'help'    => 'Prevents editing PHP files via the WordPress admin. Equivalent to DISALLOW_FILE_EDIT in wp-config.php.',
		],
		[
			'id'      => 'disable_user_enum',
			'label'   => 'Disable User Enumeration',
			'type'    => 'checkbox',
			'default' => 0,
			'help'    => 'Blocks ?author=N links, the users sitemap, author details in embeds, and the REST users list for visitors who cannot edit posts. Author archive pages themselves stay.',
		],
		[
			'id'      => 'remove_version_feeds',
			'label'   => 'Remove WP Version from Feeds',
			'type'    => 'checkbox',
			'default' => 0,
			'help'    => 'Strips the WordPress version number from RSS/Atom feeds.',
		],
		[
			'id'      => 'disable_application_passwords',
			'label'   => 'Disable Application Passwords',
			'type'    => 'checkbox',
			'default' => 0,
			'help'    => 'Disables the Application Passwords feature (WP 5.6+) if you don\'t use it.',
		],
	],
	'callback' => function( $settings ) {

		if ( ! empty( $settings['disable_file_editor'] ) ) {
			if ( ! defined( 'DISALLOW_FILE_EDIT' ) ) {
				define( 'DISALLOW_FILE_EDIT', true );
			}
		}

		if ( ! empty( $settings['disable_user_enum'] ) ) {
			// ?author=N: priority 1, before core's canonical redirect turns
			// it into /author/<name>/ and so reveals the name.
			add_action( 'template_redirect', function() {
				if ( isset( $_GET['author'] ) && ! current_user_can( 'list_users' ) ) { // phpcs:ignore WordPress.Security.NonceVerification
					wp_safe_redirect( home_url( '/' ), 301 );
					exit;
				}
			}, 1 );

			// The users sitemap lists every author's archive address.
			add_filter( 'wp_sitemaps_add_provider', function( $provider, $name ) {
				return 'users' === $name ? false : $provider;
			}, 10, 2 );

			// Embeds of a post carry its author's name and archive address.
			add_filter( 'oembed_response_data', function( $data ) {
				unset( $data['author_name'], $data['author_url'] );
				return $data;
			} );

			// REST users list: only for people who can edit posts, so the
			// block editor's author picker keeps working.
			add_filter( 'rest_endpoints', function( $endpoints ) {
				if ( ! current_user_can( 'edit_posts' ) ) {
					unset( $endpoints['/wp/v2/users'] );
					unset( $endpoints['/wp/v2/users/(?P<id>[\d]+)'] );
				}
				return $endpoints;
			} );
		}

		if ( ! empty( $settings['remove_version_feeds'] ) ) {
			add_filter( 'the_generator', '__return_empty_string' );
		}

		if ( ! empty( $settings['disable_application_passwords'] ) ) {
			add_filter( 'wp_is_application_passwords_available', '__return_false' );
		}
	},
]);
