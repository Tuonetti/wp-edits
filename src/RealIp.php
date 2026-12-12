<?php
/**
 * The visitor's real address, behind Cloudflare and local proxies.
 *
 * @package WP_Edits_By_Tuonetti
 */

declare(strict_types=1);

namespace Tuonetti\WPEdits;

/**
 * A forwarded header is believed only when the connection comes from a proxy
 * we trust: Cloudflare's published ranges for CF-Connecting-IP, and loopback,
 * private or listed addresses for X-Forwarded-For. Anything unreadable falls
 * back to the last address we could trust.
 */
final class RealIp {

	/** Loopback, private, link-local, carrier-grade NAT and unspecified ranges. */
	private const LOCAL_RANGES = array(
		'127.0.0.0/8',
		'10.0.0.0/8',
		'172.16.0.0/12',
		'192.168.0.0/16',
		'169.254.0.0/16',
		'100.64.0.0/10',
		'0.0.0.0/8',
		'::1/128',
		'::/128',
		'fc00::/7',
		'fe80::/10',
	);

	/** @var array{v4: list<string>, v6: list<string>}|null */
	private static ?array $cloudflare = null;

	/**
	 * The client's address. Always a valid IP; '0.0.0.0' when not even REMOTE_ADDR is readable.
	 *
	 * @param array<string, mixed> $server  Request values, normally $_SERVER.
	 * @param string               $mode    auto, remote_addr, cloudflare or forwarded.
	 * @param list<string>         $trusted Extra proxy addresses or CIDR ranges.
	 */
	public static function client( array $server, string $mode = 'auto', array $trusted = array() ): string {
		$remote = self::ip( $server['REMOTE_ADDR'] ?? null );
		if ( null === $remote ) {
			return '0.0.0.0';
		}
		if ( 'remote_addr' === $mode ) {
			return $remote;
		}
		$own = self::ip( $server['SERVER_ADDR'] ?? null );
		$cf  = 'forwarded' === $mode ? null : self::ip( $server['HTTP_CF_CONNECTING_IP'] ?? null );
		if ( null !== $cf && self::is_cloudflare( $remote ) ) {
			return $cf;
		}
		if ( ! self::is_proxy( $remote, $trusted, $own ) ) {
			return $remote;
		}
		$forwarded = $server['HTTP_X_FORWARDED_FOR'] ?? '';
		$entries   = is_string( $forwarded ) && '' !== $forwarded ? array_reverse( array_slice( explode( ',', $forwarded ), -20 ) ) : array();
		$current   = $remote;
		foreach ( $entries as $raw ) {
			$ip = self::ip( trim( $raw ) );
			if ( null === $ip ) {
				return $current;
			}
			if ( self::is_cloudflare( $ip ) ) {
				if ( null !== $cf ) {
					return $cf;
				}
				$current = $ip;
				continue;
			}
			if ( self::is_proxy( $ip, $trusted, $own ) ) {
				$current = $ip;
				continue;
			}
			return 'cloudflare' === $mode ? $current : $ip;
		}
		return $current;
	}

	/**
	 * Whether many visitors may share this address, so it must never be locked:
	 * loopback, private, link-local, a trusted proxy, Cloudflare, or the server itself.
	 *
	 * @param string       $ip      Address.
	 * @param list<string> $trusted Extra proxy addresses or CIDR ranges.
	 */
	public static function is_shared_address( string $ip, array $trusted = array() ): bool {
		$ip = self::ip( $ip );
		if ( null === $ip ) {
			return false;
		}
		return self::is_proxy( $ip, $trusted, self::server_addr() ) || self::is_cloudflare( $ip );
	}

	/**
	 * Whether the address is loopback, private, link-local or the server itself: a local proxy, not Cloudflare.
	 *
	 * @param string $ip Address.
	 */
	public static function is_local( string $ip ): bool {
		$ip = self::ip( $ip );
		return null !== $ip && self::is_proxy( $ip, array(), self::server_addr() );
	}

	/**
	 * Whether an address is inside a range ("10.0.0.0/8") or equals a single address.
	 *
	 * @param string $ip    Address.
	 * @param string $range CIDR range or single address.
	 */
	public static function in_range( string $ip, string $range ): bool {
		$parts  = explode( '/', $range, 2 );
		$packed = @inet_pton( $ip ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- invalid input is an expected case.
		$net    = @inet_pton( $parts[0] ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- invalid input is an expected case.
		if ( false === $packed || false === $net || strlen( $packed ) !== strlen( $net ) ) {
			return false;
		}
		$bits = strlen( $net ) * 8;
		if ( isset( $parts[1] ) ) {
			if ( ! ctype_digit( $parts[1] ) || (int) $parts[1] > $bits ) {
				return false;
			}
			$bits = (int) $parts[1];
		}
		$bytes = intdiv( $bits, 8 );
		if ( substr( $packed, 0, $bytes ) !== substr( $net, 0, $bytes ) ) {
			return false;
		}
		$rest = $bits % 8;
		if ( 0 === $rest ) {
			return true;
		}
		$mask = 0xff << ( 8 - $rest ) & 0xff;
		return ( ord( $packed[ $bytes ] ) & $mask ) === ( ord( $net[ $bytes ] ) & $mask );
	}

	/**
	 * The server's own address, when the web server tells us.
	 */
	private static function server_addr(): ?string {
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- only accepted if it parses as an IP address.
		return self::ip( isset( $_SERVER['SERVER_ADDR'] ) ? wp_unslash( $_SERVER['SERVER_ADDR'] ) : null );
	}

	/**
	 * A readable address in its normal form (IPv4-mapped IPv6 as IPv4), or null.
	 *
	 * @param mixed $value Raw value.
	 */
	private static function ip( mixed $value ): ?string {
		if ( ! is_string( $value ) || strlen( $value ) > 45 ) {
			return null;
		}
		$value = trim( $value );
		if ( false === filter_var( $value, FILTER_VALIDATE_IP ) ) {
			return null;
		}
		$normal = (string) inet_ntop( (string) inet_pton( $value ) );
		if ( str_starts_with( $normal, '::ffff:' ) && false !== filter_var( substr( $normal, 7 ), FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ) {
			return substr( $normal, 7 );
		}
		return $normal;
	}

	/**
	 * @param string       $ip      Normalised address.
	 * @param list<string> $trusted Listed proxies.
	 * @param string|null  $own     The server's own address.
	 */
	private static function is_proxy( string $ip, array $trusted, ?string $own ): bool {
		if ( null !== $own && $ip === $own ) {
			return true;
		}
		foreach ( array_merge( self::LOCAL_RANGES, $trusted ) as $range ) {
			if ( self::in_range( $ip, $range ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * @param string $ip Normalised address.
	 */
	private static function is_cloudflare( string $ip ): bool {
		if ( null === self::$cloudflare ) {
			self::$cloudflare = require __DIR__ . '/data/cloudflare-ips.php';
		}
		$family = str_contains( $ip, ':' ) ? 'v6' : 'v4';
		foreach ( self::$cloudflare[ $family ] as $range ) {
			if ( self::in_range( $ip, $range ) ) {
				return true;
			}
		}
		return false;
	}
}
