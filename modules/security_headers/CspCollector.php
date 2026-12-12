<?php
/**
 * Security headers: the CSP report collector.
 *
 * @package WP_Edits_By_Tuonetti
 */

declare(strict_types=1);

namespace Tuonetti\WPEdits\Modules\SecurityHeaders;

use Tuonetti\WPEdits\RealIp;

/**
 * Receives browsers' CSP violation reports and keeps only counts per directive and blocked host.
 */
final class CspCollector {

	/** Counts: "directive|blocked-host" => number, not autoloaded. */
	public const OPTION = 'wpe_tuo_csp_reports';

	/** Most distinct keys kept; reports for new keys beyond this are dropped. */
	public const MAX_KEYS = 200;

	/** Largest report body read, in bytes. */
	public const MAX_BODY = 8192;

	/** Reports accepted from one address in a minute. */
	public const PER_MINUTE = 30;

	/** Reports accepted from all addresses together in a minute, so many addresses can't flood the database. */
	private const ALL_PER_MINUTE = 300;

	/** Most violations read from one Reporting API batch. */
	private const PER_REQUEST = 10;

	/**
	 * rest_api_init: the route, while CSP is on.
	 */
	public static function register(): void {
		register_rest_route(
			Headers::REST_NAMESPACE,
			Headers::REST_ROUTE,
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'receive' ),
				'permission_callback' => '__return_true', // Browsers send reports without signing in.
			)
		);
	}

	/**
	 * Take one report: 413 when too large, 429 over the rate limit, 400 when not JSON, else 204.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public static function receive( \WP_REST_Request $request ): \WP_REST_Response {
		$body = (string) $request->get_body();
		if ( strlen( $body ) > self::MAX_BODY ) {
			return new \WP_REST_Response( null, 413 );
		}
		if ( ! self::allow( RealIp::client( $_SERVER ) ) ) {
			return new \WP_REST_Response( null, 429 );
		}
		$data = json_decode( $body, true );
		if ( ! is_array( $data ) ) {
			return new \WP_REST_Response( null, 400 );
		}
		foreach ( self::violations( $data ) as [ $directive, $blocked ] ) {
			self::record( $directive, $blocked );
		}
		return new \WP_REST_Response( null, 204 );
	}

	/**
	 * Count one violation.
	 *
	 * @param string $directive Effective or violated directive, as reported.
	 * @param string $blocked   Blocked URI, as reported.
	 */
	public static function record( string $directive, string $blocked ): void {
		$first     = preg_split( '/\s+/', strtolower( trim( $directive ) ) );
		$directive = is_array( $first ) ? (string) $first[0] : '';
		if ( 1 !== preg_match( '/^[a-z][a-z-]{0,39}$/D', $directive ) ) {
			$directive = 'unknown';
		}
		$key    = $directive . '|' . self::source( $blocked );
		$counts = self::counts();
		if ( isset( $counts[ $key ] ) ) {
			++$counts[ $key ];
		} elseif ( count( $counts ) < self::MAX_KEYS ) {
			$counts[ $key ] = 1;
		} else {
			return;
		}
		update_option( self::OPTION, $counts, false );
	}

	/**
	 * The most frequent keys.
	 *
	 * @param int $n How many.
	 * @return array<string, int>
	 */
	public static function top( int $n ): array {
		$counts = self::counts();
		arsort( $counts );
		return array_slice( $counts, 0, $n, true );
	}

	/**
	 * Stored counts.
	 *
	 * @return array<string, int>
	 */
	private static function counts(): array {
		$stored = get_option( self::OPTION, array() );
		$counts = array();
		foreach ( is_array( $stored ) ? $stored : array() as $key => $count ) {
			if ( is_string( $key ) ) {
				$counts[ $key ] = (int) $count;
			}
		}
		return $counts;
	}

	/**
	 * Directive and blocked URI of each violation, in the CSP report format or the Reporting API's.
	 *
	 * @param array<mixed> $data Decoded body.
	 * @return list<array{string, string}>
	 */
	private static function violations( array $data ): array {
		$text = static fn( mixed $value ): string => is_scalar( $value ) ? (string) $value : '';
		if ( isset( $data['csp-report'] ) && is_array( $data['csp-report'] ) ) {
			$report = $data['csp-report'];
			return array( array( $text( $report['effective-directive'] ?? $report['violated-directive'] ?? '' ), $text( $report['blocked-uri'] ?? '' ) ) );
		}
		$out = array();
		if ( array_is_list( $data ) ) {
			foreach ( array_slice( $data, 0, self::PER_REQUEST ) as $item ) {
				if ( is_array( $item ) && 'csp-violation' === ( $item['type'] ?? '' ) && is_array( $item['body'] ?? null ) ) {
					$out[] = array( $text( $item['body']['effectiveDirective'] ?? '' ), $text( $item['body']['blockedURL'] ?? '' ) );
				}
			}
		}
		return $out;
	}

	/**
	 * The blocked source as a host ("cdn.example.com") or a keyword ("inline", "eval", "data").
	 *
	 * @param string $blocked Blocked URI, as reported.
	 */
	private static function source( string $blocked ): string {
		$raw = strtolower( trim( $blocked ) );
		if ( '' === $raw ) {
			return 'unknown';
		}
		$host   = wp_parse_url( $raw, PHP_URL_HOST );
		$scheme = wp_parse_url( $raw, PHP_URL_SCHEME );
		if ( is_string( $host ) && '' !== $host ) {
			$raw = $host;
		} elseif ( is_string( $scheme ) && '' !== $scheme ) {
			$raw = $scheme;
		}
		$source = substr( (string) preg_replace( '/[^a-z0-9.:-]/', '', $raw ), 0, 100 );
		return '' === $source ? 'unknown' : $source;
	}

	/**
	 * Count this report against the address's and everyone's minute; false when either is full.
	 *
	 * @param string $ip Client address.
	 */
	private static function allow( string $ip ): bool {
		$now     = time();
		$windows = array();
		foreach ( array(
			'wpe_tuo_csp_rl_' . md5( $ip ) => self::PER_MINUTE,
			'wpe_tuo_csp_rl_all'           => self::ALL_PER_MINUTE,
		) as $key => $limit ) {
			$window = get_transient( $key );
			$start  = is_array( $window ) ? (int) ( $window[0] ?? 0 ) : 0;
			$count  = is_array( $window ) ? (int) ( $window[1] ?? 0 ) : 0;
			if ( $now - $start >= MINUTE_IN_SECONDS ) {
				$start = $now;
				$count = 0;
			}
			if ( $count >= $limit ) {
				return false;
			}
			$windows[ $key ] = array( $start, $count + 1 );
		}
		foreach ( $windows as $key => $window ) {
			set_transient( $key, $window, max( 1, $window[0] + MINUTE_IN_SECONDS - $now ) );
		}
		return true;
	}
}
