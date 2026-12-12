<?php
/**
 * Site health check: recommended PHP extensions.
 *
 * @package WP_Edits_By_Tuonetti
 */

declare(strict_types=1);

namespace Tuonetti\WPEdits\Modules\SiteHealth\Checks;

use Tuonetti\WPEdits\Modules\SiteHealth\Result;

/**
 * Recommended when intl, sodium, zip or exif is missing.
 */
final class PhpExtensions extends Base {

	public function id(): string {
		return 'php_extensions';
	}

	public function title(): string {
		return __( 'Recommended PHP extensions', 'wpe-tuo' );
	}

	public function run( array $env ): Result {
		$missing = $this->php( $env )['missing_extensions'] ?? null;
		if ( ! is_array( $missing ) ) {
			return $this->unknown();
		}
		if ( array() === $missing ) {
			return $this->result( 'good', __( 'The recommended PHP extensions are installed', 'wpe-tuo' ) );
		}
		/* translators: %s: extension names, e.g. "intl, zip". */
		return $this->result( 'recommended', sprintf( __( 'PHP extensions missing: %s', 'wpe-tuo' ), implode( ', ', array_map( 'strval', $missing ) ) ) );
	}
}
