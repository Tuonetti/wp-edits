<?php
/**
 * Site health check: scheduled tasks.
 *
 * @package WP_Edits_By_Tuonetti
 */

declare(strict_types=1);

namespace Tuonetti\WPEdits\Modules\SiteHealth\Checks;

use Tuonetti\WPEdits\Modules\SiteHealth\Result;

/**
 * Recommended when WordPress's scheduled tasks run only on visits, or are over an hour late.
 */
final class Cron extends Base {

	public function id(): string {
		return 'cron';
	}

	public function title(): string {
		return __( 'Scheduled tasks', 'wpe-tuo' );
	}

	public function run( array $env ): Result {
		$cron = $env['cron'] ?? null;
		if ( ! is_array( $cron ) || ! is_bool( $cron['visitor'] ?? null ) || ! is_int( $cron['overdue'] ?? null ) ) {
			return $this->unknown();
		}
		if ( $cron['overdue'] > HOUR_IN_SECONDS ) {
			return $this->result(
				'recommended',
				/* translators: %s: time, e.g. "3 hours". */
				sprintf( __( 'Scheduled tasks are %s late', 'wpe-tuo' ), human_time_diff( 0, $cron['overdue'] ) ),
				$cron['visitor'] ? __( 'They run only when someone visits the site.', 'wpe-tuo' ) : __( 'WordPress\'s own trigger is turned off, and the server\'s cron job does not seem to run.', 'wpe-tuo' )
			);
		}
		if ( $cron['visitor'] ) {
			return $this->result( 'recommended', __( 'Scheduled tasks run only when someone visits the site', 'wpe-tuo' ), __( 'Backups, emails and updates can be late on quiet sites, and a visitor waits while they start.', 'wpe-tuo' ) );
		}
		return $this->result( 'good', __( 'Scheduled tasks run from a server cron job', 'wpe-tuo' ) );
	}
}
