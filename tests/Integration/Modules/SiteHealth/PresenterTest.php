<?php
declare(strict_types=1);

namespace Tuonetti\WPEdits\Tests\Modules\SiteHealth;

use Tuonetti\WPEdits\Brand;
use Tuonetti\WPEdits\Modules\SiteHealth\Presenter;
use Tuonetti\WPEdits\Modules\SiteHealth\Result;
use Tuonetti\WPEdits\Modules\SiteHealth\Runner;
use Tuonetti\WPEdits\Settings;
use Tuonetti\WPEdits\Tests\TestCase;

/**
 * Who sees what: the dashboard summary, the Site Health screen and the hosted switch.
 */
final class PresenterTest extends TestCase {

	private const ID = 'site_health';

	public function set_up(): void {
		parent::set_up();
		remove_all_filters( 'site_status_tests' );
		remove_all_filters( 'wpe_tuo_dashboard_health' );
		delete_option( Runner::OPTION );
		delete_option( Runner::PHP_OPTION );
		add_filter( 'pre_http_request', static fn() => new \WP_Error( 'http_request_failed', 'no requests in tests' ) );
	}

	/**
	 * @param array<string, mixed> $settings Site health settings.
	 * @param array<string, mixed> $more     Other modules on, id => settings.
	 */
	private function on( array $settings = array(), array $more = array() ): void {
		$this->set_modules( array_merge( array( self::ID ), array_keys( $more ) ), array_merge( array( self::ID => $settings + array( 'hosted_by_tuonetti' => 'no' ) ), $more ) );
		$this->boot( self::ID );
	}

	/**
	 * @param array<string, string> $statuses Check id => status.
	 */
	private function stored( array $statuses ): void {
		$results = array();
		foreach ( $statuses as $id => $status ) {
			$results[ $id ] = ( new Result( $id, $status, 'Label of ' . $id, 'Description of ' . $id ) )->to_array();
		}
		update_option(
			Runner::OPTION,
			array(
				'checked_at' => time(),
				'results'    => $results,
				'alerted'    => array(),
			),
			false
		);
	}

	private function user( string $role ): int {
		$id = self::factory()->user->create( array( 'role' => $role ) );
		wp_set_current_user( $id );
		return $id;
	}

	private function slot(): string {
		return (string) apply_filters( 'wpe_tuo_dashboard_health', '' );
	}

	public function test_clients_see_calm_line_only(): void {
		$this->user( 'editor' );
		$this->on( array( 'hosted_by_tuonetti' => 'yes' ) );
		$this->stored( array( 'php_display_errors' => 'critical', 'email' => 'recommended' ) );

		$html = $this->slot();
		$this->assertStringContainsString( 'Tuonetti monitors this site', $html );
		$this->assertStringNotContainsString( 'Hosting:', $html );
		$this->assertStringNotContainsString( 'Label of', $html );
		$this->assertStringNotContainsString( 'Check now', $html );
	}

	public function test_managers_see_full_results(): void {
		$this->user( 'administrator' );
		$this->on();
		$this->assertStringContainsString( 'not checked yet', $this->slot() );

		$this->stored(
			array(
				'email'              => 'recommended',
				'cron'               => 'recommended',
				'php_display_errors' => 'critical',
				'disk'               => 'recommended',
				'php_opcache'        => 'good',
				'ttfb'               => 'unknown',
			)
		);
		$html = $this->slot();
		$this->assertStringContainsString( 'Hosting: needs attention', $html );
		$this->assertSame( 3, substr_count( $html, 'Label of' ), 'The top three' );
		$this->assertLessThan( strpos( $html, 'Label of email' ), strpos( $html, 'Label of php_display_errors' ), 'Critical first' );
		$this->assertStringNotContainsString( 'Label of php_opcache', $html );
		$this->assertStringContainsString( 'site-health.php', $html );
		$this->assertStringContainsString( 'action=' . Presenter::ACTION, $html );

		$this->stored( array( 'email' => 'good', 'ttfb' => 'unknown' ) );
		$this->assertStringContainsString( 'Hosting: good', $this->slot() );
	}

