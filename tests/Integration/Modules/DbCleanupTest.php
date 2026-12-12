<?php
declare(strict_types=1);

namespace Tuonetti\WPEdits\Tests\Modules;

use Tuonetti\WPEdits\Admin\Fields;
use Tuonetti\WPEdits\ModuleIndex;
use Tuonetti\WPEdits\Modules\DbCleanup\Cleaner;
use Tuonetti\WPEdits\Modules\DbCleanup\Report;
use Tuonetti\WPEdits\Settings;
use Tuonetti\WPEdits\Tests\TestCase;

final class DbCleanupTest extends TestCase {

	private const ID = 'db_cleanup';

	/** Every item off; tests tick what they need. */
	private const NONE = array(
		'revisions'      => false,
		'keep_revisions' => 5,
		'auto_drafts'    => false,
		'trash'          => false,
		'trash_days'     => 30,
		'transients'     => false,
		'orphan_meta'    => false,
	);

	/**
	 * A post with $n revisions, oldest first.
	 *
	 * @return array{int, list<int>} Parent ID and revision IDs.
	 */
	private function post_with_revisions( int $n ): array {
		$parent = self::factory()->post->create();
		$ids    = array();
		for ( $i = 1; $i <= $n; $i++ ) {
			$ids[] = self::factory()->post->create(
				array(
					'post_type'   => 'revision',
					'post_status' => 'inherit',
					'post_parent' => $parent,
					'post_name'   => "{$parent}-revision-v1",
					'post_date'   => sprintf( '2026-01-%02d 10:00:00', $i ),
				)
			);
		}
		return array( $parent, $ids );
	}

	private function revision_ids( int $parent ): array {
		global $wpdb;
		return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'revision' AND post_parent = %d ORDER BY ID", $parent ) ) );
	}

	public function test_counts_match_what_run_deletes(): void {
		[ $parent, $ids ] = $this->post_with_revisions( 8 );
		$this->post_with_revisions( 4 );
		$s = array( 'revisions' => true ) + self::NONE;
		$this->assertSame( 3, Cleaner::counts( $s )['revisions'] );
		$this->assertSame( 3, Cleaner::run( $s )['revisions'] );
		$this->assertSame( array_slice( $ids, 3 ), $this->revision_ids( $parent ), 'The newest five stay' );
		$this->assertSame( 0, Cleaner::counts( $s )['revisions'] );
	}

	public function test_autosaves_are_not_counted_as_revisions(): void {
		[ $parent ] = $this->post_with_revisions( 5 );
		self::factory()->post->create(
			array(
				'post_type'   => 'revision',
				'post_status' => 'inherit',
				'post_parent' => $parent,
				'post_name'   => "{$parent}-autosave-v1",
			)
		);
		$this->assertSame( 0, Cleaner::counts( array( 'revisions' => true ) + self::NONE )['revisions'] );
	}

	public function test_trash_older_than_days_only(): void {
		$old = self::factory()->post->create( array( 'post_status' => 'trash' ) );
		$new = self::factory()->post->create( array( 'post_status' => 'trash' ) );
		update_post_meta( $old, '_wp_trash_meta_time', time() - 40 * DAY_IN_SECONDS );
		update_post_meta( $new, '_wp_trash_meta_time', time() - 5 * DAY_IN_SECONDS );
		$s = array( 'trash' => true ) + self::NONE;
		$this->assertSame( 1, Cleaner::counts( $s )['trash'] );
		$this->assertSame( 1, Cleaner::run( $s )['trash'] );
		$this->assertNull( get_post( $old ) );
		$this->assertNotNull( get_post( $new ) );
	}

	public function test_old_auto_drafts_only(): void {
		$old = self::factory()->post->create(
			array(
				'post_status' => 'auto-draft',
				'post_date'   => current_datetime()->modify( '-10 days' )->format( 'Y-m-d H:i:s' ),
			)
		);
		$new = self::factory()->post->create( array( 'post_status' => 'auto-draft' ) );
		$s   = array( 'auto_drafts' => true ) + self::NONE;
		$this->assertSame( 1, Cleaner::counts( $s )['auto_drafts'] );
		$this->assertSame( 1, Cleaner::run( $s )['auto_drafts'] );
		$this->assertNull( get_post( $old ) );
		$this->assertNotNull( get_post( $new ) );
	}

	public function test_expired_transients_only(): void {
		set_transient( 'wpe_test_old', 'x', 60 );
		set_transient( 'wpe_test_new', 'y', 3600 );
		update_option( '_transient_timeout_wpe_test_old', time() - 10, false );
		$s = array( 'transients' => true ) + self::NONE;
		$this->assertSame( 1, Cleaner::counts( $s )['transients'] );
		$this->assertSame( 1, Cleaner::run( $s )['transients'] );
		$this->assertFalse( get_option( '_transient_wpe_test_old' ) );
		$this->assertFalse( get_option( '_transient_timeout_wpe_test_old' ) );
		$this->assertSame( 'y', get_transient( 'wpe_test_new' ) );
	}

