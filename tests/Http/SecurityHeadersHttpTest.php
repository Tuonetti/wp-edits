<?php
declare(strict_types=1);

namespace Tuonetti\WPEdits\Tests\Http;

/**
 * Security headers on a real site: front end and login, never on the host check's own request.
 */
final class SecurityHeadersHttpTest extends HttpTestCase {

	protected function setUp(): void {
		parent::setUp();
		$this->env( array( 'content-type', 'x-powered-by' ) );
	}

	protected function tearDown(): void {
		$this->set_modules( array() );
		$this->wp( 'option', 'delete', 'wpe_tuo_env' );
		$this->wp_result( 'option', 'delete', 'wpe_tuo_csp_reports' );
		parent::tearDown();
	}

	/** Store a host check result. */
	private function env( ?array $present ): void {
		$env = array(
			'loopback'        => null === $present ? 'challenge' : 'ok',
			'headers_present' => $present,
			'https'           => false,
			'checked_at'      => time(),
		);
		$this->wp( 'option', 'update', 'wpe_tuo_env', (string) json_encode( $env ), '--format=json' );
	}

	public function test_headers_on_front_and_login_never_on_the_host_check(): void {
		$this->set_modules( array( 'security_headers' ) );
		$front = $this->get( '/' );
		$this->assertSame( array( 'nosniff' ), $front->headers['x-content-type-options'] ?? null );
		$this->assertSame( array( 'strict-origin-when-cross-origin' ), $front->headers['referrer-policy'] ?? null );
		$this->assertSame( array( 'SAMEORIGIN' ), $front->headers['x-frame-options'] ?? null );
		$this->assertSame( array( 'camera=(), microphone=(), geolocation=(), payment=()' ), $front->headers['permissions-policy'] ?? null );
		$this->assertArrayNotHasKey( 'strict-transport-security', $front->headers, 'Never over http' );

		$login = $this->get( '/wp-login.php' );
		$this->assertSame( 200, $login->status );
		$this->assertSame( array( 'nosniff' ), $login->headers['x-content-type-options'] ?? null );
		$this->assertCount( 1, $login->headers['x-frame-options'] ?? array(), 'One frame header, not core\'s and ours' );

		$token = $this->wp( 'eval', 'echo Tuonetti\WPEdits\Signer::sign( "probe", "home", time() + 60 );' );
		$probe = $this->get( '/?wpe_tuo_probe=' . rawurlencode( $token ) );
		$this->assertArrayNotHasKey( 'x-content-type-options', $probe->headers );
		$this->assertArrayNotHasKey( 'permissions-policy', $probe->headers );

		$forged = $this->get( '/?wpe_tuo_probe=1.' . str_repeat( 'a', 64 ) );
		$this->assertSame( array( 'nosniff' ), $forged->headers['x-content-type-options'] ?? null, 'A forged token changes nothing' );
	}

	public function test_only_missing_headers_and_nothing_when_unknown(): void {
		$this->set_modules( array( 'security_headers' ) );
		$this->env( array( 'x-frame-options', 'referrer-policy' ) );
		$r = $this->get( '/' );
		$this->assertArrayNotHasKey( 'x-frame-options', $r->headers, 'The server sends it already' );
		$this->assertArrayNotHasKey( 'referrer-policy', $r->headers );
		$this->assertArrayHasKey( 'x-content-type-options', $r->headers );

		$this->env( null );
		$r = $this->get( '/' );
		$this->assertArrayNotHasKey( 'x-content-type-options', $r->headers, 'Challenged host check: nothing added' );
		$this->assertArrayNotHasKey( 'permissions-policy', $r->headers );
	}

	public function test_csp_reports_arrive_from_visitors_even_behind_rest_access(): void {
		$this->set_modules( array( 'security_headers', 'rest_access' ), array( 'security_headers' => array( 'csp' => 'report_only' ) ) );
		$policy = (string) ( $this->get( '/' )->headers['content-security-policy-report-only'][0] ?? '' );
		$this->assertStringContainsString( "object-src 'none'", $policy );
		$this->assertStringContainsString( "frame-ancestors 'self'", $policy );
		$this->assertStringContainsString( 'report-uri http://127.0.0.1:' . self::$env['port'] . '/wp-json/wpe-tuo/v1/csp-report', $policy );

		$report = (string) json_encode(
			array(
				'csp-report' => array(
					'violated-directive' => 'script-src-elem',
					'blocked-uri'        => 'https://cdn.example.com/x.js',
				),
			)
		);
		$headers = array(
			'Content-Type'       => 'application/csp-report',
			'X-Test-Remote-Addr' => '203.0.113.' . random_int( 1, 254 ), // Differs between runs, so the per-address minute limit never carries over.
		);
		$this->assertSame( 204, $this->post( '/wp-json/wpe-tuo/v1/csp-report', $report, $headers )->status );
		$counts = (array) json_decode( $this->wp( 'option', 'get', 'wpe_tuo_csp_reports', '--format=json' ), true );
		$this->assertSame( array( 'script-src-elem|cdn.example.com' => 1 ), $counts );
		$this->assertNotSame( 204, $this->get( '/wp-json/wpe-tuo/v1/csp-report' )->status, 'POST only' );

		$this->set_modules( array( 'security_headers' ) );
		$this->assertSame( 404, $this->post( '/wp-json/wpe-tuo/v1/csp-report', $report, $headers )->status, 'CSP off: no route' );
	}
}