	public function test_client_mode_hides_results_from_listed_out_admins(): void {
		$listed = $this->user( 'administrator' );
		$other  = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$this->on( array(), array( 'client_mode' => array( 'users' => array( $listed ), 'hide_menus' => array() ) ) );
		$this->stored( array( 'email' => 'recommended' ) );
		$this->assertStringContainsString( 'Hosting:', $this->slot() );
		wp_set_current_user( $other );
		$this->assertStringNotContainsString( 'Hosting:', $this->slot() );
	}

	public function test_core_duplicates_not_added(): void {
		$this->user( 'administrator' );
		$this->on();
		require_once ABSPATH . 'wp-admin/includes/class-wp-site-health.php';
		remove_all_filters( 'site_status_tests' );
		$core = \WP_Site_Health::get_tests();
		$this->boot( self::ID );
		$ours = \WP_Site_Health::get_tests();

		foreach ( array( 'direct', 'async' ) as $kind ) {
			foreach ( $core[ $kind ] as $key => $test ) {
				$this->assertArrayHasKey( $key, $ours[ $kind ], 'Core tests stay' );
			}
		}
		$added = array_diff_key( $ours['direct'], $core['direct'] );
		$this->assertCount( 22, $added );
		foreach ( array_keys( $added ) as $key ) {
			$this->assertStringStartsWith( 'wpe_tuo_', $key );
		}
		$covered_by_core = array( 'php_version', 'https_status', 'loopback_requests', 'page_cache', 'persistent_object_cache', 'autoloaded_options' );
		foreach ( Runner::checks() as $check ) {
			$this->assertNotContains( $check->id(), $covered_by_core );
		}
		$this->assertSame( $core['async'], $ours['async'], 'Nothing slow added to the screen' );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertSame( $core, \WP_Site_Health::get_tests(), 'Non-managers get no extra tests' );
	}

	public function test_unknown_is_not_counted_as_a_problem_on_the_screen(): void {
		$this->user( 'administrator' );
		$this->on();
		$this->stored( array( 'ttfb' => 'unknown' ) );
		require_once ABSPATH . 'wp-admin/includes/class-wp-site-health.php';
		$test   = \WP_Site_Health::get_tests()['direct']['wpe_tuo_ttfb'];
		$result = call_user_func( $test['test'] );
		$this->assertSame( 'good', $result['status'] );
		$this->assertStringContainsString( 'Not checked', $result['label'] );
		$this->assertSame( 'gray', $result['badge']['color'] );
	}

	public function test_move_offer_only_when_host_level_issue_and_not_hosted(): void {
		$this->user( 'administrator' );
		$this->on();
		$this->stored( array( 'php_memory' => 'recommended' ) );
		$this->assertStringContainsString( 'mailto:' . Brand::SUPPORT_EMAIL, $this->slot() );

		$this->stored( array( 'email' => 'recommended', 'php_memory' => 'good', 'ttfb' => 'unknown' ) );
		$this->assertStringNotContainsString( Brand::SUPPORT_EMAIL, $this->slot(), 'Not for a problem the client can fix' );

		$this->stored( array( 'ttfb' => 'critical' ) );
		remove_all_filters( 'wpe_tuo_dashboard_health' );
		$this->on( array( 'hosted_by_tuonetti' => 'yes' ) );
		$this->assertStringNotContainsString( Brand::SUPPORT_EMAIL, $this->slot(), 'Never on sites Tuonetti hosts' );
	}

