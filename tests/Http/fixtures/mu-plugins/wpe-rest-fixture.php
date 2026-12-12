<?php
/**
 * Test site only (never shipped): a REST namespace no map entry knows, for
 * the REST API access tests.
 */

add_action(
	'rest_api_init',
	static function (): void {
		register_rest_route(
			'blocked-ns/v1',
			'/x',
			array(
				'methods'             => array( 'GET', 'POST' ),
				'callback'            => static fn() => array( 'ok' => true ),
				'permission_callback' => '__return_true',
				'allow_batch'         => array( 'v1' => true ),
			)
		);
	}
);
