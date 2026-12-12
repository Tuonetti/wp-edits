<?php
/**
 * Site health check: PHP errors shown to visitors.
 *
 * @package WP_Edits_By_Tuonetti
 */

declare(strict_types=1);

namespace Tuonetti\WPEdits\Modules\SiteHealth\Checks;

use Tuonetti\WPEdits\Modules\SiteHealth\Result;

/**
 * Critical when PHP prints errors into pages on a production site.
 */
final class PhpDisplayErrors extends Base {

	public function id(): string {
		return 'php_display_errors';
	}

	public function title(): string {
		return __( 'PHP errors on pages', 'wpe-tuo' );
	}

	public function run( array $env ): Result {
		$value = $this->php( $env )['display_errors'] ?? null;
		if ( ! is_string( $value ) ) {
			return $this->unknown();
		}
		$shown = in_array( strtolower( trim( $value ) ), array( '1', 'on', 'yes', 'true', 'stdout' ), true );
		if ( ! $shown ) {
			return $this->result( 'good', __( 'PHP errors are not shown on pages', 'wpe-tuo' ) );
		}
		if ( 'production' !== ( $env['env_type'] ?? 'production' ) ) {
			return $this->result( 'good', __( 'PHP errors are shown on pages, which is fine off production', 'wpe-tuo' ) );
		}
		return $this->result( 'critical', __( 'PHP errors are shown to visitors', 'wpe-tuo' ), __( 'Error messages can show file paths and other details to anyone, and break pages.', 'wpe-tuo' ) );
	}
}
