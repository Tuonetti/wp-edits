<?php
/**
 * Security headers.
 *
 * @package WP_Edits_By_Tuonetti
 */

use Tuonetti\WPEdits\Environment;
use Tuonetti\WPEdits\Modules\SecurityHeaders\CspCollector;
use Tuonetti\WPEdits\Modules\SecurityHeaders\Headers;

return static function ( array $settings ): void {
	// The daily host check says which headers the server or CDN already sends.
	Environment::schedule();
	add_action( 'send_headers', static fn() => Headers::send( $settings ) );
	add_action( 'login_init', static fn() => Headers::send( $settings ) );
	if ( 'off' !== ( $settings['csp'] ?? 'off' ) ) {
		add_action( 'rest_api_init', array( CspCollector::class, 'register' ) );
	}
};
