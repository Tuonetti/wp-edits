<?php
/**
 * Other plugins that already do part of a module's job.
 *
 * @package WP_Edits_By_Tuonetti
 */

declare(strict_types=1);

namespace Tuonetti\WPEdits;

/**
 * Looks up active plugins in the shipped list src/data/overlaps.php.
 */
final class Overlaps {

	/** @var array<string, array<string, string>>|null */
	private static ?array $list = null;

	/**
	 * Active plugins in one category.
	 *
	 * @param string $category One of categories().
	 * @return array<string, string> Plugin file (or theme:<folder>) => name.
	 */
	public static function active( string $category ): array {
		$known = self::list()[ $category ] ?? array();
		if ( array() === $known ) {
			return array();
		}
		$active = (array) get_option( 'active_plugins', array() );
		if ( is_multisite() ) {
			$active = array_merge( $active, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
		}
		// Themes are listed as "theme:<folder>" and match the active theme or its parent.
		$active[] = 'theme:' . get_template();
		$active[] = 'theme:' . get_stylesheet();
		return array_intersect_key( $known, array_flip( array_filter( $active, 'is_string' ) ) );
	}

	/**
	 * Every category in the list, sorted.
	 *
	 * @return list<string>
	 */
	public static function categories(): array {
		$categories = array_keys( self::list() );
		sort( $categories );
		return $categories;
	}

	/**
	 * @return array<string, array<string, string>>
	 */
	private static function list(): array {
		if ( null === self::$list ) {
			self::$list = require __DIR__ . '/data/overlaps.php';
		}
		return self::$list;
	}
}