	public function test_orphan_meta_only_when_ticked(): void {
		global $wpdb;
		$wpdb->insert(
			$wpdb->postmeta,
			array(
				'post_id'    => 987654,
				'meta_key'   => 'left_behind', // phpcs:ignore WordPress.DB.SlowDBQuery
				'meta_value' => '1', // phpcs:ignore WordPress.DB.SlowDBQuery
			)
		);
		$kept = self::factory()->post->create();
		update_post_meta( $kept, 'still_used', '1' );

		$this->assertArrayNotHasKey( 'orphan_meta', Cleaner::counts( self::NONE ) );
		$this->assertSame( array(), Cleaner::run( self::NONE ) );
		$this->assertSame( '1', $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE post_id = 987654" ) );

		$s = array( 'orphan_meta' => true ) + self::NONE;
		$this->assertSame( 1, Cleaner::counts( $s )['orphan_meta'] );
		$this->assertSame( 1, Cleaner::run( $s )['orphan_meta'] );
		$this->assertSame( '0', $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE post_id = 987654" ) );
		$this->assertSame( '1', get_post_meta( $kept, 'still_used', true ) );
	}

	public function test_run_respects_batches_and_budget(): void {
		$date = current_datetime()->modify( '-10 days' )->format( 'Y-m-d H:i:s' );
		for ( $i = 0; $i < Cleaner::BATCH + 5; $i++ ) {
			self::factory()->post->create(
				array(
					'post_status' => 'auto-draft',
					'post_date'   => $date,
				)
			);
		}
		wp_clear_scheduled_hook( Cleaner::EVENT );
		$s       = array( 'auto_drafts' => true ) + self::NONE;
		$deleted = Cleaner::run( $s, 0 );
		$this->assertLessThanOrEqual( Cleaner::BATCH, $deleted['auto_drafts'] );
		$this->assertSame( 5, Cleaner::counts( $s )['auto_drafts'] );
		$this->assertNotFalse( wp_next_scheduled( Cleaner::EVENT ), 'Reschedules itself to finish' );
	}

	public function test_weekly_event_follows_the_module(): void {
		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin );
		$this->set_modules( array() );
		wp_clear_scheduled_hook( Cleaner::EVENT );
		$this->assertTrue( Settings::save_module( self::ID, true, array(), $admin ) );
		$this->assertSame( 'weekly', wp_get_schedule( Cleaner::EVENT ) );
		$this->assertTrue( Settings::save_module( self::ID, false, array(), $admin ) );
		$this->assertFalse( wp_next_scheduled( Cleaner::EVENT ) );
	}

	public function test_event_runs_cleanup_and_stores_report(): void {
		[ $parent ] = $this->post_with_revisions( 7 );
		$this->set_modules( array( self::ID ), array( self::ID => array( 'keep_revisions' => 5 ) ) );
		$this->boot( self::ID );
		do_action( Cleaner::EVENT );
		$this->assertCount( 5, $this->revision_ids( $parent ) );
		$report = get_option( Report::OPTION );
		$this->assertSame( 2, $report['deleted']['revisions'] );
		$this->assertArrayNotHasKey( Report::OPTION, wp_load_alloptions(), 'Not autoloaded' );
	}

	public function test_largest_autoloaded_options(): void {
		add_filter( 'pre_option_active_plugins', static fn() => array( 'big-plugin/big-plugin.php' ), 20 );
		update_option( 'big_plugin_cache', str_repeat( 'x', 300000 ), true );
		update_option( 'not_autoloaded_huge', str_repeat( 'y', 400000 ), false );
		$top = Report::largest_autoload( 3 );
		$this->assertCount( 3, $top );
		$this->assertSame( 'big_plugin_cache', $top[0]['name'] );
		$this->assertSame( 300000, $top[0]['bytes'] );
		$this->assertSame( 'plugin:big-plugin', $top[0]['owner'] );
		$this->assertNotContains( 'not_autoloaded_huge', array_column( $top, 'name' ) );
	}

	public function test_nothing_runs_on_settings_page_load(): void {
		[ $parent ] = $this->post_with_revisions( 8 );
		$this->set_modules( array( self::ID ), array( self::ID => array( 'keep_revisions' => 5 ) ) );
		ob_start();
		Fields::card( self::ID, ModuleIndex::get( self::ID ), Settings::catalogue( self::ID ), true, \Tuonetti\WPEdits\Options::settings( self::ID ) );
		$html = (string) ob_get_clean();
		$this->assertStringContainsString( 'Revisions over the limit: 3', $html );
		$this->assertCount( 8, $this->revision_ids( $parent ) );
	}
}
