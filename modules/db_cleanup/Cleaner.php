<?php
/**
 * Finds and removes database leftovers in small batches.
 *
 * @package WP_Edits_By_Tuonetti
 */

declare(strict_types=1);

namespace Tuonetti\WPEdits\Modules\DbCleanup;

/**
 * Each item is counted and deleted with the same query, so the counts on
 * the settings card are what the next run removes. Posts go through
 * WordPress's own delete functions (hooks, caches, attachments); transients
 * through delete_option(); only orphaned meta is deleted with plain SQL,
 * because it belongs to no post.
 */
final class Cleaner {

	/** Rows per batch. */
	public const BATCH = 200;

	/** Cron hook, weekly, plus a single follow-up event when a run stops early. */
	public const EVENT = 'wpe_tuo_db_cleanup';

	/** Items in the order they run. */
	private const ITEMS = array( 'revisions', 'auto_drafts', 'trash', 'transients', 'orphan_meta' );

	/** Auto-drafts younger than this stay, as in WordPress itself. */
	private const AUTO_DRAFT_DAYS = 7;

	/** Whether the last run stopped before it was done. */
	private static bool $stopped_early = false;

	/**
	 * Schedule the weekly cleanup. The first run is a day away, so the
	 * counts can be checked before anything is deleted.
	 *
	 * @param mixed $settings Module settings (unused).
	 */
	public static function install( mixed $settings = null ): void {
		unset( $settings );
		if ( false === wp_next_scheduled( self::EVENT ) ) {
			wp_schedule_event( time() + DAY_IN_SECONDS, 'weekly', self::EVENT );
		}
	}

	/**
	 * Remove the events and the last report.
	 *
	 * @param mixed $settings Module settings (unused).
	 */
	public static function uninstall( mixed $settings = null ): void {
		unset( $settings );
		wp_clear_scheduled_hook( self::EVENT );
		delete_option( Report::OPTION );
	}

	/**
	 * The cron callback: clean up and keep the report.
	 *
	 * @param array<string, mixed> $s Module settings.
	 */
	public static function run_event( array $s ): void {
		$deleted = self::run( $s );
		Report::store( $deleted, ! self::$stopped_early );
	}

	/**
	 * How many rows each ticked item would remove now.
	 *
	 * @param array<string, mixed> $s Module settings.
	 * @return array<string, int>
	 */
	public static function counts( array $s ): array {
		global $wpdb;
		$counts = array();
		foreach ( self::ticked( $s ) as $item ) {
			switch ( $item ) {
				case 'revisions':
					$n = 0;
					foreach ( self::revision_parents( $s ) as $over ) {
						$n += $over;
					}
					$counts[ $item ] = $n;
					break;
				case 'auto_drafts':
					$counts[ $item ] = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_status = 'auto-draft' AND post_date < %s", self::auto_draft_cutoff() ) );
					break;
				case 'trash':
					$counts[ $item ] = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID WHERE p.post_status = 'trash' AND m.meta_key = '_wp_trash_meta_time' AND m.meta_value < %d", self::trash_cutoff( $s ) ) );
					break;
				case 'transients':
					$n = 0;
					foreach ( self::transient_prefixes() as $prefix ) {
						$n += (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE %s AND option_value < %d", $wpdb->esc_like( $prefix . 'timeout_' ) . '%', time() ) );
					}
					$counts[ $item ] = $n;
					break;
				case 'orphan_meta':
					$counts[ $item ] = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->postmeta} m LEFT JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE p.ID IS NULL" );
					break;
			}
		}
		return $counts;
	}

	/**
	 * Delete in batches until done or the time budget is spent. A run that
	 * stops early schedules a follow-up a minute later.
	 *
	 * @param array<string, mixed> $s              Module settings.
	 * @param int                  $budget_seconds Stop after the batch that passes this.
	 * @return array<string, int> Rows removed per item.
	 */
	public static function run( array $s, int $budget_seconds = 20 ): array {
		self::$stopped_early = false;
		$start               = microtime( true );
		$items               = self::ticked( $s );
		$deleted             = array();
		foreach ( $items as $index => $item ) {
			$deleted[ $item ] = 0;
			while ( true ) {
				$removed           = self::batch( $item, $s );
				$deleted[ $item ] += $removed;
				$item_done         = $removed < self::BATCH;
				if ( microtime( true ) - $start >= $budget_seconds ) {
					if ( ! $item_done || $index < count( $items ) - 1 ) {
						self::$stopped_early = true;
						wp_schedule_single_event( time() + MINUTE_IN_SECONDS, self::EVENT );
						return $deleted;
					}
				}
				if ( $item_done ) {
					break;
				}
			}
		}
		return $deleted;
	}

