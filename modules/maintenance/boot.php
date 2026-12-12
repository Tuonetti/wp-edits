<?php
/**
 * Maintenance and coming soon.
 *
 * @package WP_Edits_By_Tuonetti
 */

use Tuonetti\WPEdits\Modules\Maintenance\Gate;

return static function ( array $settings ): void {
	unset( $settings );
	// Priority 0: before canonical redirects, sitemaps and feeds.
	add_action( 'template_redirect', array( Gate::class, 'template_redirect' ), 0 );
	add_filter( 'rest_pre_dispatch', array( Gate::class, 'rest' ), 0, 3 );
};
