<?php
/**
 * Replaces ?ver= on local assets with a keyed hash.
 *
 * @package WP_Edits_By_Tuonetti
 */

declare(strict_types=1);

namespace Tuonetti\WPEdits\Modules\VersionStrings;

/**
 * The hash changes when the version or the file changes, so cache busting
 * still works, but the version cannot be read back.
 */
final class Hasher {

	/** @var list<string>|null Hosts that count as this site. */
	private static ?array $hosts = null;

	/**
	 * @param mixed $src Asset URL with WordPress's ver= added.
	 * @return mixed
	 */
	public static function src( mixed $src ): mixed {
		if ( ! is_string( $src ) || ! str_contains( $src, 'ver=' ) ) {
			return $src;
		}
		$parts = wp_parse_url( $src );
		if ( ! is_array( $parts ) || empty( $parts['query'] ) ) {
			return $src;
		}
		$host = isset( $parts['host'] ) ? strtolower( $parts['host'] ) : '';
		if ( '' !== $host && ! in_array( $host, self::hosts(), true ) ) {
			return $src;
		}
		parse_str( $parts['query'], $query );
		if ( ! isset( $query['ver'] ) || ! is_string( $query['ver'] ) || '' === $query['ver'] ) {
			return $src;
		}
		$path = (string) ( $parts['path'] ?? '' );
		$hash = substr( hash_hmac( 'sha256', $query['ver'] . '|' . $path, wp_salt( 'nonce' ) ), 0, 10 );
		return add_query_arg( 'ver', $hash, $src );
	}

	/** @return list<string> */
	private static function hosts(): array {
		if ( null === self::$hosts ) {
			$hosts = array();
			foreach ( array( home_url(), site_url(), content_url() ) as $url ) {
				$host = wp_parse_url( $url, PHP_URL_HOST );
				if ( is_string( $host ) && '' !== $host ) {
					$hosts[] = strtolower( $host );
				}
			}
			self::$hosts = array_values( array_unique( $hosts ) );
		}
		return self::$hosts;
	}
}
