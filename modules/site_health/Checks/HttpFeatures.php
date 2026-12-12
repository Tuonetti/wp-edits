<?php
/**
 * Site health check: HTTP features.
 *
 * @package WP_Edits_By_Tuonetti
 */

declare(strict_types=1);

namespace Tuonetti\WPEdits\Modules\SiteHealth\Checks;

use Tuonetti\WPEdits\Modules\SiteHealth\Result;

/**
 * Recommended when HTTP/2 or 3, compression or a cache lifetime of at least
 * seven days on CSS and JavaScript is missing. A part that could not be read is left out.
 */
final class HttpFeatures extends NetworkBase {

	public const ASSET_MIN = 7 * DAY_IN_SECONDS;

	public function id(): string {
		return 'http_features';
	}

	public function title(): string {
		return __( 'HTTP/2, compression and browser caching', 'wpe-tuo' );
	}

	protected function assess( array $net, array $env ): Result {
		$version     = $net['http_version'] ?? null;
		$compression = $net['compression'] ?? null;
		$cache       = $net['asset_cache'] ?? null;
		if ( ! is_string( $version ) && ! is_bool( $compression ) && ! is_int( $cache ) ) {
			return $this->unknown();
		}
		$missing = array();
		if ( is_string( $version ) && ! in_array( $version, array( '2', '3' ), true ) ) {
			$missing[] = __( 'HTTP/2', 'wpe-tuo' );
		}
		if ( false === $compression ) {
			$missing[] = __( 'compression', 'wpe-tuo' );
		}
		if ( is_int( $cache ) && $cache < self::ASSET_MIN ) {
			$missing[] = __( 'a long browser cache for CSS and JavaScript', 'wpe-tuo' );
		}
		if ( array() !== $missing ) {
			/* translators: %s: list of missing features. */
			return $this->result( 'recommended', sprintf( __( 'Missing: %s', 'wpe-tuo' ), implode( ', ', $missing ) ) );
		}
		return $this->result( 'good', __( 'The server uses HTTP/2 or newer, compression and browser caching', 'wpe-tuo' ) );
	}
}
