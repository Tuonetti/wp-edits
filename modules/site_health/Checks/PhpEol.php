<?php
/**
 * Site health check: PHP version against its end of life.
 *
 * @package WP_Edits_By_Tuonetti
 */

declare(strict_types=1);

namespace Tuonetti\WPEdits\Modules\SiteHealth\Checks;

use Tuonetti\WPEdits\Modules\SiteHealth\Result;

/**
 * Critical past end of life, recommended with under 183 days (six months) left.
 */
final class PhpEol extends Base {

	public function id(): string {
		return 'php_eol';
	}

	public function title(): string {
		return __( 'PHP version support', 'wpe-tuo' );
	}

	public function run( array $env ): Result {
		$php = $this->php( $env );
		if ( null === $php || ! is_string( $php['version'] ?? null ) || 1 !== preg_match( '/^(\d+)\.(\d+)/', $php['version'], $parts ) ) {
			return $this->unknown();
		}
		$branch = $parts[1] . '.' . $parts[2];
		$table  = self::table( 'php-eol' );
		$now    = is_int( $env['now'] ?? null ) ? $env['now'] : time();
		if ( ! isset( $table[ $branch ] ) ) {
			$oldest = (string) array_key_first( $table );
			if ( version_compare( $branch, $oldest, '<' ) ) {
				/* translators: %s: PHP version, e.g. 8.1. */
				return $this->result( 'critical', sprintf( __( 'PHP %s no longer gets security updates', 'wpe-tuo' ), $branch ) );
			}
			/* translators: %s: PHP version. */
			return $this->result( 'good', sprintf( __( 'PHP %s is newer than every version WP-Edits knows, so it is supported', 'wpe-tuo' ), $branch ) );
		}
		$end  = (string) $table[ $branch ];
		$days = self::days_left( $end, $now );
		if ( $days < 0 ) {
			/* translators: 1: PHP version, 2: date. */
			return $this->result( 'critical', sprintf( __( 'PHP %1$s stopped getting security updates on %2$s', 'wpe-tuo' ), $branch, $end ) );
		}
		/* translators: 1: PHP version, 2: date. */
		$label = sprintf( __( 'PHP %1$s gets security updates until %2$s', 'wpe-tuo' ), $branch, $end );
		return $this->result( $days < 183 ? 'recommended' : 'good', $label );
	}
}
