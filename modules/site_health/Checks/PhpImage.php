<?php
/**
 * Site health check: image formats.
 *
 * @package WP_Edits_By_Tuonetti
 */

declare(strict_types=1);

namespace Tuonetti\WPEdits\Modules\SiteHealth\Checks;

use Tuonetti\WPEdits\Modules\SiteHealth\Result;

/**
 * Recommended when the image library cannot make WebP images.
 */
final class PhpImage extends Base {

	public function id(): string {
		return 'php_image';
	}

	public function title(): string {
		return __( 'WebP and AVIF images', 'wpe-tuo' );
	}

	public function run( array $env ): Result {
		$php  = $this->php( $env );
		$webp = $php['webp'] ?? null;
		if ( ! is_bool( $webp ) ) {
			return $this->unknown();
		}
		if ( ! $webp ) {
			return $this->result( 'recommended', __( 'The image library cannot make WebP images', 'wpe-tuo' ), __( 'WebP images are about a third smaller than JPEG at the same quality.', 'wpe-tuo' ) );
		}
		return true === ( $php['avif'] ?? null )
			? $this->result( 'good', __( 'The image library makes WebP and AVIF images', 'wpe-tuo' ) )
			: $this->result( 'good', __( 'The image library makes WebP images (AVIF not available)', 'wpe-tuo' ) );
	}
}
