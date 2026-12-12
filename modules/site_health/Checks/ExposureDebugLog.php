<?php
/**
 * Site health check: public debug.log.
 *
 * @package WP_Edits_By_Tuonetti
 */

declare(strict_types=1);

namespace Tuonetti\WPEdits\Modules\SiteHealth\Checks;

use Tuonetti\WPEdits\Modules\SiteHealth\Result;

/**
 * Critical when wp-content/debug.log can be downloaded.
 */
final class ExposureDebugLog extends NetworkBase {

	public function id(): string {
		return 'exposure_debug_log';
	}

	public function title(): string {
		return __( 'Public debug log', 'wpe-tuo' );
	}

	protected function assess( array $net, array $env ): Result {
		$public = $net['debug_log'] ?? null;
		if ( ! is_bool( $public ) ) {
			return $this->unknown();
		}
		return $public
			? $this->result( 'critical', __( 'Anyone can download wp-content/debug.log', 'wpe-tuo' ), __( 'The log shows file paths, plugin errors and sometimes personal data.', 'wpe-tuo' ) )
			: $this->result( 'good', __( 'The debug log is not public', 'wpe-tuo' ) );
	}
}
