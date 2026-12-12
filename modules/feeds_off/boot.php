<?php
/**
 * Feeds off.
 *
 * @package WP_Edits_By_Tuonetti
 */

use Tuonetti\WPEdits\Modules\FeedsOff\Feeds;

return static function ( array $settings ): void {
	Feeds::$redirect = 'redirect' === ( $settings['mode'] ?? 'not_found' );
	remove_action( 'wp_head', 'feed_links', 2 );
	remove_action( 'wp_head', 'feed_links_extra', 3 );
	// Before redirect_canonical (10) and before the template loader runs the feed.
	add_action( 'template_redirect', array( Feeds::class, 'template_redirect' ), 1 );
};
