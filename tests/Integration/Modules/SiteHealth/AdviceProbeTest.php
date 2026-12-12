<?php
declare(strict_types=1);

namespace Tuonetti\WPEdits\Tests\Modules\SiteHealth;

use Tuonetti\WPEdits\Modules\SiteHealth\Advice;
use Tuonetti\WPEdits\Modules\SiteHealth\Probe;
use Tuonetti\WPEdits\Tests\TestCase;

/**
 * Advice written for the host, and the network facts read from the site's own answers.
 */
final class AdviceProbeTest extends TestCase {

	/** @var list<array{0: string, 1: string}> Method and URL of every request. */
	private array $requests = array();

	/** @var array<string, array<string, mixed>> URL part => canned response. */
	private array $answers = array();

	public function set_up(): void {
		parent::set_up();
		$this->requests = array();
		$this->answers  = array();
		add_filter( 'pre_http_request', array( $this, 'answer' ), 10, 3 );
	}

	/**
	 * @param mixed                $pre  Short-circuit value.
	 * @param array<string, mixed> $args Request arguments.
	 * @param string               $url  URL.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function answer( $pre, $args, $url ) {
		$this->requests[] = array( (string) ( $args['method'] ?? 'GET' ), $url );
		foreach ( $this->answers as $part => $response ) {
			if ( str_contains( $url, $part ) ) {
				return $response;
			}
		}
		return new \WP_Error( 'http_request_failed', 'no answer for ' . $url );
	}

	/**
	 * @param array<string, string> $headers Headers.
	 * @return array<string, mixed>
	 */
	private static function response( int $code, string $body, array $headers = array() ): array {
		return array(
			'headers'  => new \WpOrg\Requests\Utility\CaseInsensitiveDictionary( $headers ),
			'body'     => $body,
			'response' => array(
				'code'    => $code,
				'message' => get_status_header_desc( $code ),
			),
			'cookies'  => array(),
			'filename' => null,
		);
	}

	public function test_advice_follows_detected_panel(): void {
		$this->assertStringContainsString( 'PHP Settings', Advice::for( 'php_memory', array( 'panel' => 'plesk' ) ) );
		$this->assertStringContainsString( 'MultiPHP INI Editor', Advice::for( 'php_memory', array( 'panel' => 'cpanel' ) ) );
		$this->assertStringContainsString( 'MultiPHP Manager', Advice::for( 'php_eol', array( 'panel' => 'cpanel' ) ) );
		$this->assertStringContainsString( 'RunCloud', Advice::for( 'php_time', array( 'panel' => 'runcloud' ) ) );
		$this->assertStringContainsString( '256M', Advice::for( 'php_memory', array( 'panel' => 'runcloud' ) ) );

		$managed = Advice::for( 'php_memory', array( 'managed' => 'Kinsta' ) );
		$this->assertStringContainsString( 'Kinsta', $managed );
		$this->assertStringContainsString( 'support', $managed );
		$this->assertStringContainsString( 'hosting provider', Advice::for( 'php_memory', array() ) );

		$hosted = Advice::for( 'php_memory', array( 'panel' => 'plesk', 'hosted' => true ) );
		$this->assertStringStartsWith( 'Tuonetti', $hosted );
		$this->assertStringNotContainsString( 'hosting provider', Advice::for( 'db_version', array( 'hosted' => true ) ) );

		$this->assertStringContainsString( 'Hardening', Advice::for( 'exposure_file_editor', array( 'panel' => 'plesk' ) ), 'Not a host setting' );
		foreach ( array( 'php_eol', 'php_memory', 'php_time', 'php_upload', 'php_opcache', 'php_image', 'php_extensions', 'php_display_errors', 'db_version', 'db_charset', 'ttfb', 'http_features', 'certificate', 'cron', 'disk', 'email', 'exposure_debug_log', 'exposure_uploads_listing', 'exposure_xmlrpc', 'exposure_admin_user', 'exposure_file_editor', 'exposure_php_in_uploads' ) as $id ) {
			$this->assertNotSame( '', Advice::for( $id, array() ), $id );
		}
	}

	public function test_probe_skips_everything_unless_loopback_works(): void {
		foreach ( array( null, 'error', 'blocked', 'challenge' ) as $loopback ) {
			$this->assertSame( array(), Probe::collect( array( 'loopback' => $loopback, 'https' => false ) ) );
		}
		$this->assertSame( array(), $this->requests );
	}

