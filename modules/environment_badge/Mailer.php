<?php
/**
 * Environment badge: what the site's wp_mail() lets us do.
 *
 * @package WP_Edits_By_Tuonetti
 */

declare(strict_types=1);

namespace Tuonetti\WPEdits\Modules\EnvironmentBadge;

/**
 * Mail plugins such as FluentSMTP replace wp_mail() with their own copy. Core's copy runs the
 * pre_wp_mail filter, which lets mail be held; older copies only run the wp_mail filter, which
 * still lets the recipient be changed; a few run neither.
 */
final class Mailer {

	/** How many calls deep to follow a replaced wp_mail(). */
	private const DEPTH = 2;

	/**
	 * 'pre' when wp_mail() honours pre_wp_mail, 'filter' when it only runs the wp_mail filter,
	 * 'none' when it runs neither.
	 *
	 * @param \ReflectionFunction|null $func The function to read; the active wp_mail() when null.
	 */
	public static function support( ?\ReflectionFunction $func = null ): string {
		$func = $func ?? self::active();
		if ( null === $func ) {
			return 'pre';
		}
		$file = wp_normalize_path( (string) $func->getFileName() );
		if ( str_ends_with( $file, '/' . WPINC . '/pluggable.php' ) ) {
			return 'pre';
		}
		$source = self::sources( $func, self::DEPTH );
		if ( 1 === preg_match( '/[\'"]pre_wp_mail[\'"]/', $source ) ) {
			return 'pre';
		}
		return 1 === preg_match( '/[\'"]wp_mail[\'"]/', $source ) ? 'filter' : 'none';
	}

	/**
	 * The function's code and the code of the plugin functions it calls, a few calls deep:
	 * FluentSMTP's wp_mail() only calls fluentMailSend(), where the filters run.
	 *
	 * @param \ReflectionFunction $func    The function.
	 * @param int                 $depth How many calls deeper to follow.
	 * @param array<string, true> $seen  Functions already read.
	 */
	private static function sources( \ReflectionFunction $func, int $depth, array &$seen = array() ): string {
		$seen[ strtolower( $func->getName() ) ] = true;
		$source                                 = self::source( $func );
		if ( $depth < 1 || 1 > preg_match_all( '/(?<![\w$>:\\\\])([A-Za-z_][A-Za-z0-9_]*)\s*\(/', $source, $calls ) ) {
			return $source;
		}
		foreach ( array_unique( $calls[1] ) as $name ) {
			$key = strtolower( $name );
			if ( isset( $seen[ $key ] ) || ! function_exists( $name ) ) {
				continue;
			}
			$called = new \ReflectionFunction( $name );
			if ( $called->isUserDefined() ) {
				$source .= "\n" . self::sources( $called, $depth - 1, $seen );
			}
		}
		return $source;
	}

	/**
	 * Which plugin replaced wp_mail(): its folder or file name, '' for core.
	 *
	 * @param \ReflectionFunction|null $func The function; the active wp_mail() when null.
	 */
	public static function replaced_by( ?\ReflectionFunction $func = null ): string {
		$func = $func ?? self::active();
		if ( null === $func ) {
			return '';
		}
		$file = wp_normalize_path( (string) $func->getFileName() );
		if ( str_ends_with( $file, '/' . WPINC . '/pluggable.php' ) ) {
			return '';
		}
		foreach ( array( wp_normalize_path( WP_PLUGIN_DIR ), wp_normalize_path( WPMU_PLUGIN_DIR ) ) as $dir ) {
			if ( str_starts_with( $file, $dir . '/' ) ) {
				return explode( '/', substr( $file, strlen( $dir ) + 1 ) )[0];
			}
		}
		return basename( $file );
	}

	/**
	 * The active wp_mail(), if it is defined yet.
	 */
	private static function active(): ?\ReflectionFunction {
		return function_exists( 'wp_mail' ) ? new \ReflectionFunction( 'wp_mail' ) : null;
	}

	/**
	 * The function's own lines of code.
	 *
	 * @param \ReflectionFunction $func The function.
	 */
	private static function source( \ReflectionFunction $func ): string {
		$file  = $func->getFileName();
		$start = $func->getStartLine();
		$end   = $func->getEndLine();
		if ( false === $file || false === $start || false === $end || ! is_readable( $file ) ) {
			return '';
		}
		$lines = file( $file );
		if ( false === $lines ) {
			return '';
		}
		return implode( '', array_slice( $lines, $start - 1, $end - $start + 1 ) );
	}
}
