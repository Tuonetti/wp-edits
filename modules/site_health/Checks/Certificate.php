<?php
/**
 * Site health check: HTTPS certificate.
 *
 * @package WP_Edits_By_Tuonetti
 */

declare(strict_types=1);

namespace Tuonetti\WPEdits\Modules\SiteHealth\Checks;

use Tuonetti\WPEdits\Modules\SiteHealth\Result;

/**
 * The certificate visitors get: critical once expired, recommended under 14 days left.
 */
final class Certificate extends NetworkBase {

	public function id(): string {
		return 'certificate';
	}

	public function title(): string {
		return __( 'HTTPS certificate', 'wpe-tuo' );
	}

	protected function assess( array $net, array $env ): Result {
		if ( true !== ( $env['https'] ?? null ) ) {
			return $this->unknown( __( 'The site address does not use HTTPS. WordPress\'s own HTTPS check covers that.', 'wpe-tuo' ) );
		}
		$expires = $net['cert_expires'] ?? null;
		if ( ! is_int( $expires ) ) {
			return $this->unknown( __( 'The certificate could not be read.', 'wpe-tuo' ) );
		}
		$now  = is_int( $env['now'] ?? null ) ? $env['now'] : time();
		$left = $expires - $now;
		$date = gmdate( 'Y-m-d', $expires );
		if ( $left < 0 ) {
			/* translators: %s: date. */
			return $this->result( 'critical', sprintf( __( 'The HTTPS certificate expired on %s', 'wpe-tuo' ), $date ), __( 'Browsers warn visitors away from the site.', 'wpe-tuo' ) );
		}
		/* translators: %s: date. */
		$label = sprintf( __( 'The HTTPS certificate is valid until %s', 'wpe-tuo' ), $date );
		return $this->result( $left < 14 * DAY_IN_SECONDS ? 'recommended' : 'good', $label );
	}
}
