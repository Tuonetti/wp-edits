<?php
/**
 * Site health: shared helpers for checks.
 *
 * @package WP_Edits_By_Tuonetti
 */

declare(strict_types=1);

namespace Tuonetti\WPEdits\Modules\SiteHealth\Checks;

use Tuonetti\WPEdits\Modules\SiteHealth\Check;
use Tuonetti\WPEdits\Modules\SiteHealth\Result;

/**
 * Builds results for the check's own id.
 */
abstract class Base implements Check {

	/**
	 * Local checks by default.
	 */
	public function network(): bool {
		return false;
	}

	/**
	 * @param string $status      Status.
	 * @param string $label       Label.
	 * @param string $description Details.
	 */
	protected function result( string $status, string $label, string $description = '' ): Result {
		return new Result( $this->id(), $status, $label, $description );
	}

	/**
	 * A result for facts that could not be read.
	 *
	 * @param string $why Why, shown as the description.
	 */
	protected function unknown( string $why = '' ): Result {
		return $this->result(
			'unknown',
			/* translators: %s: what is checked, e.g. "PHP memory limit". */
			sprintf( __( 'Not checked: %s', 'wpe-tuo' ), $this->title() ),
			'' === $why ? __( 'The facts this check needs were not available.', 'wpe-tuo' ) : $why
		);
	}

	/**
	 * PHP facts a web request saw, or null.
	 *
	 * @param array<string, mixed> $env Facts.
	 * @return array<string, mixed>|null
	 */
	protected function php( array $env ): ?array {
		return isset( $env['php'] ) && is_array( $env['php'] ) ? $env['php'] : null;
	}

	/**
	 * A shipped data table from src/data.
	 *
	 * @param string $name File name without .php.
	 * @return array<string, mixed>
	 */
	protected static function table( string $name ): array {
		$table = require dirname( __DIR__, 3 ) . '/src/data/' . $name . '.php';
		return is_array( $table ) ? $table : array();
	}

	/**
	 * Bytes from a php.ini size such as "256M"; -1 means no limit.
	 *
	 * @param mixed $value Ini value.
	 */
	protected static function bytes( mixed $value ): ?int {
		if ( is_int( $value ) ) {
			return $value;
		}
		if ( ! is_string( $value ) || 1 !== preg_match( '/^\s*-?\d+\s*[kmg]?\s*$/i', $value ) ) {
			return null;
		}
		return (int) wp_convert_hr_to_bytes( trim( $value ) );
	}

	/**
	 * Megabytes for people, e.g. "128 MB".
	 *
	 * @param int $bytes Bytes.
	 */
	protected static function mb( int $bytes ): string {
		/* translators: %s: size in megabytes. */
		return sprintf( __( '%s MB', 'wpe-tuo' ), number_format_i18n( $bytes / MB_IN_BYTES, $bytes % MB_IN_BYTES ? 1 : 0 ) );
	}

	/**
	 * Whole days from $now until the end of the day $date (Y-m-d, UTC); negative once it has passed.
	 *
	 * @param string $date End date.
	 * @param int    $now  Timestamp.
	 */
	protected static function days_left( string $date, int $now ): int {
		$end   = (int) strtotime( $date . ' 00:00:00 UTC' );
		$today = (int) strtotime( gmdate( 'Y-m-d', $now ) . ' 00:00:00 UTC' );
		return intdiv( $end - $today, DAY_IN_SECONDS );
	}
}
