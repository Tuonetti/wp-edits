<?php
/**
 * The known plugin namespaces.
 *
 * @package WP_Edits_By_Tuonetti
 */

declare(strict_types=1);

namespace Tuonetti\WPEdits\Modules\RestAccess;

/**
 * Reads map.php once per request.
 */
final class Map {

	/** @var array<string, array{plugins: list<string>, label: string, visitor: bool}>|null */
	private static ?array $map = null;

	/**
	 * @return array<string, array{plugins: list<string>, label: string, visitor: bool}>
	 */
	public static function all(): array {
		if ( null === self::$map ) {
			self::$map = (array) require __DIR__ . '/map.php';
		}
		return self::$map;
	}

	/**
	 * Whether a visitor route of an active plugin covers this route.
	 *
	 * @param string $route Normalised route, as Gate::normalise() returns it.
	 */
	public static function visitor_allowed( string $route ): bool {
		foreach ( self::all() as $ns => $entry ) {
			if ( $entry['visitor'] && Gate::matches( $route, $ns ) && self::any_active( $entry['plugins'] ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The map entry that covers a namespace, if any (longest wins).
	 *
	 * @param string $ns Normalised namespace.
	 * @return array{plugins: list<string>, label: string, visitor: bool}|null
	 */
	public static function entry( string $ns ): ?array {
		$best = null;
		$len  = -1;
		foreach ( self::all() as $prefix => $entry ) {
			if ( Gate::matches( $ns, $prefix ) && strlen( $prefix ) > $len ) {
				$best = $entry;
				$len  = strlen( $prefix );
			}
		}
		return $best;
	}

	/**
	 * @param list<string> $plugins Plugin files.
	 */
	private static function any_active( array $plugins ): bool {
		$active = (array) get_option( 'active_plugins', array() );
		if ( is_multisite() ) {
			$active = array_merge( $active, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
		}
		return array() !== array_intersect( $plugins, $active );
	}
}
