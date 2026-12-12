<?php
/**
 * Site health check: uploads folder listing.
 *
 * @package WP_Edits_By_Tuonetti
 */

declare(strict_types=1);

namespace Tuonetti\WPEdits\Modules\SiteHealth\Checks;

use Tuonetti\WPEdits\Modules\SiteHealth\Result;

/**
 * Recommended when the server lists the files in wp-content/uploads.
 */
final class ExposureUploadsListing extends NetworkBase {

	public function id(): string {
		return 'exposure_uploads_listing';
	}

	public function title(): string {
		return __( 'Uploads folder listing', 'wpe-tuo' );
	}

	protected function assess( array $net, array $env ): Result {
		$listed = $net['uploads_listing'] ?? null;
		if ( ! is_bool( $listed ) ) {
			return $this->unknown();
		}
		return $listed
			? $this->result( 'recommended', __( 'The server lists every file in the uploads folder', 'wpe-tuo' ), __( 'Anyone can browse every uploaded file, including ones not linked anywhere.', 'wpe-tuo' ) )
			: $this->result( 'good', __( 'The uploads folder is not listed', 'wpe-tuo' ) );
	}
}
