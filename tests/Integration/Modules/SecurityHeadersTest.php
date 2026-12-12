<?php
declare(strict_types=1);

namespace Tuonetti\WPEdits\Tests\Modules;

use Tuonetti\WPEdits\Environment;
use Tuonetti\WPEdits\ModuleIndex;
use Tuonetti\WPEdits\Modules\SecurityHeaders\CspCollector;
use Tuonetti\WPEdits\Modules\SecurityHeaders\Headers;
use Tuonetti\WPEdits\Settings;
use Tuonetti\WPEdits\Signer;
use Tuonetti\WPEdits\Tests\TestCase;

final class SecurityHeadersTest extends TestCase {

	private const ID = 'security_headers';

	private const ROUTE = '/wpe-tuo/v1/csp-report';

	private const STARTING_POLICY = "default-src 'self'; img-src 'self' data: https:; style-src 'self' 'unsafe-inline' https:; script-src 'self' 'unsafe-inline' https:; font-src 'self' data: https:; connect-src 'self' https:; frame-src https:; object-src 'none'; base-uri 'self'; form-action 'self' https:";

	public function set_up(): void {
		parent::set_up();
		$GLOBALS['wp_rest_server'] = null;
		unset( $_GET['wpe_tuo_probe'] );
	}

	public function tear_down(): void {
		$GLOBALS['wp_rest_server'] = null;
		unset( $_GET['wpe_tuo_probe'], $_SERVER['REMOTE_ADDR'] );
		parent::tear_down();
	}

	/** @return array<string, mixed> */
	private function defaults( array $over = array() ): array {
		return array_merge( ModuleIndex::get( self::ID )['defaults'], $over );
	}

	/** @return array<string, mixed> A checked environment. */
	private function env( ?array $present, bool $https = true ): array {
		return array_merge(
			Environment::get(),
			array(
				'headers_present' => $present,
				'https'           => $https,
				'loopback'        => null === $present ? 'challenge' : 'ok',
				'checked_at'      => time(),
			)
		);
	}

	private function on( array $settings = array(), array $also = array() ): void {
		$this->set_modules( array_merge( array( self::ID ), $also ), array( self::ID => $settings ) );
		foreach ( array_merge( array( self::ID ), $also ) as $id ) {
			$this->boot( $id );
		}
	}

	/** @return array<string, mixed> Routes of a fresh REST server. */
	private function routes(): array {
		$GLOBALS['wp_rest_server'] = null;
		return rest_get_server()->get_routes();
	}

	private function report( string $body, string $ip = '203.0.113.9', string $type = 'application/csp-report' ): \WP_REST_Response {
		$_SERVER['REMOTE_ADDR'] = $ip;
		$request                = new \WP_REST_Request( 'POST', self::ROUTE );
		$request->set_header( 'Content-Type', $type );
		$request->set_body( $body );
		return rest_do_request( $request );
	}

	private function csp_report( string $directive = 'script-src-elem', string $blocked = 'https://cdn.example.com/x.js' ): string {
		return (string) wp_json_encode(
			array(
				'csp-report' => array(
					'document-uri'       => 'https://site.example/',
					'effective-directive' => $directive,
					'violated-directive' => $directive,
					'blocked-uri'        => $blocked,
				),
			)
		);
	}

	public function test_adds_only_missing_headers(): void {
		$this->assertSame( self::STARTING_POLICY, $this->defaults()['csp_policy'], 'The starting policy' );
		$this->assertSame(
			array(
				'X-Content-Type-Options' => 'nosniff',
				'Referrer-Policy'        => 'strict-origin-when-cross-origin',
				'Permissions-Policy'     => 'camera=(), microphone=(), geolocation=(), payment=()',
			),
			Headers::planned( $this->defaults(), $this->env( array( 'x-frame-options', 'content-type' ) ), false )
		);
		$this->assertSame( 'SAMEORIGIN', Headers::planned( $this->defaults(), $this->env( array() ), false )['X-Frame-Options'] );
		$this->assertSame( 'DENY', Headers::planned( $this->defaults( array( 'frames' => 'deny' ) ), $this->env( array() ), false )['X-Frame-Options'] );
		$off = $this->defaults(
			array(
				'nosniff'     => false,
				'referrer'    => 'off',
				'frames'      => 'off',
				'permissions' => '',
			)
		);
		$this->assertSame( array(), Headers::planned( $off, $this->env( array() ), true ), 'Every choice off: nothing' );
	}