	public function test_no_move_offer_until_someone_says_who_hosts_the_site(): void {
		$this->user( 'administrator' );
		$this->set_modules( array( self::ID ), array( self::ID => array() ) );
		$this->boot( self::ID );
		$this->stored( array( 'php_memory' => 'critical', 'ttfb' => 'critical' ) );
		$this->assertSame( 'unknown', Settings::catalogue( self::ID )['settings']['hosted_by_tuonetti']['default'] );
		$this->assertStringNotContainsString( Brand::SUPPORT_EMAIL, $this->slot(), 'A site nobody has marked may be one Tuonetti hosts' );
	}

	public function test_move_offer_only_for_administrators(): void {
		$this->user( 'editor' );
		$this->on();
		$this->stored( array( 'php_memory' => 'critical' ) );
		$html = $this->slot();
		$this->assertStringContainsString( 'Tuonetti monitors this site', $html );
		$this->assertStringNotContainsString( Brand::SUPPORT_EMAIL, $html, 'Editors and authors do not choose the host' );

		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$this->set_modules(
			array( self::ID, 'client_mode' ),
			array(
				self::ID      => array( 'hosted_by_tuonetti' => 'no' ),
				'client_mode' => array( 'users' => array( $admin ), 'hide_menus' => array() ),
			)
		);
		$this->user( 'administrator' );
		$this->assertStringContainsString( 'mailto:' . Brand::SUPPORT_EMAIL, $this->slot(), 'The client\'s own administrator sees it' );
	}

	public function test_hosted_switch_only_for_managers(): void {
		$admin  = $this->user( 'administrator' );
		$editor = self::factory()->user->create( array( 'role' => 'editor' ) );
		$this->set_modules( array( self::ID ), array( self::ID => array( 'hosted_by_tuonetti' => 'no' ) ) );

		$this->assertWPError( Presenter::normalize( array( 'hosted_by_tuonetti' => 'yes' ), $editor, true ) );
		$this->assertSame( array( 'hosted_by_tuonetti' => 'yes' ), Presenter::normalize( array( 'hosted_by_tuonetti' => 'yes' ), $admin, true ) );
		$this->assertSame( array( 'hosted_by_tuonetti' => 'no' ), Presenter::normalize( array( 'hosted_by_tuonetti' => 'no' ), $editor, true ), 'Saving without a change is fine' );

		$this->assertTrue( Settings::save_module( self::ID, true, array( 'hosted_by_tuonetti' => 'yes' ), $admin ) );
		$this->assertSame( 'yes', get_option( 'wpe_tuo_options' )['settings'][ self::ID ]['hosted_by_tuonetti'] );

		$other = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$this->set_modules(
			array( self::ID, 'client_mode' ),
			array(
				self::ID      => array( 'hosted_by_tuonetti' => 'yes' ),
				'client_mode' => array( 'users' => array( $admin ), 'hide_menus' => array() ),
			)
		);
		$this->assertWPError( Presenter::normalize( array( 'hosted_by_tuonetti' => 'no' ), $other, true ), 'Client mode: only the allow-list' );
	}

	public function test_advice_shown_with_results_is_for_tuonetti_when_hosted(): void {
		$this->user( 'administrator' );
		$this->on( array( 'hosted_by_tuonetti' => 'yes' ) );
		$facts            = ChecksTest::facts( array( 'php' => array( 'memory_limit' => '128M' ) ) );
		$facts['hosted']  = true;
		$facts['panel']   = 'plesk';
		$result           = Runner::run_check( Runner::check( 'php_memory' ), $facts );
		$this->assertStringContainsString( 'Tuonetti', $result->actions );
		$this->assertStringContainsString( 'PHP Settings', $result->actions );
	}

	public function test_info_says_when_last_checked(): void {
		$this->assertSame( array( 'Not checked yet.' ), Presenter::info() );
		$this->stored( array( 'email' => 'recommended', 'disk' => 'critical' ) );
		$info = implode( ' ', Presenter::info() );
		$this->assertStringContainsString( 'Last checked', $info );
		$this->assertStringContainsString( '1 critical', $info );
	}
}
