<?php
/**
 * The login attempt table.
 *
 * @package WP_Edits_By_Tuonetti
 */

declare(strict_types=1);

namespace Tuonetti\WPEdits\Modules\LoginProtection;

/**
 * One row per address ("ip") or account ("user", subject = user ID) that
 * failed recently. Kept small: rows idle for 48 hours are purged daily.
 */
final class Store {

	/** Table version; install() runs dbDelta when it changes. */
	private const VERSION = '1';

	/** Option holding the installed table version. */
	public const VERSION_OPTION = 'wpe_tuo_login_db';

	/** Daily purge event. */
	public const PURGE_EVENT = 'wpe_tuo_login_purge';

	/** Rows idle this long are removed. */
	private const IDLE = 2 * DAY_IN_SECONDS;

	/** Integer columns. */
	private const INTS = array( 'fails', 'window_start', 'locked_until', 'lock_count' );

	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'wpe_tuo_login';
	}

	/**
	 * Create the table and schedule the purge.
	 *
	 * @param mixed $settings Module settings (unused).
	 */
	public static function install( mixed $settings = null ): void {
		unset( $settings );
		global $wpdb;
		if ( self::VERSION !== get_option( self::VERSION_OPTION ) ) {
			require_once ABSPATH . 'wp-admin/includes/upgrade.php'; // @phpstan-ignore requireOnce.fileNotFound (WordPress's own file, absent from the analysis stubs.)
			$table   = self::table();
			$collate = $wpdb->get_charset_collate();
			dbDelta(
				"CREATE TABLE {$table} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  kind varchar(8) NOT NULL,
  subject varchar(191) NOT NULL,
  fails int(11) NOT NULL DEFAULT 0,
  window_start int(11) NOT NULL DEFAULT 0,
  locked_until int(11) NOT NULL DEFAULT 0,
  lock_count int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  UNIQUE KEY kind_subject (kind,subject)
) {$collate};"
			);
			update_option( self::VERSION_OPTION, self::VERSION, true );
		}
		if ( false === wp_next_scheduled( self::PURGE_EVENT ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::PURGE_EVENT );
		}
	}

	/**
	 * Stop the purge. The table stays until the plugin itself is uninstalled.
	 *
	 * @param mixed $settings Module settings (unused).
	 */
	public static function uninstall( mixed $settings = null ): void {
		unset( $settings );
		wp_clear_scheduled_hook( self::PURGE_EVENT );
	}

	/**
	 * @return array{id: int, kind: string, subject: string, fails: int, window_start: int, locked_until: int, lock_count: int}|null
	 */
	public static function get( string $kind, string $subject ): ?array {
		global $wpdb;
		$table = self::table();
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE kind = %s AND subject = %s", $kind, $subject ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( ! is_array( $row ) ) {
			return null;
		}
		$out = array(
			'id'      => (int) $row['id'],
			'kind'    => (string) $row['kind'],
			'subject' => (string) $row['subject'],
		);
		foreach ( self::INTS as $column ) {
			$out[ $column ] = (int) $row[ $column ];
		}
		return $out;
	}

	/**
	 * Insert or update the row for kind + subject.
	 *
	 * @param array<string, mixed> $row kind, subject and the integer columns.
	 */
	public static function put( array $row ): void {
		global $wpdb;
		$data = array();
		foreach ( self::INTS as $column ) {
			$data[ $column ] = (int) ( $row[ $column ] ?? 0 );
		}
		$kind    = (string) $row['kind'];
		$subject = (string) $row['subject'];
		if ( null === self::get( $kind, $subject ) ) {
			$wpdb->insert(
				self::table(),
				array(
					'kind'    => $kind,
					'subject' => $subject,
				) + $data,
				array( '%s', '%s', '%d', '%d', '%d', '%d' )
			);
			return;
		}
		$wpdb->update(
			self::table(),
			$data,
			array(
				'kind'    => $kind,
				'subject' => $subject,
			),
			array( '%d', '%d', '%d', '%d' ),
			array( '%s', '%s' )
		);
	}

	public static function delete( string $kind, string $subject ): int {
		global $wpdb;
		return (int) $wpdb->delete(
			self::table(),
			array(
				'kind'    => $kind,
				'subject' => $subject,
			),
			array( '%s', '%s' )
		);
	}

	public static function delete_all(): int {
		global $wpdb;
		return (int) $wpdb->query( 'DELETE FROM ' . self::table() ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- table name only.
	}

	/**
	 * Remove rows with no failure and no lock in the last 48 hours.
	 *
	 * @return int Rows removed.
	 */
	public static function purge(): int {
		global $wpdb;
		$table  = self::table();
		$cutoff = time() - self::IDLE;
		return (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE window_start < %d AND locked_until < %d", $cutoff, $cutoff ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * How many addresses are locked now.
	 */
	public static function locked_count(): int {
		global $wpdb;
		$table = self::table();
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE kind = 'ip' AND locked_until > %d", time() ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}
}