	public function test_unknown_loopback_adds_nothing(): void {
		$this->assertSame( array(), Headers::planned( $this->defaults(), $this->env( null ), false ), 'Blocked or challenged check: nothing' );
		$forced = Headers::planned( $this->defaults( array( 'add_when_unknown' => true ) ), $this->env( null ), false );
		$this->assertSame( array( 'X-Content-Type-Options', 'Referrer-Policy', 'X-Frame-Options', 'Permissions-Policy' ), array_keys( $forced ) );

		delete_option( Environment::OPTION );
		$this->on();
		$this->assertSame( array(), Headers::for_request( $this->defaults() ), 'Never checked: nothing' );
		$this->assertNotFalse( wp_next_scheduled( Environment::EVENT ), 'The host check is scheduled' );
	}

	public function test_probe_request_gets_no_headers(): void {
		update_option( Environment::OPTION, $this->env( array() ), false );
		$this->assertNotSame( array(), Headers::for_request( $this->defaults() ) );

		$_GET['wpe_tuo_probe'] = Signer::sign( 'probe', 'home', time() + 60 );
		$this->assertSame( array(), Headers::for_request( $this->defaults() ), 'The host check sees only what the server sends' );

		foreach ( array( Signer::sign( 'probe', 'home', time() - 1 ), Signer::sign( 'preview', 'home', time() + 60 ), '1.' . str_repeat( 'a', 64 ), array( 'x' ) ) as $forged ) {
			$_GET['wpe_tuo_probe'] = $forged;
			$this->assertNotSame( array(), Headers::for_request( $this->defaults() ), 'An expired, foreign or forged token changes nothing' );
		}
	}

	public function test_hsts_only_on_https_and_confirmed(): void {
		$s = $this->defaults( array( 'hsts' => '300' ) );
		$this->assertArrayNotHasKey( 'Strict-Transport-Security', Headers::planned( $s, $this->env( array(), true ), false ), 'Not over http' );
		$this->assertArrayNotHasKey( 'Strict-Transport-Security', Headers::planned( $s, $this->env( array(), false ), true ), 'Not before the site address is https' );
		$this->assertArrayNotHasKey( 'Strict-Transport-Security', Headers::planned( $s, $this->env( array( 'strict-transport-security' ), true ), true ), 'Not when the server sends it' );
		$this->assertArrayNotHasKey( 'Strict-Transport-Security', Headers::planned( $this->defaults(), $this->env( array(), true ), true ), 'Off by default' );
		$this->assertSame( 'max-age=300', Headers::planned( $s, $this->env( array(), true ), true )['Strict-Transport-Security'] );
		$this->assertSame(
			'max-age=31536000; includeSubDomains',
			Headers::planned( $this->defaults( array( 'hsts' => '31536000', 'hsts_subdomains' => true ) ), $this->env( array(), true ), true )['Strict-Transport-Security'],
			'Never preload'
		);
	}

	public function test_csp_report_only_then_enforced_with_frame_ancestors(): void {
		$report_only = Headers::planned( $this->defaults( array( 'csp' => 'report_only' ) ), $this->env( array() ), false );
		$this->assertArrayNotHasKey( 'Content-Security-Policy', $report_only );
		$this->assertSame(
			self::STARTING_POLICY . "; frame-ancestors 'self'; report-uri " . rest_url( 'wpe-tuo/v1/csp-report' ),
			$report_only['Content-Security-Policy-Report-Only']
		);
		$enforced = Headers::planned( $this->defaults( array( 'csp' => 'enforce', 'frames' => 'deny' ) ), $this->env( array() ), false );
		$this->assertStringContainsString( "frame-ancestors 'none'", $enforced['Content-Security-Policy'] );
		$no_frames = Headers::planned( $this->defaults( array( 'csp' => 'enforce', 'frames' => 'off' ) ), $this->env( array() ), false );
		$this->assertStringNotContainsString( 'frame-ancestors', $no_frames['Content-Security-Policy'] );
		$this->assertArrayNotHasKey( 'Content-Security-Policy', Headers::planned( $this->defaults( array( 'csp' => 'enforce' ) ), $this->env( array( 'content-security-policy-report-only' ) ), false ), 'The server has a policy of its own' );
		$this->assertArrayNotHasKey( 'Content-Security-Policy', Headers::planned( $this->defaults( array( 'csp' => 'enforce', 'csp_policy' => '' ) ), $this->env( array() ), false ), 'An empty policy sends nothing' );
	}

