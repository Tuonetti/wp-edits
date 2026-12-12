<?php
/**
 * Site health check: OPcache.
 *
 * @package WP_Edits_By_Tuonetti
 */

declare(strict_types=1);

namespace Tuonetti\WPEdits\Modules\SiteHealth\Checks;

use Tuonetti\WPEdits\Modules\SiteHealth\Result;

/**
 * Recommended when PHP does not keep compiled code in memory.
 */
final class PhpOpcache extends Base {

	public function id(): string {
		return 'php_opcache';
	}

	public function title(): string {
		return __( 'PHP OPcache', 'wpe-tuo' );
	}

	public function run( array $env ): Result {
		$on = $this->php( $env )['opcache'] ?? null;
		if ( ! is_bool( $on ) ) {
			return $this->unknown();
		}
		return $on
			? $this->result( 'good', __( 'PHP OPcache is on', 'wpe-tuo' ) )
			: $this->result( 'recommended', __( 'PHP OPcache is off', 'wpe-tuo' ), __( 'Without OPcache, PHP compiles WordPress again on every request, which makes every page slower.', 'wpe-tuo' ) );
	}
}