	public function test_probe_reads_the_sites_answers(): void {
		$css                  = home_url( '/wp-includes/css/dashicons.min.css?ver=7.1.5' );
		$home                 = '<html><head><link rel="stylesheet" id="x-css" href="' . esc_url( $css ) . '" media="all"></head><body>Hi</body></html>';
		$this->answers        = array(
			'dashicons.min.css'  => self::response( 200, 'body{}', array( 'cache-control' => 'public, max-age=31536000' ) ),
			'debug.log'          => self::response( 200, 'PHP Notice: something', array( 'content-type' => 'text/plain' ) ),
			'/uploads/'          => self::response( 200, '<html><title>Index of /wp-content/uploads</title>', array( 'content-type' => 'text/html' ) ),
			'xmlrpc.php'         => self::response( 200, '<?xml version="1.0"?><methodResponse><params></params></methodResponse>', array( 'content-type' => 'text/xml' ) ),
			home_url( '/' )      => self::response( 200, $home, array( 'content-encoding' => 'br', 'alt-svc' => 'h3=":443"; ma=86400' ) ),
		);
		$facts = Probe::collect( array( 'loopback' => 'ok', 'https' => false, 'xmlrpc_off' => false ) );

		$this->assertTrue( $facts['compression'] );
		$this->assertSame( 31536000, $facts['asset_cache'] );
		$this->assertSame( '3', $facts['http_version'], 'Alt-Svc offers HTTP/3' );
		$this->assertTrue( $facts['debug_log'] );
		$this->assertTrue( $facts['uploads_listing'] );
		$this->assertTrue( $facts['xmlrpc'] );
		$this->assertNull( $facts['cert_expires'], 'Not an https site' );
		$this->assertIsInt( $facts['ttfb_fresh'] );
		$this->assertIsInt( $facts['ttfb_cached'] );

		$home_gets = array_filter( $this->requests, static fn( $r ) => str_starts_with( $r[1], home_url( '/' ) . '?' ) || home_url( '/' ) === $r[1] );
		$this->assertCount( 6, $home_gets, 'Three cache-busted and three plain' );
		$this->assertCount( 3, array_filter( $home_gets, static fn( $r ) => str_contains( $r[1], 'wpe_tuo_nocache=' ) ) );
	}

	public function test_probe_does_not_mistake_a_soft_404_for_a_leak(): void {
		$page          = self::response( 200, '<html><body>Not found, but here is our home page</body></html>', array( 'content-type' => 'text/html; charset=UTF-8' ) );
		$this->answers = array(
			'debug.log'     => $page,
			'/uploads/'     => $page,
			'xmlrpc.php'    => self::response( 403, 'XML-RPC is turned off on this site.' ),
			home_url( '/' ) => self::response( 200, '<html></html>', array( 'cache-control' => 'max-age=60' ) ),
		);
		$facts         = Probe::collect( array( 'loopback' => 'ok', 'https' => false, 'xmlrpc_off' => false ) );
		$this->assertFalse( $facts['debug_log'] );
		$this->assertFalse( $facts['uploads_listing'] );
		$this->assertFalse( $facts['xmlrpc'] );
		$this->assertFalse( $facts['compression'] );
		$this->assertSame( '1.1', $facts['http_version'] );
		$this->assertNull( $facts['asset_cache'], 'No stylesheet or script found' );
	}

	public function test_probe_skips_xmlrpc_when_hardening_turned_it_off(): void {
		$this->answers = array( home_url( '/' ) => self::response( 200, '<html></html>' ) );
		$facts         = Probe::collect( array( 'loopback' => 'ok', 'https' => false, 'xmlrpc_off' => true ) );
		$this->assertNull( $facts['xmlrpc'] );
		foreach ( $this->requests as $request ) {
			$this->assertStringNotContainsString( 'xmlrpc.php', $request[1] );
		}
	}

	public function test_slow_or_failing_home_page_gives_no_ttfb(): void {
		$this->answers = array( home_url( '/' ) => self::response( 503, 'Maintenance' ) );
		$facts         = Probe::collect( array( 'loopback' => 'ok', 'https' => false, 'xmlrpc_off' => true ) );
		$this->assertNull( $facts['ttfb_fresh'] );
		$this->assertNull( $facts['ttfb_cached'] );
	}

	public function test_median_and_cache_lifetime(): void {
		$this->assertSame( 200, Probe::median( array( 900, 100, 200 ) ) );
		$this->assertNull( Probe::median( array() ) );
		$this->assertSame( 600, Probe::lifetime( array( 'cache-control' => 'public, s-maxage=600' ) ) );
		$this->assertSame( 0, Probe::lifetime( array( 'cache-control' => 'no-store, max-age=31536000' ) ) );
		$this->assertEqualsWithDelta( 86400, Probe::lifetime( array( 'expires' => gmdate( 'D, d M Y H:i:s', time() + 86400 ) . ' GMT' ) ), 2 );
		$this->assertNull( Probe::lifetime( array() ) );
	}
}
