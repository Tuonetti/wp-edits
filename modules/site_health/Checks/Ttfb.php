<?php
/**
 * Site health check: time to first byte.
 *
 * @package WP_Edits_By_Tuonetti
 */

declare(strict_types=1);

namespace Tuonetti\WPEdits\Modules\SiteHealth\Checks;

use Tuonetti\WPEdits\Modules\SiteHealth\Result;

/**
 * The home page without its page cache, median of three requests: recommended
 * over 600 ms, critical over 1.5 s. The cached time is shown for comparison.
 */
final class Ttfb extends NetworkBase {

	public function id(): string {
		return 'ttfb';
	}

	public function title(): string {
		return __( 'Server response time', 'wpe-tuo' );
	}

	protected function assess( array $net, array $env ): Result {
		$fresh = $net['ttfb_fresh'] ?? null;
		if ( ! is_int( $fresh ) ) {
			return $this->unknown( __( 'The home page did not answer normally, so its speed was not measured.', 'wpe-tuo' ) );
		}
		/* translators: %d: milliseconds. */
		$label  = sprintf( __( 'The home page takes %d ms to answer without its cache', 'wpe-tuo' ), $fresh );
		$cached = $net['ttfb_cached'] ?? null;
		/* translators: %d: milliseconds. */
		$detail = is_int( $cached ) ? sprintf( __( 'Median of three requests. As visitors usually get it, with any page cache: %d ms.', 'wpe-tuo' ), $cached ) : '';
		if ( $fresh > 1500 ) {
			return $this->result( 'critical', $label, $detail );
		}
		return $this->result( $fresh > 600 ? 'recommended' : 'good', $label, $detail );
	}
}
