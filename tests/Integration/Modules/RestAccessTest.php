<?php
declare(strict_types=1);

namespace Tuonetti\WPEdits\Tests\Modules;

use Tuonetti\WPEdits\Modules\RestAccess\Counter;
use Tuonetti\WPEdits\Modules\RestAccess\Discovery;
use Tuonetti\WPEdits\Modules\RestAccess\Gate;
use Tuonetti\WPEdits\Options;
use Tuonetti\WPEdits\Tests\TestCase;

final class RestAccessTest extends TestCase {

	private const ID = 'rest_access';

	public function set_up(): void {
		parent::set_up();
		// The gate decides real REST requests only; these tests dispatch in-process.
		add_filter( 'wpe_tuo_rest_gate_applies', '__return_true' );
		add_action(
			'rest_api_init',
			static function (): void {
				foreach ( array( 'blocked-ns/v1' => '/x', 'contact-form-7/v1' => '/contact-forms/(?P<id>\d+)/feedback' ) as $namespace => $route ) {
					register_rest_route(
						$namespace,
						$route,
						array(
							'methods'             => array( 'GET', 'POST' ),
							'callback'            => static fn() => array( 'ok' => true ),
							'permission_callback' => '__return_true',
						)
					);
				}
			}
		);
		Counter::flush(); // Calls refused by earlier tests in this process.
		delete_option( Counter::OPTION );
	}

	public function tear_down(): void {
		$GLOBALS['wp_rest_server'] = null;
		unset( $_GET['ns'], $_GET['decision'], $_REQUEST['ns'], $_REQUEST['decision'], $_REQUEST['_wpnonce'] );
		parent::tear_down();
	}

	/**
	 * @param array<string, mixed> $settings Settings.
	 */
	private function boot_with( array $settings = array() ): void {
		$this->set_modules( array( self::ID ), array( self::ID => $settings ) );
		$this->boot( self::ID );
		$GLOBALS['wp_rest_server'] = null;
		rest_get_server();
	}

	private function status( string $method, string $route ): int {
		$response = rest_get_server()->dispatch( new \WP_REST_Request( $method, $route ) );
		return $response->get_status();
	}

	public function test_namespace_of_normalises(): void {
		$this->assertSame( 'blocked-ns/v1', Gate::namespace_of( '//Blocked-NS/v1/x' ) );
		$this->assertSame( 'blocked-ns/v1', Gate::namespace_of( '/blocked-ns/v1/' ) );
		$this->assertSame( 'solo', Gate::namespace_of( '/solo' ) );
		$this->assertSame( '', Gate::namespace_of( '/' ) );
		$this->assertSame( 'wc/store/v1', Gate::namespace_of( '/wc/store/v1/cart', array( 'wc/store', 'wc/store/v1', 'wp/v2' ) ), 'The longest registered namespace wins' );
	}

	public function test_visitor_blocked_namespace_401(): void {
		$this->boot_with();
		wp_set_current_user( 0 );
		$response = rest_get_server()->dispatch( new \WP_REST_Request( 'GET', '/blocked-ns/v1/x' ) );
		$this->assertSame( 401, $response->get_status() );
		$this->assertSame( 'rest_forbidden', $response->as_error()->get_error_code() );
		$this->assertSame( 401, $this->status( 'GET', '/' ), 'The index lists every plugin' );
	}

	public function test_visitor_allowed_map_namespace_200(): void {
		$this->boot_with();
		wp_set_current_user( 0 );
		$this->assertSame( 401, $this->status( 'POST', '/contact-form-7/v1/contact-forms/5/feedback' ), 'Not while the plugin is inactive' );
		add_filter( 'pre_option_active_plugins', static fn() => array( 'contact-form-7/wp-contact-form-7.php' ) );
		$this->assertSame( 200, $this->status( 'POST', '/contact-form-7/v1/contact-forms/5/feedback' ) );
		$this->assertSame( 200, $this->status( 'GET', '/oembed/1.0' ) );
	}

	public function test_allow_and_block_lists(): void {
		$this->boot_with( array( 'allow' => array( 'Blocked-NS/v1' ), 'block' => array( 'oembed' ) ) );
		wp_set_current_user( 0 );
		$this->assertSame( 200, $this->status( 'GET', '/blocked-ns/v1/x' ) );
		$this->assertSame( 401, $this->status( 'GET', '/oembed/1.0' ), 'Block wins over the defaults' );
	}

	public function test_logged_in_never_restricted_in_allowlist_mode(): void {
		$this->boot_with();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertSame( 200, $this->status( 'GET', '/blocked-ns/v1/x' ) );
	}

	public function test_users_route_closed_even_though_wp_v2_open(): void {
		self::factory()->post->create( array( 'post_status' => 'publish' ) );
		$this->boot_with();
		wp_set_current_user( 0 );
		$this->assertSame( 200, $this->status( 'GET', '/wp/v2/posts' ) );
		$this->assertSame( 401, $this->status( 'GET', '/wp/v2/users' ) );
		$this->assertSame( 401, $this->status( 'GET', '/wp/v2/users/1' ) );
		$this->assertSame( 401, $this->status( 'POST', '/wp/v2/posts' ), 'Visitors only read wp/v2' );
	}

