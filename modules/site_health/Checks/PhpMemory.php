<?php
/**
 * Site health check: PHP memory limit.
 *
 * @package WP_Edits_By_Tuonetti
 */

declare(strict_types=1);

namespace Tuonetti\WPEdits\Modules\SiteHealth\Checks;

use Tuonetti\WPEdits\Modules\SiteHealth\Result;

/**
 * The limit front-end requests get: critical under 128 MB, recommended under 256 MB.
 */
final class PhpMemory extends Base {

	public function id(): string {
		return 'php_memory';
	}

	public function title(): string {
		return __( 'PHP memory limit', 'wpe-tuo' );
	}

	public function run( array $env ): Result {
		$bytes = self::bytes( $this->php( $env )['memory_limit'] ?? null );
		if ( null === $bytes ) {
			return $this->unknown();
		}
		if ( $bytes < 0 ) {
			return $this->result( 'good', __( 'PHP has no memory limit', 'wpe-tuo' ) );
		}
		/* translators: %s: size, e.g. "128 MB". */
		$label = sprintf( __( 'PHP memory limit is %s', 'wpe-tuo' ), self::mb( $bytes ) );
		if ( $bytes < 128 * MB_IN_BYTES ) {
			return $this->result( 'critical', $label, __( 'Under 128 MB, larger pages, imports and image edits run out of memory.', 'wpe-tuo' ) );
		}
		return $this->result( $bytes < 256 * MB_IN_BYTES ? 'recommended' : 'good', $label );
	}
}
