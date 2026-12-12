<?php
declare(strict_types=1);

namespace Tuonetti\WPEdits\Tests\Http;

use PHPUnit\Framework\TestCase;

/**
 * Base for tests that talk to the test site over HTTP and set it up with WP-CLI.
 */
abstract class HttpTestCase extends TestCase {

	/** @var array{version:string, tests_dir:string, site_dir:string, port:int, wp_cli:string, debug_log:string} */
	protected static array $env;

	private int $debug_log_offset = 0;

	public static function setUpBeforeClass(): void {
		parent::setUpBeforeClass();
		self::$env = require dirname( __DIR__ ) . '/tmp/env.php';
	}

	protected function setUp(): void {
		parent::setUp();
		clearstatcache();
		$this->debug_log_offset = is_file( self::$env['debug_log'] ) ? (int) filesize( self::$env['debug_log'] ) : 0;
	}

	/**
	 * Run WP-CLI against the test site and return its output. Fails the test on a non-zero exit.
	 */
	protected function wp( string ...$args ): string {
		$result = $this->wp_result( ...$args );
		if ( 0 !== $result['code'] ) {
			$this->fail( 'wp ' . implode( ' ', $args ) . " failed:\n" . $result['err'] . $result['out'] );
		}
		return $result['out'];
	}

	/**
	 * Run WP-CLI and return exit code, output and errors.
	 *
	 * @return array{code:int, out:string, err:string}
	 */
	protected function wp_result( string ...$args ): array {
		$base = array( PHP_BINARY, self::$env['wp_cli'], '--path=' . self::$env['site_dir'] );
		if ( function_exists( 'posix_geteuid' ) && 0 === posix_geteuid() ) {
			$base[] = '--allow-root';
		}
		$cmd  = array_merge( $base, $args );
		$proc = proc_open( $cmd, array( 1 => array( 'pipe', 'w' ), 2 => array( 'pipe', 'w' ) ), $pipes );
		$out  = (string) stream_get_contents( $pipes[1] );
		$err  = (string) stream_get_contents( $pipes[2] );
		fclose( $pipes[1] );
		fclose( $pipes[2] );
		return array(
			'code' => proc_close( $proc ),
			'out'  => trim( $out ),
			'err'  => trim( $err ),
		);
	}

	/**
	 * Store which modules are on and their settings on the test site.
	 *
	 * @param list<string>                        $on       Module ids to turn on.
	 * @param array<string, array<string, mixed>> $settings Settings per module id.
	 */
	protected function set_modules( array $on, array $settings = array() ): void {
		$value = array(
			'modules'  => (object) array_fill_keys( $on, true ),
			'settings' => (object) $settings,
		);
		$this->wp( 'option', 'update', 'wpe_tuo_options', (string) json_encode( $value ), '--format=json' );
	}

	/**
	 * @param array<string, string> $headers Request headers.
	 * @param array<string, string> $cookies Cookies.
	 */
	protected function get( string $path, array $headers = array(), array $cookies = array() ): Response {
		return $this->request( 'GET', $path, null, $headers, $cookies );
	}

	/**
	 * @param array<string, mixed>|string $body    Form fields, or a raw body.
	 * @param array<string, string>       $headers Request headers.
	 * @param array<string, string>       $cookies Cookies.
	 */
	protected function post( string $path, array|string $body, array $headers = array(), array $cookies = array() ): Response {
		return $this->request( 'POST', $path, $body, $headers, $cookies );
	}

	/**
	 * A DELETE request.
	 *
	 * @param array<string, string> $headers Headers.
	 * @param array<string, string> $cookies Cookies.
	 */
	protected function delete( string $path, array $headers = array(), array $cookies = array() ): Response {
		return $this->request( 'DELETE', $path, null, $headers, $cookies );
	}

	/**
	 * Auth cookies for a user of the test site, as a browser would hold them after signing in.
	 *
	 * @return array<string, string>
	 */
	protected function login_cookies( string $user ): array {
		$code = 'wp_set_current_user( 0 ); $u = get_user_by( "login", ' . var_export( $user, true ) . ' );'
			. ' $exp = time() + 3600;'
			. ' echo json_encode( array( AUTH_COOKIE => wp_generate_auth_cookie( $u->ID, $exp, "auth" ),'
			. ' LOGGED_IN_COOKIE => wp_generate_auth_cookie( $u->ID, $exp, "logged_in" ) ) );';
		return (array) json_decode( $this->wp( 'eval', $code ), true );
	}

	/**
	 * Debug log lines written since this test started.
	 */
	protected function new_debug_log(): string {
		clearstatcache();
		if ( ! is_file( self::$env['debug_log'] ) ) {
			return '';
		}
		return (string) file_get_contents( self::$env['debug_log'], false, null, $this->debug_log_offset );
	}

	/**
	 * @param array<string, mixed>|string|null $body    Body.
	 * @param array<string, string>            $headers Request headers.
	 * @param array<string, string>            $cookies Cookies.
	 */
	private function request( string $method, string $path, array|string|null $body, array $headers, array $cookies ): Response {
		$ch = curl_init( 'http://127.0.0.1:' . self::$env['port'] . $path );
		$list = array();
		foreach ( $headers as $name => $value ) {
			$list[] = $name . ': ' . $value;
		}
		curl_setopt_array(
			$ch,
			array(
				CURLOPT_RETURNTRANSFER => true,
				CURLOPT_HEADER         => true,
				CURLOPT_FOLLOWLOCATION => false,
				CURLOPT_TIMEOUT        => 60,
				CURLOPT_CUSTOMREQUEST  => $method,
				CURLOPT_HTTPHEADER     => $list,
				CURLOPT_PROXY          => '',
				CURLOPT_NOPROXY        => '*',
			)
		);
		if ( $cookies ) {
			$pairs = array();
			foreach ( $cookies as $name => $value ) {
				$pairs[] = $name . '=' . $value;
			}
			curl_setopt( $ch, CURLOPT_COOKIE, implode( '; ', $pairs ) );
		}
		if ( null !== $body ) {
			curl_setopt( $ch, CURLOPT_POSTFIELDS, is_array( $body ) ? http_build_query( $body ) : $body );
		}
		$raw = curl_exec( $ch );
		if ( false === $raw ) {
			$this->fail( 'Request failed: ' . curl_error( $ch ) );
		}
		$header_size = (int) curl_getinfo( $ch, CURLINFO_HEADER_SIZE );
		$status      = (int) curl_getinfo( $ch, CURLINFO_RESPONSE_CODE );
		curl_close( $ch );

		$parsed = array();
		foreach ( preg_split( '/\r?\n/', substr( (string) $raw, 0, $header_size ) ) as $line ) {
			if ( str_contains( $line, ':' ) ) {
				[ $name, $value ]                       = explode( ':', $line, 2 );
				$parsed[ strtolower( trim( $name ) ) ][] = trim( $value );
			}
		}
		return new Response( $status, $parsed, substr( (string) $raw, $header_size ) );
	}
}
