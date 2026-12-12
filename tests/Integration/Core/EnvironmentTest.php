<?php
declare(strict_types=1);

namespace Tuonetti\WPEdits\Tests\Core;

use Tuonetti\WPEdits\Environment;
use Tuonetti\WPEdits\Signer;
use Tuonetti\WPEdits\Tests\TestCase;

final class EnvironmentTest extends TestCase {

	private int $requests = 0;

	/** @var array<int, string> */
	private array $urls = array();

	private function fake( mixed $response ): void {
		add_filter(
			'pre_http_request',
			function ( $pre, $args, $url ) use ( $response ) {
				++$this->requests;
				$this->urls[] = $url;
				return $response;
			},
			10,
			3
		);
	}

	private function response( int $code, array $headers ): array {
		return array(
			'headers'  => new \WpOrg\Requests\Utility\CaseInsensitiveDictionary( $headers ),
			'body'     => '<html></html>',
			'response' => array( 'code' => $code, 'message' => '' ),
			'cookies'  => array(),
			'filename' => null,
		);
	}

	public function test_get_never_requests(): void {
		$this->fake( $this->response( 200, array() ) );
		delete_option( 'wpe_tuo_env' );
		$env = Environment::get();
		$this->assertSame( 0, $this->requests );
		$this->assertNull( $env['loopback'] );
		$this->assertNull( $env['headers_present'] );
		$this->assertSame( 0, $env['checked_at'] );
		Environment::refresh();
		$this->assertSame( 1, $this->requests );
		Environment::get();
		Environment::get();
		$this->assertSame( 1, $this->requests );
	}

	public function test_probe_url_carries_a_valid_token(): void {
		$this->fake( $this->response( 200, array() ) );
		Environment::refresh();
		$query = array();
		parse_str( (string) wp_parse_url( $this->urls[0], PHP_URL_QUERY ), $query );
		$this->assertStringStartsWith( home_url( '/' ), $this->urls[0] );
		$this->assertTrue( Signer::verify( 'probe', 'home', (string) $query['wpe_tuo_probe'] ) );
	}

	public function test_detects_cloudflare_and_present_headers(): void {
		$this->fake( $this->response( 200, array( 'cf-ray' => '8a-HEL', 'X-Frame-Options' => 'SAMEORIGIN', 'cf-cache-status' => 'HIT' ) ) );
		$env = Environment::refresh();
		$this->assertSame( 'ok', $env['loopback'] );
		$this->assertSame( 'cloudflare', $env['cdn'] );
		$this->assertContains( 'x-frame-options', $env['headers_present'] );
		$this->assertTrue( $env['page_cache'] );
		$this->assertSame( $env, Environment::get() );
		$this->assertGreaterThan( 0, $env['checked_at'] );
	}

	public function test_plain_response_has_no_cdn_and_no_cache(): void {
		$this->fake( $this->response( 200, array( 'content-type' => 'text/html' ) ) );
		$env = Environment::refresh();
		$this->assertNull( $env['cdn'] );
		$this->assertFalse( $env['page_cache'] );
		$this->assertSame( array( 'content-type' ), $env['headers_present'] );
	}

	public function test_challenge_response_is_unknown(): void {
		$this->fake( $this->response( 403, array( 'cf-mitigated' => 'challenge', 'x-frame-options' => 'SAMEORIGIN', 'cf-ray' => '8a-HEL' ) ) );
		$env = Environment::refresh();
		$this->assertSame( 'challenge', $env['loopback'] );
		$this->assertNull( $env['headers_present'] );
		$this->assertNull( $env['page_cache'] );
	}

	public function test_blocked_response_is_unknown(): void {
		$this->fake( $this->response( 401, array( 'x-frame-options' => 'DENY' ) ) );
		$env = Environment::refresh();
		$this->assertSame( 'blocked', $env['loopback'] );
		$this->assertNull( $env['headers_present'] );
	}

	public function test_error_and_5xx_are_unknown(): void {
		$this->fake( new \WP_Error( 'http_request_failed', 'timed out' ) );
		$env = Environment::refresh();
		$this->assertSame( 'error', $env['loopback'] );
		$this->assertNull( $env['headers_present'] );
		remove_all_filters( 'pre_http_request' );
		$this->fake( $this->response( 502, array( 'x-frame-options' => 'DENY' ) ) );
		$env = Environment::refresh();
		$this->assertSame( 'error', $env['loopback'] );
		$this->assertNull( $env['headers_present'] );
	}

	public function test_cache_is_not_autoloaded(): void {
		$this->fake( $this->response( 200, array() ) );
		Environment::refresh();
		wp_cache_delete( 'alloptions', 'options' );
		$this->assertArrayNotHasKey( 'wpe_tuo_env', wp_load_alloptions() );
		$this->assertIsArray( get_option( 'wpe_tuo_env' ) );
	}

	public function test_local_facts_have_the_documented_shape(): void {
		$env = Environment::get();
		foreach ( array( 'cdn', 'local_proxy', 'server', 'sapi', 'panel', 'managed', 'loopback', 'headers_present', 'page_cache', 'object_cache', 'opcache', 'https', 'checked_at' ) as $key ) {
			$this->assertArrayHasKey( $key, $env );
		}
		$this->assertContains( $env['server'], array( 'nginx', 'apache', 'litespeed', 'other' ) );
		$this->assertSame( PHP_SAPI, $env['sapi'] );
		$this->assertIsBool( $env['object_cache'] );
	}

	public function test_corrupt_cache_is_ignored(): void {
		update_option( 'wpe_tuo_env', 'garbage', false );
		$this->assertSame( 0, Environment::get()['checked_at'] );
	}

	public function test_schedule_adds_daily_event_once(): void {
		Environment::schedule();
		Environment::schedule();
		$this->assertNotFalse( wp_next_scheduled( 'wpe_tuo_env_refresh' ) );
		$this->assertSame( 'daily', wp_get_schedule( 'wpe_tuo_env_refresh' ) );
		$this->assertNotFalse( has_action( 'wpe_tuo_env_refresh' ) );
	}
}