	public function test_internal_calls_while_a_page_renders_are_not_gated(): void {
		remove_filter( 'wpe_tuo_rest_gate_applies', '__return_true' );
		$this->boot_with();
		wp_set_current_user( 0 );
		$this->assertSame( 200, $this->status( 'GET', '/blocked-ns/v1/x' ) );
	}

	public function test_counts_buffered_one_write_per_request_and_capped(): void {
		$today = wp_date( 'Y-m-d' );
		$old   = wp_date( 'Y-m-d', time() - 8 * DAY_IN_SECONDS );
		update_option(
			Counter::OPTION,
			array(
				$old   => array( 'x/v1' => 5 ),
				$today => array( 'capped/v1' => Counter::CAP - 1 ),
			),
			false
		);
		$writes = 0;
		add_action(
			'update_option_' . Counter::OPTION,
			static function () use ( &$writes ) {
				++$writes;
			}
		);
		$this->boot_with();
		wp_set_current_user( 0 );
		$this->status( 'GET', '/blocked-ns/v1/x' );
		$this->status( 'POST', '/blocked-ns/v1/x' );
		for ( $i = 0; $i < 5; $i++ ) {
			Counter::hit( 'capped/v1' );
		}
		$this->assertSame( 0, $writes, 'Nothing written before shutdown' );
		$this->assertNotFalse( has_action( 'shutdown', array( Counter::class, 'flush' ) ) );
		Counter::flush();
		Counter::flush();
		$this->assertSame( 1, $writes );
		$counts = get_option( Counter::OPTION );
		$this->assertSame( 2, $counts[ $today ]['blocked-ns/v1'] );
		$this->assertSame( Counter::CAP, $counts[ $today ]['capped/v1'] );
		$this->assertArrayNotHasKey( $old, $counts, 'Only 7 days are kept' );
		$this->assertArrayNotHasKey( Counter::OPTION, wp_load_alloptions() );
	}

	public function test_new_namespace_notice_and_decision_buttons(): void {
		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin );
		$this->boot_with();
		Discovery::run();
		$seen = get_option( Discovery::OPTION );
		$this->assertArrayHasKey( 'blocked-ns/v1', $seen );
		$this->assertSame( 'core', $seen['wp/v2']['owner'] );

		ob_start();
		Discovery::notice();
		$html = (string) ob_get_clean();
		$this->assertStringContainsString( 'blocked-ns/v1', $html );
		$this->assertStringNotContainsString( 'wp/v2', $html );
		$this->assertMatchesRegularExpression( '#admin-post\.php\?action=wpe_tuo_rest_decide&(\#038;|amp;)ns=blocked-ns%2Fv1&(\#038;|amp;)decision=allow&(\#038;|amp;)_wpnonce=[0-9a-f]+#', $html );
		$this->assertMatchesRegularExpression( '#decision=block#', $html );

		$_GET['ns']           = 'blocked-ns/v1';
		$_REQUEST['ns']       = 'blocked-ns/v1';
		$_GET['decision']     = 'allow';
		$_REQUEST['decision'] = 'allow';
		try {
			Discovery::decide();
			$this->fail( 'Decided without a nonce' );
		} catch ( \WPDieException $e ) {
			$this->assertSame( array(), Options::settings( self::ID )['allow'] );
		}
		$_REQUEST['_wpnonce'] = wp_create_nonce( Discovery::ACTION . '_blocked-ns/v1' );
		$this->redirect_of( array( Discovery::class, 'decide' ) );
		$this->assertSame( array( 'blocked-ns/v1' ), Options::settings( self::ID )['allow'] );
		ob_start();
		Discovery::notice();
		$this->assertStringNotContainsString( 'blocked-ns/v1', (string) ob_get_clean() );
	}

	public function test_legacy_modes_match_1_1_0(): void {
		$this->boot_with( array( 'mode' => 'logged_in' ) );
		wp_set_current_user( 0 );
		$error = apply_filters( 'rest_authentication_errors', null );
		$this->assertInstanceOf( \WP_Error::class, $error );
		$this->assertSame( 'rest_forbidden', $error->get_error_code() );
		$this->assertSame( 401, $error->get_error_data()['status'] );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertNull( apply_filters( 'rest_authentication_errors', null ) );

		$this->_restore_hooks();
		$this->_backup_hooks();
		$this->boot_with( array( 'mode' => 'admins' ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$error = apply_filters( 'rest_authentication_errors', null );
		$this->assertSame( 403, $error->get_error_data()['status'] );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertNull( apply_filters( 'rest_authentication_errors', null ) );
		$earlier = new \WP_Error( 'earlier', 'x' );
		$this->assertSame( $earlier, apply_filters( 'rest_authentication_errors', $earlier ), 'An earlier error is kept' );
	}
}
