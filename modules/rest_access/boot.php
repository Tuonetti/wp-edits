<?php
/**
 * REST API access.
 *
 * @package WP_Edits_By_Tuonetti
 */

use Tuonetti\WPEdits\Modules\RestAccess\Discovery;
use Tuonetti\WPEdits\Modules\RestAccess\Gate;

return static function ( array $settings ): void {
	$mode = (string) ( $settings['mode'] ?? 'allowlist' );
	if ( 'allowlist' === $mode ) {
		add_filter(
			'rest_request_before_callbacks',
			static function ( $response, $handler, $request ) use ( $settings ) {
				return Gate::decide( $response, $handler, $request, $settings );
			},
			1,
			3
		);
	} else {
		add_filter(
			'rest_authentication_errors',
			static function ( $result ) use ( $mode ) {
				return Gate::legacy( $result, $mode );
			},
			99
		);
	}
	add_action( Discovery::EVENT, array( Discovery::class, 'run' ) );
	if ( is_admin() ) {
		add_action( 'admin_post_' . Discovery::ACTION, array( Discovery::class, 'decide' ) );
		add_action( 'activated_plugin', array( Discovery::class, 'soon' ) );
		add_action( 'admin_init', array( Discovery::class, 'install' ) );
		if ( 'allowlist' === $mode ) {
			add_action( 'admin_notices', array( Discovery::class, 'notice' ) );
		}
	}
};