	public function test_collector_rate_limited_and_size_capped(): void {
		$this->on( array( 'csp' => 'report_only' ) );
		$this->routes();
		for ( $i = 1; $i <= 30; $i++ ) {
			$this->assertSame( 204, $this->report( $this->csp_report() )->get_status(), "Report {$i}" );
		}
		$this->assertSame( 429, $this->report( $this->csp_report() )->get_status(), 'The 31st report in a minute' );
		$this->assertSame( 204, $this->report( $this->csp_report(), '198.51.100.7' )->get_status(), 'Another address has its own limit' );
		$this->assertSame( 413, $this->report( str_repeat( 'x', 9 * 1024 ), '198.51.100.8' )->get_status(), 'A 9 KB body' );
		$this->assertSame( 400, $this->report( 'not json', '198.51.100.9' )->get_status() );

		$reporting_api = (string) wp_json_encode(
			array(
				array(
					'type' => 'csp-violation',
					'body' => array(
						'effectiveDirective' => 'img-src',
						'blockedURL'         => 'inline',
					),
				),
			)
		);
		$this->assertSame( 204, $this->report( $reporting_api, '198.51.100.10', 'application/reports+json' )->get_status() );

		$get = rest_do_request( new \WP_REST_Request( 'GET', self::ROUTE ) );
		$this->assertNotSame( 204, $get->get_status(), 'POST only' );

		$counts = get_option( CspCollector::OPTION );
		$this->assertSame(
			array(
				'script-src-elem|cdn.example.com' => 31,
				'img-src|inline'                  => 1,
			),
			$counts
		);
		$this->assertSame( 'no', wp_load_alloptions()[ CspCollector::OPTION ] ?? 'no', 'Not autoloaded' );
	}

	public function test_report_keys_capped_at_200(): void {
		for ( $i = 1; $i <= 210; $i++ ) {
			CspCollector::record( 'script-src', "https://host{$i}.example.com/a.js" );
		}
		CspCollector::record( 'script-src', 'https://host1.example.com/b.js' );
		$counts = get_option( CspCollector::OPTION );
		$this->assertCount( 200, $counts );
		$this->assertSame( 2, $counts['script-src|host1.example.com'], 'Known keys keep counting' );
		CspCollector::record( "script-src\nX-Evil: 1", 'javascript:<b>' );
		$this->assertCount( 200, get_option( CspCollector::OPTION ) );
	}

	public function test_collector_absent_when_csp_off(): void {
		$this->on();
		$this->assertArrayNotHasKey( self::ROUTE, $this->routes(), 'CSP off: no route' );
		$this->assertNotContains( 'wpe-tuo/v1', rest_get_server()->get_namespaces() );
		$this->on( array( 'csp' => 'report_only' ) );
		$this->assertArrayHasKey( self::ROUTE, $this->routes() );
	}

	public function test_report_route_open_to_visitors_under_rest_access(): void {
		$this->on( array( 'csp' => 'report_only' ), array( 'rest_access' ) );
		add_filter( 'wpe_tuo_rest_gate_applies', '__return_true' );
		wp_set_current_user( 0 );
		$this->routes();
		$this->assertSame( 204, $this->report( $this->csp_report() )->get_status() );
		$_SERVER['REMOTE_ADDR'] = '203.0.113.20';
		$this->assertSame( 401, rest_do_request( new \WP_REST_Request( 'GET', '/wp/v2/users' ) )->get_status(), 'The gate still works' );
	}

	public function test_permissions_value_validated(): void {
		$this->assertWPError( Settings::validate( self::ID, array( 'permissions' => 'camera=(); <script>' ) ) );
		$this->assertWPError( Settings::validate( self::ID, array( 'permissions' => "camera=()\r\nX-Evil: 1" ) ) );
		$this->assertIsArray( Settings::validate( self::ID, array( 'permissions' => 'camera=(), geolocation=(self "https://maps.example.com"), fullscreen=*' ) ) );
		$this->assertIsArray( Settings::validate( self::ID, array( 'permissions' => '' ) ) );
		foreach ( array( "default-src 'self'\nX-Evil: 1", "default-src 'self'; report-uri https://evil.example", "default-src 'self', script-src *", "default-src 'self'; frame-ancestors *" ) as $bad ) {
			$this->assertWPError( Settings::validate( self::ID, array( 'csp_policy' => $bad ) ), $bad );
		}
		$this->assertIsArray( Settings::validate( self::ID, array( 'csp_policy' => self::STARTING_POLICY ) ) );
	}

	public function test_changing_the_policy_clears_old_reports(): void {
		$this->set_modules( array() );
		$this->assertTrue( Settings::save_module( self::ID, true, array( 'csp' => 'report_only' ), 1 ) );
		update_option( CspCollector::OPTION, array( 'script-src|cdn.example.com' => 3 ), false );
		$this->assertTrue( Settings::save_module( self::ID, true, array( 'csp' => 'report_only', 'nosniff' => false ), 1 ) );
		$this->assertSame( array( 'script-src|cdn.example.com' => 3 ), get_option( CspCollector::OPTION ), 'Same policy: reports kept' );
		$this->assertTrue( Settings::save_module( self::ID, true, array( 'csp_policy' => "default-src 'self' https:" ), 1 ) );
		$this->assertFalse( get_option( CspCollector::OPTION ), 'New policy: old reports no longer apply' );
	}
}
