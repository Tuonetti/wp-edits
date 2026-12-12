<?php
/**
 * Site health check: database server version.
 *
 * @package WP_Edits_By_Tuonetti
 */

declare(strict_types=1);

namespace Tuonetti\WPEdits\Modules\SiteHealth\Checks;

use Tuonetti\WPEdits\Modules\SiteHealth\Result;

/**
 * Recommended once the database server version no longer gets updates. Also
 * lists the largest tables, as information.
 */
final class DbVersion extends Base {

	public function id(): string {
		return 'db_version';
	}

	public function title(): string {
		return __( 'Database server version', 'wpe-tuo' );
	}

	public function run( array $env ): Result {
		$db      = isset( $env['db'] ) && is_array( $env['db'] ) ? $env['db'] : array();
		$server  = $db['server'] ?? null;
		$version = $db['version'] ?? null;
		$table   = is_string( $server ) ? ( self::table( 'db-eol' )[ $server ] ?? null ) : null;
		if ( ! is_array( $table ) || ! is_string( $version ) || 1 !== preg_match( '/^(\d+)\.(\d+)/', $version, $parts ) ) {
			return $this->unknown();
		}
		$branch   = $parts[1] . '.' . $parts[2];
		$name     = 'mariadb' === $server ? 'MariaDB' : 'MySQL';
		$details  = self::largest( $db['largest'] ?? null );
		$versions = array_keys( $table );
		usort( $versions, 'version_compare' );
		$now = is_int( $env['now'] ?? null ) ? $env['now'] : time();

		if ( isset( $table[ $branch ] ) ) {
			$end = (string) $table[ $branch ];
			if ( self::days_left( $end, $now ) < 0 ) {
				/* translators: 1: MySQL or MariaDB, 2: version, 3: date. */
				return $this->result( 'recommended', sprintf( __( '%1$s %2$s stopped getting updates on %3$s', 'wpe-tuo' ), $name, $branch, $end ), $details );
			}
			/* translators: 1: MySQL or MariaDB, 2: version, 3: date. */
			return $this->result( 'good', sprintf( __( '%1$s %2$s gets updates until %3$s', 'wpe-tuo' ), $name, $branch, $end ), $details );
		}
		if ( version_compare( $branch, (string) $versions[0], '<' ) ) {
			/* translators: 1: MySQL or MariaDB, 2: version. */
			return $this->result( 'recommended', sprintf( __( '%1$s %2$s no longer gets updates', 'wpe-tuo' ), $name, $branch ), $details );
		}
		if ( version_compare( $branch, (string) end( $versions ), '>' ) ) {
			/* translators: 1: MySQL or MariaDB, 2: version. */
			return $this->result( 'good', sprintf( __( '%1$s %2$s is newer than every version WP-Edits knows', 'wpe-tuo' ), $name, $branch ), $details );
		}
		return $this->unknown();
	}

	/**
	 * "Largest tables: wp_posts (2 MB), ..." or ''.
	 *
	 * @param mixed $largest List of [name, bytes].
	 */
	private static function largest( mixed $largest ): string {
		if ( ! is_array( $largest ) || array() === $largest ) {
			return '';
		}
		$parts = array();
		foreach ( array_slice( $largest, 0, 5 ) as $row ) {
			if ( is_array( $row ) && is_string( $row[0] ?? null ) && is_numeric( $row[1] ?? null ) ) {
				$parts[] = $row[0] . ' (' . self::mb( (int) $row[1] ) . ')';
			}
		}
		/* translators: %s: list of tables with sizes. */
		return array() === $parts ? '' : sprintf( __( 'Largest tables: %s.', 'wpe-tuo' ), implode( ', ', $parts ) );
	}
}
