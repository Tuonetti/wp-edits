<?php
/**
 * One log line per failed or refused login, in fail2ban's format.
 *
 * @package WP_Edits_By_Tuonetti
 */

declare(strict_types=1);

namespace Tuonetti\WPEdits\Modules\LoginProtection;

/**
 * Lines match the widely used WordPress fail2ban filters:
 * "Authentication failure for <user> from <ip>". Sent to syslog's auth
 * facility where PHP has it, otherwise to the PHP error log.
 */
final class Logger {

	/** Longest user name written, in characters. */
	private const MAX_USER = 60;

	public static function failure( string $user, string $ip ): void {
		self::write( self::line( 'failure', $user, $ip ) );
	}

	public static function blocked( string $user, string $ip ): void {
		self::write( self::line( 'blocked', $user, $ip ) );
	}

	/**
	 * The line without the syslog prefix.
	 *
	 * @param string $kind failure or blocked.
	 * @param string $user User name as typed.
	 * @param string $ip   Client address.
	 */
	public static function line( string $kind, string $user, string $ip ): string {
		$user = (string) preg_replace( '/[\x00-\x1F\x7F]/u', '', $user );
		$user = mb_substr( $user, 0, self::MAX_USER, 'UTF-8' );
		return ( 'blocked' === $kind ? 'Blocked authentication attempt for ' : 'Authentication failure for ' ) . $user . ' from ' . $ip;
	}

	private static function write( string $line ): void {
		if ( function_exists( 'openlog' ) && function_exists( 'syslog' ) ) {
			$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
			openlog( 'WordPress(' . $host . ')', LOG_NDELAY | LOG_PID, LOG_AUTH );
			syslog( LOG_NOTICE, $line );
			closelog();
			return;
		}
		error_log( 'WordPress: ' . $line ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- the fallback log of the module.
	}
}
