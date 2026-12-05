<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Restrict REST API access by role.
 */
wpe_register_feature([
	'id'          => 'restrict_rest_api',
	'title'       => 'Restrict REST API',
	'description' => 'Control who can access the WordPress REST API.',
	'default'     => false,
	'fields'      => [
		[
			'id'      => 'mode',
			'label'   => 'Restriction Mode',
			'type'    => 'select',
			'default' => 'disabled',
			'options' => [
				'disabled'   => 'Do not restrict (default)',
				'admins'     => 'Admins only',
				'logged_in'  => 'All logged-in users',
			],
			'help'    => 'Choose who should be allowed to use the REST API. "Admins only" also blocks the block editor for editors and authors. Forms and shops that use the REST API (for example contact forms or WooCommerce blocks) stop working for visitors in both modes.',
		],
	],
	'callback'    => function( $settings ) {
		$mode = $settings['mode'] ?? 'disabled';

		if ( $mode === 'disabled' ) {
			return; // no restrictions
		}

		add_filter( 'rest_authentication_errors', function( $result ) use ( $mode ) {
			if ( ! empty( $result ) ) {
				return $result;
			}

			if ( $mode === 'admins' ) {
				if ( current_user_can( 'manage_options' ) ) {
					return $result; // admin allowed
				}
				return new WP_Error(
					'rest_forbidden',
					__( 'REST API restricted to administrators.', 'wpe-tuo' ),
					[ 'status' => 403 ]
				);
			}

			if ( $mode === 'logged_in' ) {
				if ( is_user_logged_in() ) {
					return $result; // any logged-in user allowed
				}
				return new WP_Error(
					'rest_forbidden',
					__( 'REST API restricted to logged-in users.', 'wpe-tuo' ),
					[ 'status' => 401 ]
				);
			}

			return $result;
		}, 99 );
	},
]);
