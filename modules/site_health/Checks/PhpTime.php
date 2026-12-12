<?php
/**
 * Site health check: PHP time limit.
 *
 * @package WP_Edits_By_Tuonetti
 */

declare(strict_types=1);

namespace Tuonetti\WPEdits\Modules\SiteHealth\Checks;

use Tuonetti\WPEdits\Modules\SiteHealth\Result;

/**
 * Recommended above 0 and under 30 seconds; 30 s is Plesk's usual value.
 */
final class PhpTime extends Base {

	public function id(): string {
		return 'php_time';
	}

	public function title(): string {
		return __( 'PHP time limit', 'wpe-tuo' );
	}

	public function run( array $env ): Result {
		$seconds = $this->php( $env )['max_execution_time'] ?? null;
		if ( ! is_int( $seconds ) ) {
			return $this->unknown();
		}
		if ( $seconds <= 0 ) {
			return $this->result( 'good', __( 'PHP has no time limit', 'wpe-tuo' ) );
		}
		/* translators: %d: seconds. */
		$label = sprintf( _n( 'PHP time limit is %d second', 'PHP time limit is %d seconds', $seconds, 'wpe-tuo' ), $seconds );
		return $this->result( $seconds < 30 ? 'recommended' : 'good', $label );
	}
}
