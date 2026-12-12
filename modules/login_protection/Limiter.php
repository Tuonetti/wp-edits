<?php
/**
 * Counts failed logins and decides who must wait.
 *
 * @package WP_Edits_By_Tuonetti
 */

declare(strict_types=1);

namespace Tuonetti\WPEdits\Modules\LoginProtection;

use Tuonetti\WPEdits\Environment;
use Tuonetti\WPEdits\RealIp;

/**
 * Five failures in 15 minutes from one address lock it for 15 minutes,
 * doubling up to a day. Failures on one account slow that account (30
 * seconds, doubling up to 5 minutes) instead of locking it, and never for
 * an address that signed in to it in the last 30 days. Addresses many
 * visitors may share (loopback, private, proxies, Cloudflare) and the
 * allow-list are never locked.
 */
final class Limiter {

	public const MAX_FAILS      = 5;
	public const WINDOW         = 900;
	public const LOCK_BASE      = 900;
	public const LOCK_MAX       = 86400;
	public const USER_SLOW_BASE = 30;
	public const USER_SLOW_MAX  = 300;

	/** User meta: wp_hash(ip) => last sign-in time. */
	public const KNOWN_META = 'wpe_tuo_known_ips';

	/** Option: failures seen from shared addresses, {time, count, ip}. Not autoloaded. */
	public const SHARED_OPTION = 'wpe_tuo_login_shared';

	/** Error code of a refused attempt. */
	public const LOCKED = 'wpe_tuo_locked';

	private const KNOWN_MAX  = 5;
	private const KNOWN_DAYS = 30;

	/** @var array<string, mixed> Module settings. */
	private static array $settings = array();

	/**
	 * @param array<string, mixed> $settings Module settings.
	 */
	public static function setup( array $settings ): void {
		self::$settings = $settings;
	}

	/**
	 * This request's client address, as the proxy settings resolve it.
	 */
	public static function client_ip(): string {
		return RealIp::client( $_SERVER, (string) ( self::$settings['proxy'] ?? 'auto' ), self::trusted() );
	}

	/**
	 * Seconds this address or account still has to wait, or null.
	 *
	 * @param string $ip       Client address.
	 * @param string $username User name or email as typed.
	 */
	public static function is_blocked( string $ip, string $username ): ?int {
		$now  = time();
		$left = 0;
		if ( self::lockable( $ip ) ) {
			$row  = Store::get( 'ip', $ip );
			$left = null !== $row ? max( $left, $row['locked_until'] - $now ) : $left;
		}
		$user = self::user_id( $username );
		if ( $user > 0 && ! self::known( $user, $ip ) ) {
			$row  = Store::get( 'user', (string) $user );
			$left = null !== $row ? max( $left, $row['locked_until'] - $now ) : $left;
		}
		return $left > 0 ? $left : null;
	}

	/**
	 * Count one failure for the address and the account.
	 *
	 * @param string $ip       Client address.
	 * @param string $username User name or email as typed.
	 */
	public static function fail( string $ip, string $username ): void {
		if ( self::lockable( $ip ) ) {
			self::count( 'ip', $ip, self::LOCK_BASE, self::LOCK_MAX );
		} elseif ( RealIp::is_shared_address( $ip, self::trusted() ) ) {
			self::note_shared( $ip );
		}
		$user = self::user_id( $username );
		if ( $user > 0 && ! self::known( $user, $ip ) ) {
			self::count( 'user', (string) $user, self::USER_SLOW_BASE, self::USER_SLOW_MAX );
		}
	}

	/**
	 * A successful sign-in: remember the address for this account and clear its failures.
	 *
	 * @param int    $user_id User.
	 * @param string $ip      Client address.
	 */
	public static function success( int $user_id, string $ip ): void {
		$now   = time();
		$known = get_user_meta( $user_id, self::KNOWN_META, true );
		$known = is_array( $known ) ? $known : array();
		$known = array_filter( $known, static fn( $time ): bool => (int) $time > $now - self::KNOWN_DAYS * DAY_IN_SECONDS );

		// A shared address (a proxy, loopback) is never remembered: everyone behind it would skip slowing.
		if ( ! RealIp::is_shared_address( $ip, self::trusted() ) ) {
			$known[ wp_hash( $ip ) ] = $now;
		}
		arsort( $known );
		update_user_meta( $user_id, self::KNOWN_META, array_slice( $known, 0, self::KNOWN_MAX, true ) );
		Store::delete( 'user', (string) $user_id );
		$row = Store::get( 'ip', $ip );
		if ( null !== $row && $row['locked_until'] <= $now ) {
			Store::delete( 'ip', $ip );
		}
	}

