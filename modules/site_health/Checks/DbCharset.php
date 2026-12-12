<?php
/**
 * Site health check: utf8mb4 tables.
 *
 * @package WP_Edits_By_Tuonetti
 */

declare(strict_types=1);

namespace Tuonetti\WPEdits\Modules\SiteHealth\Checks;

use Tuonetti\WPEdits\Modules\SiteHealth\Result;

/**
 * Recommended when a table does not use utf8mb4, which stores every character, emoji included.
 */
final class DbCharset extends Base {

	public function id(): string {
		return 'db_charset';
	}

	public function title(): string {
		return __( 'Database character set', 'wpe-tuo' );
	}

	public function run( array $env ): Result {
		$tables = isset( $env['db'] ) && is_array( $env['db'] ) ? ( $env['db']['not_utf8mb4'] ?? null ) : null;
		if ( ! is_array( $tables ) ) {
			return $this->unknown();
		}
		if ( array() === $tables ) {
			return $this->result( 'good', __( 'Every table uses utf8mb4', 'wpe-tuo' ) );
		}
		$names = array_map( 'strval', array_slice( $tables, 0, 10 ) );
		return $this->result(
			'recommended',
			/* translators: %d: number of tables. */
			sprintf( _n( '%d table does not use utf8mb4', '%d tables do not use utf8mb4', count( $tables ), 'wpe-tuo' ), count( $tables ) ),
			implode( ', ', $names ) . ( count( $tables ) > 10 ? ', ...' : '' )
		);
	}
}
