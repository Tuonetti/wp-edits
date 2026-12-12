<?php
/**
 * User privacy.
 *
 * @package WP_Edits_By_Tuonetti
 */

use Tuonetti\WPEdits\Modules\UserPrivacy\Nicenames;
use Tuonetti\WPEdits\Modules\UserPrivacy\Privacy;

return static function ( array $settings ): void {
	$archives = 'archives' === ( $settings['authors'] ?? 'archives' );
	// Priority 1: before WordPress's canonical redirect turns ?author=1 into /author/<name>/.
	add_action( 'template_redirect', $archives ? array( Privacy::class, 'block_archives' ) : array( Privacy::class, 'block_lookup' ), 1 );
	if ( $archives ) {
		add_filter( 'author_link', array( Privacy::class, 'author_link' ) );
	}
	if ( ! empty( $settings['users_rest'] ) ) {
		add_filter( 'rest_endpoints', array( Privacy::class, 'rest_endpoints' ) );
	}
	if ( ! empty( $settings['users_sitemap'] ) ) {
		add_filter( 'wp_sitemaps_add_provider', array( Privacy::class, 'sitemap_provider' ), 10, 2 );
		add_action( 'template_redirect', array( Privacy::class, 'missing_sitemap' ), 0 );
	}
	if ( ! empty( $settings['embed_author'] ) ) {
		add_filter( 'oembed_response_data', array( Privacy::class, 'embed_data' ) );
	}
	if ( is_admin() ) {
		add_action( 'admin_post_' . Nicenames::ACTION, array( Nicenames::class, 'fix' ) );
	}
};
