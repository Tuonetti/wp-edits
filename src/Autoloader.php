<?php
/**
 * Class autoloader for the plugin's own code.
 *
 * @package WP_Edits_By_Tuonetti
 */

declare(strict_types=1);

namespace Tuonetti\WPEdits;

/**
 * Maps Tuonetti\WPEdits\X\Y to src/X/Y.php and
 * Tuonetti\WPEdits\Modules\<StudlyId>\<Class> to modules/<snake_id>/<Class>.php and
 * the bundled, prefixed SVG sanitiser Tuonetti\WPEdits\Lib\enshrined\svgSanitize\X
 * to lib/svg-sanitize/X.php.
 */
final class Autoloader {

	private const PREFIX = 'Tuonetti\\WPEdits\\';

	/**
	 * Register the autoloader.
	 *
	 * @param string $dir Plugin folder, with a trailing slash.
	 */
	public static function register( string $dir ): void {
		spl_autoload_register(
			static function ( string $class_name ) use ( $dir ): void {
				$path = self::path_for( $class_name, $dir );
				if ( null !== $path && is_file( $path ) ) {
					require $path;
				}
			}
		);
	}

	/**
	 * The file a class lives in, or null when the class is not the plugin's.
	 *
	 * @param string $class_name Fully qualified class name.
	 * @param string $dir        Plugin folder, with a trailing slash.
	 */
	public static function path_for( string $class_name, string $dir ): ?string {
		if ( ! str_starts_with( $class_name, self::PREFIX ) ) {
			return null;
		}
		$parts = explode( '\\', substr( $class_name, strlen( self::PREFIX ) ) );
		foreach ( $parts as $part ) {
			if ( ! preg_match( '/^[A-Za-z_][A-Za-z0-9_]*$/', $part ) ) {
				return null;
			}
		}
		if ( 'Lib' === $parts[0] ) {
			if ( count( $parts ) < 4 || 'enshrined' !== $parts[1] || 'svgSanitize' !== $parts[2] ) {
				return null;
			}
			return $dir . 'lib/svg-sanitize/' . implode( '/', array_slice( $parts, 3 ) ) . '.php';
		}
		if ( 'Modules' === $parts[0] ) {
			if ( count( $parts ) < 3 ) {
				return null;
			}
			$module = strtolower( (string) preg_replace( '/(?<!^)[A-Z]/', '_$0', $parts[1] ) );
			return $dir . 'modules/' . $module . '/' . implode( '/', array_slice( $parts, 2 ) ) . '.php';
		}
		return $dir . 'src/' . implode( '/', $parts ) . '.php';
	}
}