	/**
	 * authenticate, priority 99: refuse while blocked, whatever came before;
	 * otherwise the same message for every wrong user name or password.
	 *
	 * @param mixed $user     Result so far.
	 * @param mixed $username User name as typed.
	 * @return mixed
	 */
	public static function authenticate( mixed $user, mixed $username = '' ): mixed {
		$username = is_string( $username ) ? $username : '';
		if ( '' === $username ) {
			return $user;
		}
		$ip   = self::client_ip();
		$left = self::is_blocked( $ip, $username );
		if ( null !== $left ) {
			if ( ! empty( self::$settings['log'] ) ) {
				Logger::blocked( $username, $ip );
			}
			return self::locked_error( $left );
		}
		return Messages::generic( $user );
	}

	/**
	 * wp_login_failed: count and log, unless the attempt was refused by a lock.
	 *
	 * @param mixed $username User name as typed.
	 * @param mixed $error    Why it failed.
	 */
	public static function login_failed( mixed $username, mixed $error = null ): void {
		if ( $error instanceof \WP_Error && in_array( self::LOCKED, $error->get_error_codes(), true ) ) {
			return;
		}
		self::record_failure( is_string( $username ) ? $username : '' );
	}

	/**
	 * application_password_failed_authentication.
	 *
	 * @param mixed $error Why it failed.
	 */
	public static function app_password_failed( mixed $error = null ): void {
		if ( $error instanceof \WP_Error && in_array( self::LOCKED, $error->get_error_codes(), true ) ) {
			return;
		}
		$user = isset( $_SERVER['PHP_AUTH_USER'] ) && is_string( $_SERVER['PHP_AUTH_USER'] ) ? sanitize_user( wp_unslash( $_SERVER['PHP_AUTH_USER'] ) ) : '';
		self::record_failure( $user );
	}

	/**
	 * wp_authenticate_application_password_errors: a right application
	 * password is refused too while the address or account is blocked.
	 *
	 * @param mixed $errors Errors to add to.
	 * @param mixed $user   The account.
	 */
	public static function app_password_errors( mixed $errors, mixed $user = null ): void {
		if ( ! $errors instanceof \WP_Error || ! $user instanceof \WP_User ) {
			return;
		}
		$left = self::is_blocked( self::client_ip(), $user->user_login );
		if ( null !== $left ) {
			$errors->add( self::LOCKED, self::locked_error( $left )->get_error_message() );
		}
	}

	/**
	 * wp_login and application_password_did_authenticate.
	 *
	 * @param mixed $first  User login (wp_login) or the user (application passwords).
	 * @param mixed $second The user (wp_login).
	 */
	public static function signed_in( mixed $first, mixed $second = null ): void {
		$user = $second instanceof \WP_User ? $second : ( $first instanceof \WP_User ? $first : null );
		if ( null !== $user ) {
			self::success( $user->ID, self::client_ip() );
		}
	}

	/**
	 * Card lines: the proxy setup and the address seen now, locks, shared-address warning.
	 *
	 * @return list<string>
	 */
	public static function info(): array {
		$env    = Environment::get();
		$cdn    = is_string( $env['cdn'] ?? null ) ? (string) $env['cdn'] : '';
		$lines  = array(
			/* translators: 1: detected proxy or CDN, 2: proxy setting. */
			sprintf( __( 'In front of the site: %1$s. Proxy setting: %2$s.', 'wpe-tuo' ), '' !== $cdn ? $cdn : __( 'no proxy detected', 'wpe-tuo' ), (string) ( self::$settings['proxy'] ?? 'auto' ) ),
			/* translators: %s: IP address. */
			sprintf( __( 'Your address as login protection sees it: %s. If this is not your own address, change the proxy setting.', 'wpe-tuo' ), self::client_ip() ),
			/* translators: %d: number of addresses. */
			sprintf( __( 'Addresses locked now: %d.', 'wpe-tuo' ), Store::locked_count() ),
		);
		$shared = get_option( self::SHARED_OPTION );
		if ( is_array( $shared ) && (int) ( $shared['count'] ?? 0 ) > 0 && (int) ( $shared['time'] ?? 0 ) > time() - 7 * DAY_IN_SECONDS ) {
			$lines[] = sprintf(
				/* translators: 1: number of failed logins, 2: IP address. */
				__( 'Warning: %1$d failed logins this week came from a shared address (%2$s), which is never locked. The real visitor address is probably hidden by a proxy: check the proxy setting and trusted proxies.', 'wpe-tuo' ),
				(int) $shared['count'],
				(string) ( $shared['ip'] ?? '' )
			);
		}
		return $lines;
	}

