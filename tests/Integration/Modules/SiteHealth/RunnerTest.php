<?php
declare(strict_types=1);

namespace Tuonetti\WPEdits\Tests\Modules\SiteHealth;

use Tuonetti\WPEdits\Modules\AdminAlerts\Queue;
use Tuonetti\WPEdits\Modules\AdminBranding\Dashboard;
use Tuonetti\WPEdits\Modules\SiteHealth\Presenter;
use Tuonetti\WPEdits\Modules\SiteHealth\Result;
use Tuonetti\WPEdits\Modules\SiteHealth\Runner;
use Tuonetti\WPEdits\Tests\TestCase;

/**
 * When checks run, where results are kept, and alerts for checks that turn critical.
 */
final class RunnerTest extends TestCase {

	private const ID = 'site_health';

	/** @var list<string> URLs asked for during the test. */
	private array $requests = array();

	public function set_up(): void {
		parent::set_up();
		foreach ( array( 'site_status_tests', 'wpe_tuo_dashboard_health', Runner::EVENT, 'admin_post_' . Presenter::ACTION, 'init' ) as $hook ) {
			remove_all_filters( $hook );
		}
		delete_option( Runner::OPTION );
		delete_option( Runner::PHP_OPTION );
		delete_option( Queue::OPTION );
		delete_option( 'wpe_tuo_env' );
		wp_clear_scheduled_hook( Runner::EVENT );
		$this->requests = array();
		add_filter( 'pre_http_request', array( $this, 'refuse' ), 10, 3 );
	}

	/**
	 * Count every request and answer none of them.
	 *
	 * @param mixed                $pre  Short-circuit value.
	 * @param array<string, mixed> $args Request arguments.
	 * @param string               $url  URL.
	 */
	public function refuse( $pre, $args, $url ): \WP_Error {
		$this->requests[] = $url;
		return new \WP_Error( 'http_request_failed', 'refused in tests' );
	}

	/**
	 * @param array<string, mixed> $settings Site health settings.
	 */
	private function on( array $settings = array(), array $more = array() ): void {
		$this->set_modules( array_merge( array( self::ID ), array_keys( $more ) ), array_merge( array( self::ID => $settings ), $more ) );
		$this->boot( self::ID );
	}

	/**
	 * @param array<string, mixed> $over PHP facts to change.
	 */
	private function php_facts( array $over ): void {
		update_option( Runner::PHP_OPTION, array_merge( ChecksTest::healthy()['php'], array( 'at' => time(), 'sapi' => 'fpm-fcgi' ), $over ), false );
	}

	public function test_network_checks_never_run_on_page_load(): void {
		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin );
		$this->on();
		update_option(
			Runner::OPTION,
			array(
				'checked_at' => time(),
				'results'    => array(
					'ttfb' => ( new Result( 'ttfb', 'critical', 'Slow', 'x' ) )->to_array(),
				),
				'alerted'    => array(),
			),
			false
		);

		ob_start();
		Dashboard::render();
		$html = (string) ob_get_clean();
		$this->assertStringContainsString( 'Hosting: needs attention', $html );