	/**
	 * Remove one batch of one item.
	 *
	 * @param string               $item Item key.
	 * @param array<string, mixed> $s    Module settings.
	 * @return int Rows removed.
	 */
	private static function batch( string $item, array $s ): int {
		global $wpdb;
		$removed = 0;
		switch ( $item ) {
			case 'revisions':
				foreach ( self::revision_batch( $s ) as $id ) {
					$removed += wp_delete_post_revision( $id ) instanceof \WP_Post ? 1 : 0;
				}
				break;
			case 'auto_drafts':
				$ids     = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_status = 'auto-draft' AND post_date < %s ORDER BY ID LIMIT %d", self::auto_draft_cutoff(), self::BATCH ) );
				$removed = self::delete_posts( $ids );
				break;
			case 'trash':
				$ids     = $wpdb->get_col( $wpdb->prepare( "SELECT p.ID FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID WHERE p.post_status = 'trash' AND m.meta_key = '_wp_trash_meta_time' AND m.meta_value < %d ORDER BY p.ID LIMIT %d", self::trash_cutoff( $s ), self::BATCH ) );
				$removed = self::delete_posts( $ids );
				break;
			case 'transients':
				foreach ( self::transient_prefixes() as $prefix ) {
					$timeout = $prefix . 'timeout_';
					$names   = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s AND option_value < %d ORDER BY option_id LIMIT %d", $wpdb->esc_like( $timeout ) . '%', time(), self::BATCH - $removed ) );
					foreach ( $names as $name ) {
						$key = substr( (string) $name, strlen( $timeout ) );
						delete_option( $prefix . $key );
						delete_option( $timeout . $key );
						++$removed;
					}
					if ( $removed >= self::BATCH ) {
						break;
					}
				}
				break;
			case 'orphan_meta':
				$ids = array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT m.meta_id FROM {$wpdb->postmeta} m LEFT JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE p.ID IS NULL ORDER BY m.meta_id LIMIT %d", self::BATCH ) ) );
				if ( array() !== $ids ) {
					// The IDs are integers read from the table above.
					$removed = (int) $wpdb->query( "DELETE FROM {$wpdb->postmeta} WHERE meta_id IN (" . implode( ',', $ids ) . ')' ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
				}
				break;
		}
		return $removed;
	}

	/**
	 * Ticked items, in run order.
	 *
	 * @param array<string, mixed> $s Module settings.
	 * @return list<string>
	 */
	private static function ticked( array $s ): array {
		return array_values( array_filter( self::ITEMS, static fn( string $item ): bool => ! empty( $s[ $item ] ) ) );
	}

	/**
	 * Posts with more revisions than the limit.
	 *
	 * @param array<string, mixed> $s Module settings.
	 * @return array<int, int> Parent ID => revisions over the limit.
	 */
	private static function revision_parents( array $s ): array {
		global $wpdb;
		$keep = max( 0, (int) ( $s['keep_revisions'] ?? 5 ) );
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT post_parent, COUNT(*) AS n FROM {$wpdb->posts} WHERE post_type = 'revision' AND post_name NOT LIKE %s GROUP BY post_parent HAVING COUNT(*) > %d", '%' . $wpdb->esc_like( '-autosave-v1' ), $keep ) );
		$over = array();
		foreach ( (array) $rows as $row ) {
			$over[ (int) $row->post_parent ] = (int) $row->n - $keep;
		}
		return $over;
	}

	/**
	 * The oldest revisions over the limit, at most one batch.
	 *
	 * @param array<string, mixed> $s Module settings.
	 * @return list<int>
	 */
	private static function revision_batch( array $s ): array {
		global $wpdb;
		$ids = array();
		foreach ( self::revision_parents( $s ) as $parent => $over ) {
			$take = min( $over, self::BATCH - count( $ids ) );
			$rows = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'revision' AND post_parent = %d AND post_name NOT LIKE %s ORDER BY post_date ASC, ID ASC LIMIT %d", $parent, '%' . $wpdb->esc_like( '-autosave-v1' ), $take ) );
			$ids  = array_merge( $ids, array_map( 'intval', $rows ) );
			if ( count( $ids ) >= self::BATCH ) {
				break;
			}
		}
		return $ids;
	}

	/**
	 * Delete posts for good.
	 *
	 * @param array<mixed> $ids Post IDs.
	 * @return int Posts removed.
	 */
	private static function delete_posts( array $ids ): int {
		$removed = 0;
		foreach ( $ids as $id ) {
			$removed += wp_delete_post( (int) $id, true ) ? 1 : 0;
		}
		return $removed;
	}

	/** Local time a week ago, in the format of post_date. */
	private static function auto_draft_cutoff(): string {
		return current_datetime()->modify( '-' . self::AUTO_DRAFT_DAYS . ' days' )->format( 'Y-m-d H:i:s' );
	}

	/**
	 * Unix time before which trashed posts go.
	 *
	 * @param array<string, mixed> $s Module settings.
	 */
	private static function trash_cutoff( array $s ): int {
		return time() - max( 1, (int) ( $s['trash_days'] ?? 30 ) ) * DAY_IN_SECONDS;
	}

	/**
	 * Option name prefixes of transients kept in the options table.
	 *
	 * @return list<string>
	 */
	private static function transient_prefixes(): array {
		// On multisite, site transients live in the network's sitemeta table.
		return is_multisite() ? array( '_transient_' ) : array( '_transient_', '_site_transient_' );
	}
}