	/**
	 * Count, log.
	 *
	 * @param string $username User name as typed.
	 */
	private static function record_failure( string $username ): void {
		$ip = self::client_ip();
		self::fail( $ip, $username );
		if ( ! empty( self::$settings['log'] ) ) {
			Logger::failure( $username, $ip );
		}
	}

	/**
	 * One more failure in the row's window; lock when it reaches the limit.
	 *
	 * @param string $kind    ip or user.
	 * @param string $subject Address or user ID.
	 * @param int    $base    First lock, seconds.
	 * @param int    $max     Longest lock, seconds.
	 */
	private static function count( string $kind, string $subject, int $base, int $max ): void {
		$now = time();
		$row = Store::get( $kind, $subject ) ?? array(
			'kind'         => $kind,
			'subject'      => $subject,
			'fails'        => 0,
			'window_start' => $now,
			'locked_until' => 0,
			'lock_count'   => 0,
		);
		if ( $row['locked_until'] > $now ) {
			return;
		}
		if ( $now - $row['window_start'] >= self::WINDOW ) {
			$row['fails']        = 0;
			$row['window_start'] = $now;
		}
		++$row['fails'];
		if ( $row['fails'] >= self::MAX_FAILS ) {
			++$row['lock_count'];
			$row['locked_until'] = $now + min( $max, $base * ( 2 ** min( 20, $row['lock_count'] - 1 ) ) );
			$row['fails']        = 0;
			$row['window_start'] = $now;
		}
		Store::put( $row );
	}

	/**
	 * Whether this address may be locked.
	 *
	 * @param string $ip Address.
	 */
	private static function lockable( string $ip ): bool {
		if ( '0.0.0.0' === $ip || RealIp::is_shared_address( $ip, self::trusted() ) ) {
			return false;
		}
		foreach ( (array) ( self::$settings['allow_ips'] ?? array() ) as $range ) {
			if ( RealIp::in_range( $ip, (string) $range ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * @param string $ip Shared address that failed.
	 */
	private static function note_shared( string $ip ): void {
		$shared = get_option( self::SHARED_OPTION );
		$fresh  = is_array( $shared ) && (int) ( $shared['time'] ?? 0 ) > time() - 7 * DAY_IN_SECONDS;
		update_option(
			self::SHARED_OPTION,
			array(
				'time'  => $fresh ? (int) $shared['time'] : time(),
				'count' => ( $fresh ? (int) $shared['count'] : 0 ) + 1,
				'ip'    => $ip,
			),
			false
		);
	}

	/**
	 * The account a typed name or email belongs to, or 0.
	 *
	 * @param string $username Name or email.
	 */
	private static function user_id( string $username ): int {
		if ( '' === $username ) {
			return 0;
		}
		$user = get_user_by( 'login', $username );
		if ( ! $user instanceof \WP_User && is_email( $username ) ) {
			$user = get_user_by( 'email', $username );
		}
		return $user instanceof \WP_User ? $user->ID : 0;
	}

	/**
	 * Whether the address signed in to the account in the last 30 days. A shared
	 * address never counts, whatever is stored.
	 *
	 * @param int    $user_id User.
	 * @param string $ip      Address.
	 */
	private static function known( int $user_id, string $ip ): bool {
		if ( RealIp::is_shared_address( $ip, self::trusted() ) ) {
			return false;
		}
		$known = get_user_meta( $user_id, self::KNOWN_META, true );
		$time  = is_array( $known ) ? (int) ( $known[ wp_hash( $ip ) ] ?? 0 ) : 0;
		return $time > time() - self::KNOWN_DAYS * DAY_IN_SECONDS;
	}

	/**
	 * @return list<string>
	 */
	private static function trusted(): array {
		return array_values( array_map( 'strval', (array) ( self::$settings['trusted_proxies'] ?? array() ) ) );
	}

	/**
	 * @param int $left Seconds to wait.
	 */
	private static function locked_error( int $left ): \WP_Error {
		return new \WP_Error(
			self::LOCKED,
			sprintf(
				/* translators: %d: minutes. */
				_n( 'Too many failed login attempts. Try again in %d minute.', 'Too many failed login attempts. Try again in %d minutes.', (int) ceil( $left / 60 ), 'wpe-tuo' ),
				(int) ceil( $left / 60 )
			)
		);
	}
}
