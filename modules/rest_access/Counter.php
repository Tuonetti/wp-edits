<?php
/**
 * Counts refused visitor calls per namespace and day.
 *
 * @package WP_Edits_By_Tuonetti
 */

declare(strict_types=1);

namespace Tuonetti\WPEdits\Modules\RestAccess;

/**
 * Counts, not a log: one write per request at shutdown, seven days kept,
 * and nothing written once a namespace reaches the day's cap, so a flood
 * of refused calls costs no database writes.
 */
final class Counter {

	/** Option: [Y-m-d][namespace] => count. Not autoloaded. */
	public const OPTION = 'wpe_tuo_rest_counts';

	/** Highest count per namespace per day. */
	public const CAP = 10000;

	/** Days kept, today included. */
	private const DAYS = 7;

	/** @var array<string, int> Calls refused in this request. */
	private static array $buffer = array();

	/**
	 * Note one refused call.
	 *
	 * @param string $ns Namespace.
	 */
	public static function hit( string $ns ): void {
		if ( false === has_action( 'shutdown', array( self::class, 'flush' ) ) ) {
			add_action( 'shutdown', array( self::class, 'flush' ) );
		}
		self::$buffer[ $ns ] = ( self::$buffer[ $ns ] ?? 0 ) + 1;
	}

	/**
	 * Write this request's counts.
	 */
	public static function flush(): void {
		if ( array() === self::$buffer ) {
			return;
		}
		$buffer       = self::$buffer;
		self::$buffer = array();
		$today        = wp_date( 'Y-m-d' );
		$counts       = get_option( self::OPTION );
		$counts       = is_array( $counts ) ? $counts : array();
		$day          = isset( $counts[ $today ] ) && is_array( $counts[ $today ] ) ? $counts[ $today ] : array();
		$changed      = false;
		foreach ( $buffer as $ns => $n ) {
			$before = (int) ( $day[ $ns ] ?? 0 );
			$after  = min( self::CAP, $before + $n );
			if ( $after !== $before ) {
				$day[ $ns ] = $after;
				$changed    = true;
			}
		}
		$oldest = wp_date( 'Y-m-d', time() - ( self::DAYS - 1 ) * DAY_IN_SECONDS );
		foreach ( array_keys( $counts ) as $date ) {
			if ( (string) $date < $oldest ) {
				unset( $counts[ $date ] );
				$changed = true;
			}
		}
		if ( ! $changed ) {
			return;
		}
		$counts[ $today ] = $day;
		update_option( self::OPTION, $counts, false );
	}

	/**
	 * Today's and the week's counts, busiest first.
	 *
	 * @return array<string, array{today: int, week: int}>
	 */
	public static function summary(): array {
		$counts = get_option( self::OPTION );
		$today  = wp_date( 'Y-m-d' );
		$out    = array();
		foreach ( is_array( $counts ) ? $counts : array() as $date => $day ) {
			foreach ( is_array( $day ) ? $day : array() as $ns => $n ) {
				$out[ (string) $ns ]['today'] = ( $out[ (string) $ns ]['today'] ?? 0 ) + ( $today === $date ? (int) $n : 0 );
				$out[ (string) $ns ]['week']  = ( $out[ (string) $ns ]['week'] ?? 0 ) + (int) $n;
			}
		}
		uasort( $out, static fn( array $a, array $b ): int => $b['week'] <=> $a['week'] );
		return $out;
	}
}