		require_once ABSPATH . 'wp-admin/includes/class-wp-site-health.php';
		$tests = \WP_Site_Health::get_tests();
		foreach ( $tests['direct'] as $key => $test ) {
			if ( str_starts_with( (string) $key, 'wpe_tuo_' ) ) {
				$result = call_user_func( $test['test'] );
				$this->assertSame( $key, $result['test'] );
			}
		}
		$this->assertArrayHasKey( 'wpe_tuo_ttfb', $tests['direct'] );
		$this->assertSame( 'critical', call_user_func( $tests['direct']['wpe_tuo_ttfb']['test'] )['status'], 'Network checks show the stored result' );
		$this->assertSame( array(), $this->requests );
	}

	public function test_run_all_is_the_daily_event_and_stores_results(): void {
		$this->on();
		$this->assertSame( 10, has_action( Runner::EVENT, array( Runner::class, 'run_all' ) ) );
		Runner::schedule();
		$this->assertNotFalse( wp_next_scheduled( Runner::EVENT ) );
		$this->assertSame( 'daily', wp_get_schedule( Runner::EVENT ) );

		$this->php_facts( array() );
		$results = Runner::run_all();
		$this->assertCount( 22, $results );
		$stored = Runner::stored_results();
		$this->assertCount( 22, $stored );
		$this->assertSame( 'unknown', $stored['ttfb']->status, 'Loopback failed, so network checks are unknown' );
		$this->assertCount( 1, $this->requests, 'Only the host check was tried' );
		global $wpdb;
		$autoload = $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", Runner::OPTION ) );
		$this->assertContains( $autoload, array( 'no', 'off' ) );
	}

	public function test_cheap_run_makes_no_requests_and_skips_network_checks(): void {
		$this->php_facts( array() );
		$ids = array_map( static fn( Result $r ): string => $r->id, Runner::run_cheap() );
		$this->assertNotContains( 'ttfb', $ids );
		$this->assertContains( 'php_memory', $ids );
		$this->assertCount( 16, $ids );
		$this->assertSame( array(), $this->requests );
	}

	public function test_cli_uses_php_facts_a_web_request_saw(): void {
		$this->php_facts( array( 'memory_limit' => '64M' ) );
		$this->assertSame( '64M', Runner::php_facts()['memory_limit'] );
		$cheap = array();
		foreach ( Runner::run_cheap() as $result ) {
			$cheap[ $result->id ] = $result;
		}
		$this->assertSame( 'critical', $cheap['php_memory']->status );

		delete_option( Runner::PHP_OPTION );
		$this->assertNull( Runner::php_facts(), 'WP-CLI never trusts its own PHP settings' );
	}

	public function test_capture_reads_this_request(): void {
		$facts = Runner::capture_php();
		$this->assertSame( PHP_VERSION, $facts['version'] );
		$this->assertSame( PHP_SAPI, $facts['sapi'] );
		$this->assertSame( (int) ini_get( 'max_execution_time' ), $facts['max_execution_time'] );
		$this->assertIsArray( $facts['missing_extensions'] );
		$this->assertSame( $facts, get_option( Runner::PHP_OPTION ) );
	}

	public function test_critical_alert_once_and_again_after_recovery(): void {
		$this->on( array(), array( 'admin_alerts' => array( 'events' => array( 'health_critical' ) ) ) );
		$count = static function (): int {
			$n = 0;
			foreach ( Queue::items() as $item ) {
				if ( 'health_critical' === $item['event'] && 'php_display_errors' === ( $item['context']['check'] ?? '' ) ) {
					++$n;
				}
			}
			return $n;
		};

		$this->php_facts( array( 'display_errors' => '1' ) );
		Runner::run_all();
		$this->assertSame( 1, $count() );
		Runner::run_all();
		$this->assertSame( 1, $count(), 'Not every day' );
		$this->assertContains( 'php_display_errors', get_option( Runner::OPTION )['alerted'] );

		$this->php_facts( array( 'display_errors' => '0' ) );
		Runner::run_all();
		$this->assertNotContains( 'php_display_errors', get_option( Runner::OPTION )['alerted'] );

		$this->php_facts( array( 'display_errors' => '1' ) );
		Runner::run_all();
		$this->assertSame( 2, $count(), 'Again after it was good' );
	}

	public function test_check_now_schedules_and_never_runs_inline(): void {
		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin );
		$this->on();
		$this->assertSame( 10, has_action( 'admin_post_' . Presenter::ACTION, array( Presenter::class, 'check_now_request' ) ) );

		$_REQUEST['_wpnonce'] = wp_create_nonce( Presenter::ACTION );
		$location             = $this->redirect_of( array( Presenter::class, 'check_now_request' ) );
		unset( $_REQUEST['_wpnonce'] );

		$this->assertStringContainsString( 'wpe_tuo_health=scheduled', $location );
		$this->assertNotFalse( wp_next_scheduled( Runner::EVENT ) );
		$this->assertSame( array(), $this->requests );
		$this->assertFalse( get_option( Runner::OPTION ), 'Nothing ran yet' );
		$this->assertIsArray( get_option( Runner::PHP_OPTION ), 'PHP settings read from the web request' );
	}

	public function test_check_now_refused_for_non_managers(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->on();
		$_REQUEST['_wpnonce'] = wp_create_nonce( Presenter::ACTION );
		try {
			Presenter::check_now_request();
			$this->fail( 'Expected wp_die' );
		} catch ( \WPDieException $e ) {
			$this->assertFalse( wp_next_scheduled( Runner::EVENT ) );
		} finally {
			unset( $_REQUEST['_wpnonce'] );
		}
	}

	public function test_facts_request_ignores_bad_tokens(): void {
		$_GET[ Runner::FACTS_ARG ] = '0.' . str_repeat( 'a', 64 );
		Runner::facts_request();
		unset( $_GET[ Runner::FACTS_ARG ] );
		$this->assertFalse( get_option( Runner::PHP_OPTION ) );
	}

	public function test_uninstall_removes_results_and_event(): void {
		$this->php_facts( array() );
		Runner::run_all();
		Runner::schedule();
		Runner::uninstall();
		$this->assertFalse( get_option( Runner::OPTION ) );
		$this->assertFalse( get_option( Runner::PHP_OPTION ) );
		$this->assertFalse( wp_next_scheduled( Runner::EVENT ) );
	}
}
