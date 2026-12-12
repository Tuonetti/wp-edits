<?php
declare(strict_types=1);

namespace Tuonetti\WPEdits\Tests\Http;

/**
 * `wp wp-edits health` on the real test site: PHP facts come from the web server,
 * not from WP-CLI's own PHP, and the full run measures the site over HTTP.
 */
final class SiteHealthHttpTest extends HttpTestCase {

	private const IDS = 22;

	protected function setUp(): void {
		parent::setUp();
		$this->set_modules( array( 'site_health' ), array( 'site_health' => array( 'hosted_by_tuonetti' => 'no' ) ) );
		$this->wp_result( 'option', 'delete', 'wpe_tuo_health' );
		$this->wp_result( 'option', 'delete', 'wpe_tuo_health_php' );
	}

	protected function tearDown(): void {
		$this->wp_result( 'option', 'delete', 'wpe_tuo_options' );
		$this->wp_result( 'option', 'delete', 'wpe_tuo_health' );
		$this->wp_result( 'option', 'delete', 'wpe_tuo_health_php' );
		parent::tearDown();
	}

	/**
	 * @return array<string, array<string, mixed>> Check id => row.
	 */
	private function health( string ...$args ): array {
		$rows = json_decode( $this->wp( 'wp-edits', 'health', '--format=json', ...$args ), true );
		$this->assertIsArray( $rows );
		$out = array();
		foreach ( $rows as $row ) {
			$this->assertSame( array( 'id', 'status', 'label', 'description', 'actions', 'host_level' ), array_keys( $row ) );
			$this->assertContains( $row['status'], array( 'good', 'recommended', 'critical', 'unknown' ) );
			$out[ $row['id'] ] = $row;
		}
		$this->assertCount( self::IDS, $out );
		return $out;
	}

	public function test_cli_health_json(): void {
		$before = $this->health();
		$this->assertSame( 'unknown', $before['php_memory']['status'], 'WP-CLI does not trust its own PHP settings' );
		$this->assertSame( 'unknown', $before['ttfb']['status'], 'Not measured yet' );

		$after = $this->health( '--refresh' );
		$this->assertNotSame( 'unknown', $after['php_memory']['status'], 'The web server told its PHP settings' );
		$this->assertNotSame( 'unknown', $after['ttfb']['status'], 'Measured over HTTP' );
		$this->assertNotSame( 'unknown', $after['exposure_debug_log']['status'] );
		$this->assertSame( 'unknown', $after['certificate']['status'], 'The test site is plain HTTP' );

		$facts = json_decode( $this->wp( 'option', 'get', 'wpe_tuo_health_php', '--format=json' ), true );
		$this->assertSame( 'cli-server', $facts['sapi'], 'Read in a web request' );
		$this->assertSame( '', $this->new_debug_log() );

		$table = $this->wp( 'wp-edits', 'health' );
		$this->assertStringContainsString( 'php_memory', $table );
		$this->assertStringContainsString( 'Last full check', $table );
	}

	public function test_hosted_switch_from_cli(): void {
		$this->wp( 'wp-edits', 'health', 'hosted', 'on' );
		$settings = json_decode( $this->wp( 'wp-edits', 'settings', 'get', 'site_health', '--format=json' ), true );
		$this->assertSame( 'yes', $settings['hosted_by_tuonetti'] );
		$this->wp( 'wp-edits', 'health', 'hosted', 'off' );
		$settings = json_decode( $this->wp( 'wp-edits', 'settings', 'get', 'site_health', '--format=json' ), true );
		$this->assertSame( 'no', $settings['hosted_by_tuonetti'] );

		$bad = $this->wp_result( 'wp-edits', 'health', 'hosted', 'maybe' );
		$this->assertNotSame( 0, $bad['code'] );
		$this->assertNotSame( 0, $this->wp_result( 'wp-edits', 'health', 'nonsense' )['code'] );
	}

	public function test_facts_request_needs_a_valid_signature(): void {
		$response = $this->get( '/?wpe_tuo_facts=0.' . str_repeat( 'a', 64 ) );
		$this->assertSame( 200, $response->status, 'An unsigned request gets the normal page' );
		$this->assertSame( 1, $this->wp_result( 'option', 'get', 'wpe_tuo_health_php' )['code'], 'Nothing stored' );
	}
}
