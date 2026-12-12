<?php
/**
 * What Database cleanup found, did and would do.
 *
 * @package WP_Edits_By_Tuonetti
 */

declare(strict_types=1);

namespace Tuonetti\WPEdits\Modules\DbCleanup;

use Tuonetti\WPEdits\Options;

/**
 * The settings card's lines, the last run's report and the largest
 * autoloaded options.
 */
final class Report {

	/** Last run: {time, deleted: item => rows, finished}. Not autoloaded. */
	public const OPTION = 'wpe_tuo_cleanup_report';

	/**
	 * Keep the report of a run. A run that continues an unfinished one adds
	 * to it, so the card shows the whole cleanup.
	 *
	 * @param array<string, int> $deleted  Rows removed per item.
	 * @param bool               $finished Whether the run got through everything.
	 */
	public static function store( array $deleted, bool $finished ): void {
		$last = get_option( self::OPTION );
		if ( is_array( $last ) && empty( $last['finished'] ) && isset( $last['time'], $last['deleted'] ) && is_array( $last['deleted'] ) && (int) $last['time'] > time() - DAY_IN_SECONDS ) {
			foreach ( $last['deleted'] as $item => $rows ) {
				$deleted[ (string) $item ] = ( $deleted[ (string) $item ] ?? 0 ) + (int) $rows;
			}
		}
		update_option(
			self::OPTION,
			array(
				'time'     => time(),
				'deleted'  => $deleted,
				'finished' => $finished,
			),
			false
		);
	}

	/**
	 * The largest autoloaded options, which WordPress reads on every request.
	 *
	 * @param int $n How many.
	 * @return list<array{name: string, bytes: int, owner: string}>
	 */
	public static function largest_autoload( int $n = 20 ): array {
		global $wpdb;
		$values       = wp_autoload_values_to_autoload();
		$placeholders = implode( ',', array_fill( 0, count( $values ), '%s' ) );
		$rows         = $wpdb->get_results(
			// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- $placeholders holds one %s per value.
			$wpdb->prepare( "SELECT option_name, LENGTH(option_value) AS bytes FROM {$wpdb->options} WHERE autoload IN ($placeholders) ORDER BY bytes DESC, option_name ASC LIMIT %d", array_merge( $values, array( max( 1, $n ) ) ) ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		);
		$folders = self::plugin_prefixes();
		$top     = array();
		foreach ( (array) $rows as $row ) {
			$name  = (string) $row->option_name;
			$top[] = array(
				'name'  => $name,
				'bytes' => (int) $row->bytes,
				'owner' => self::owner( $name, $folders ),
			);
		}
		return $top;
	}

	/**
	 * Lines for the settings card: what the next run would remove, the last
	 * run, the largest autoloaded options. Counting only reads.
	 *
	 * @return list<string>
	 */
	public static function info(): array {
		$s      = Options::settings( 'db_cleanup' );
		$labels = array(
			/* translators: %d: number of revisions. */
			'revisions'   => __( 'Revisions over the limit: %d', 'wpe-tuo' ),
			/* translators: %d: number of drafts. */
			'auto_drafts' => __( 'Auto-drafts older than 7 days: %d', 'wpe-tuo' ),
			/* translators: %d: number of posts. The number of days is set on this card. */
			'trash'       => __( 'Posts in the trash for longer than the set days: %d', 'wpe-tuo' ),
			/* translators: %d: number of transients. */
			'transients'  => __( 'Expired transients: %d', 'wpe-tuo' ),
			/* translators: %d: number of database rows. */
			'orphan_meta' => __( 'Orphaned post meta rows: %d', 'wpe-tuo' ),
		);
		$lines  = array();
		foreach ( Cleaner::counts( $s ) as $item => $count ) {
			$lines[] = sprintf( $labels[ $item ], $count );
		}

		$last = get_option( self::OPTION );
		if ( is_array( $last ) && isset( $last['time'], $last['deleted'] ) && is_array( $last['deleted'] ) ) {
			$lines[] = sprintf(
				/* translators: 1: date and time, 2: number of rows. */
				__( 'Last cleanup %1$s removed %2$d rows.', 'wpe-tuo' ),
				wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $last['time'] ),
				array_sum( array_map( 'intval', $last['deleted'] ) )
			);
		}
		$next = wp_next_scheduled( Cleaner::EVENT );
		if ( false !== $next ) {
			/* translators: %s: date and time. */
			$lines[] = sprintf( __( 'Next cleanup: %s.', 'wpe-tuo' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $next ) );
		}

		$lines[] = __( 'Largest autoloaded options (WordPress reads these on every page):', 'wpe-tuo' );
		foreach ( self::largest_autoload() as $option ) {
			if ( '' === $option['owner'] ) {
				/* translators: 1: a name, 2: a detail about it (a module and what went wrong, or an option and its size). */
				$lines[] = sprintf( __( '%1$s: %2$s', 'wpe-tuo' ), $option['name'], size_format( $option['bytes'] ) );
				continue;
			}
			/* translators: 1: option name, 2: size such as "12 KB", 3: plugin folder. */
			$lines[] = sprintf( __( '%1$s: %2$s, likely from %3$s', 'wpe-tuo' ), $option['name'], size_format( $option['bytes'] ), substr( $option['owner'], strlen( 'plugin:' ) ) );
		}
		return $lines;
	}

	/**
	 * Option name prefixes of active plugins: the folder and the main file's
	 * name, with dashes as underscores.
	 *
	 * @return array<string, string> Prefix => "plugin:<folder>".
	 */
	private static function plugin_prefixes(): array {
		$prefixes = array();
		foreach ( (array) get_option( 'active_plugins', array() ) as $file ) {
			if ( ! is_string( $file ) || ! str_contains( $file, '/' ) ) {
				continue;
			}
			$folder = strtolower( dirname( $file ) );
			foreach ( array( $folder, strtolower( basename( $file, '.php' ) ) ) as $name ) {
				$prefix = str_replace( '-', '_', $name );
				if ( strlen( $prefix ) >= 3 ) {
					$prefixes[ $prefix ] = 'plugin:' . $folder;
				}
			}
		}
		return $prefixes;
	}

	/**
	 * "plugin:<folder>" for the longest matching prefix, or "".
	 *
	 * @param string                $name     Option name.
	 * @param array<string, string> $prefixes Prefix => owner.
	 */
	private static function owner( string $name, array $prefixes ): string {
		$name = strtolower( (string) preg_replace( '/^_(site_)?transient_(timeout_)?/', '', $name ) );
		$best = '';
		$len  = 0;
		foreach ( $prefixes as $prefix => $owner ) {
			$prefix = (string) $prefix;
			if ( ( $name === $prefix || str_starts_with( $name, $prefix . '_' ) ) && strlen( $prefix ) > $len ) {
				$best = $owner;
				$len  = strlen( $prefix );
			}
		}
		return $best;
	}
}
