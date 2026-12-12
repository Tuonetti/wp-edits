<?php
/**
 * Site health: facts read by asking the site for its own pages.
 *
 * @package WP_Edits_By_Tuonetti
 */

declare(strict_types=1);

namespace Tuonetti\WPEdits\Modules\SiteHealth;

/**
 * Runs only from the daily event, "Check now" or WP-CLI, never on a page view,
 * and only when the host check found that the site can reach itself.
 */
final class Probe {

	private const TIMEOUT = 10;

	/** XML-RPC request that every server with XML-RPC on answers. */
	private const XMLRPC_BODY = '<?xml version="1.0"?><methodCall><methodName>system.listMethods</methodName><params></params></methodCall>';

	/**
	 * Network facts, or an empty array when the site cannot request its own pages.
	 *
	 * @param array<string, mixed> $env Facts from Runner::env().
	 * @return array<string, mixed>
	 */
	public static function collect( array $env ): array {
		if ( 'ok' !== ( $env['loopback'] ?? null ) ) {
			return array();
		}
		$home   = home_url( '/' );
		$https  = true === ( $env['https'] ?? null );
		$fresh  = array();
		$cached = array();
		$first  = null;
		for ( $i = 0; $i < 3; $i++ ) {
			$timed = self::timed( add_query_arg( 'wpe_tuo_nocache', (string) wp_rand(), $home ), true );
			if ( null !== $timed ) {
				$fresh[] = $timed[0];
			}
			$timed = self::timed( $home, false );
			if ( null !== $timed ) {
				$cached[] = $timed[0];
				$first    = $first ?? $timed[1];
			}
		}
		$headers = null === $first ? array() : self::headers( $first );
		$version = $https ? self::protocol( $home ) : '1.1';
		if ( str_contains( $headers['alt-svc'] ?? '', 'h3' ) ) {
			$version = '3';
		}
		return array(
			'ttfb_fresh'      => self::median( $fresh ),
			'ttfb_cached'     => self::median( $cached ),
			'http_version'    => null === $first && ! $https ? null : $version,
			'compression'     => null === $first ? null : 1 === preg_match( '/\b(gzip|br|zstd|deflate)\b/i', $headers['content-encoding'] ?? '' ),
			'asset_cache'     => null === $first ? null : self::asset_cache( (string) wp_remote_retrieve_body( $first ), $home ),
			'cert_expires'    => $https ? self::certificate( $home ) : null,
			'debug_log'       => self::debug_log(),
			'uploads_listing' => self::uploads_listing(),
			'xmlrpc'          => true === ( $env['xmlrpc_off'] ?? null ) ? null : self::xmlrpc(),
		);
	}

	/**
	 * Middle value in milliseconds, or null for none.
	 *
	 * @param list<int> $values Times.
	 */
	public static function median( array $values ): ?int {
		if ( array() === $values ) {
			return null;
		}
		sort( $values );
		$count  = count( $values );
		$middle = intdiv( $count, 2 );
		return 1 === $count % 2 ? $values[ $middle ] : intdiv( $values[ $middle - 1 ] + $values[ $middle ], 2 );
	}

	/**
	 * How long a browser may keep a response, in seconds; 0 for "do not keep", null when nothing says.
	 *
	 * @param array<string, string> $headers Lower-case name => value.
	 */
	public static function lifetime( array $headers ): ?int {
		$control = strtolower( $headers['cache-control'] ?? '' );
		if ( 1 === preg_match( '/\b(no-store|no-cache)\b/', $control ) ) {
			return 0;
		}
		if ( 1 === preg_match( '/(?:^|[,\s])max-age\s*=\s*(\d+)/', $control, $parts ) || 1 === preg_match( '/\bs-maxage\s*=\s*(\d+)/', $control, $parts ) ) {
			return (int) $parts[1];
		}
		if ( isset( $headers['expires'] ) ) {
			$time = strtotime( $headers['expires'] );
			return false === $time ? 0 : max( 0, $time - time() );
		}
		return null;
	}

	/**
	 * Time one GET of the home page; null unless it answered 2xx.
	 *
	 * @param string $url   URL.
	 * @param bool   $fresh Whether to ask caches for a fresh copy.
	 * @return array{0: int, 1: array<string, mixed>}|null Milliseconds and the response.
	 */
	private static function timed( string $url, bool $fresh ): ?array {
		$start    = microtime( true );
		$response = wp_remote_get(
			$url,
			array(
				'timeout'             => self::TIMEOUT,
				'redirection'         => 3,
				'limit_response_size' => 2 * MB_IN_BYTES,
				'headers'             => $fresh ? array( 'Cache-Control' => 'no-cache' ) : array(),
			)
		);
		$ms       = (int) round( ( microtime( true ) - $start ) * 1000 );
		if ( is_wp_error( $response ) ) {
			return null;
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		return $code >= 200 && $code < 300 ? array( $ms, $response ) : null;
	}

	/**
	 * Response headers with lower-case names.
	 *
	 * @param array<string, mixed>|\WP_Error $response HTTP API response.
	 * @return array<string, string>
	 */
	private static function headers( array|\WP_Error $response ): array {
		$out = array();
		foreach ( wp_remote_retrieve_headers( $response ) as $name => $value ) {
			$out[ strtolower( (string) $name ) ] = is_array( $value ) ? implode( ', ', $value ) : (string) $value;
		}
		return $out;
	}

	/**
	 * Cache lifetime of the first stylesheet or script on the site's own host.
	 *
	 * @param string $html Home page.
	 * @param string $home Home URL.
	 */
	private static function asset_cache( string $html, string $home ): ?int {
		$host = wp_parse_url( $home, PHP_URL_HOST );
		if ( ! is_string( $host ) || 0 === preg_match_all( '/<(?:link[^>]+rel=["\']?stylesheet["\']?[^>]*href|script[^>]+src)=["\']([^"\']+)["\']/i', $html, $found ) ) {
			return null;
		}
		foreach ( $found[1] as $url ) {
			$url = html_entity_decode( $url, ENT_QUOTES );
			if ( str_starts_with( $url, '//' ) ) {
				$url = ( str_starts_with( $home, 'https:' ) ? 'https:' : 'http:' ) . $url;
			} elseif ( str_starts_with( $url, '/' ) ) {
				$url = rtrim( $home, '/' ) . $url;
			}
			if ( wp_parse_url( $url, PHP_URL_HOST ) !== $host ) {
				continue;
			}
			$response = wp_remote_get(
				$url,
				array(
					'timeout'             => self::TIMEOUT,
					'redirection'         => 0,
					'limit_response_size' => 1024,
				)
			);
			if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
				return null;
			}
			return self::lifetime( self::headers( $response ) );
		}
		return null;
	}

	/**
	 * Whether wp-content/debug.log answers with something other than a web page.
	 */
	private static function debug_log(): ?bool {
		$response = self::get( content_url( '/debug.log' ) );
		if ( null === $response ) {
			return null;
		}
		$body = (string) wp_remote_retrieve_body( $response );
		$type = strtolower( (string) wp_remote_retrieve_header( $response, 'content-type' ) );
		return 200 === (int) wp_remote_retrieve_response_code( $response )
			&& '' !== trim( $body )
			&& ! str_starts_with( $type, 'text/html' )
			&& false === stripos( $body, '<html' );
	}

	/**
	 * Whether the uploads folder answers with a generated file list.
	 */
	private static function uploads_listing(): ?bool {
		$response = self::get( trailingslashit( (string) wp_get_upload_dir()['baseurl'] ) );
		if ( null === $response ) {
			return null;
		}
		return 200 === (int) wp_remote_retrieve_response_code( $response )
			&& 1 === preg_match( '/<title>\s*Index of|<h1>\s*Index of|Directory listing/i', (string) wp_remote_retrieve_body( $response ) );
	}

	/**
	 * Whether xmlrpc.php answers a method call.
	 */
	private static function xmlrpc(): ?bool {
		$response = wp_remote_post(
			site_url( 'xmlrpc.php' ),
			array(
				'timeout'             => self::TIMEOUT,
				'redirection'         => 0,
				'limit_response_size' => 8192,
				'headers'             => array( 'Content-Type' => 'text/xml' ),
				'body'                => self::XMLRPC_BODY,
			)
		);
		if ( is_wp_error( $response ) ) {
			return null;
		}
		return 200 === (int) wp_remote_retrieve_response_code( $response )
			&& str_contains( (string) wp_remote_retrieve_body( $response ), '<methodResponse' );
	}

	/**
	 * A small GET without following redirects; null on a network error.
	 *
	 * @param string $url URL.
	 * @return array<string, mixed>|null
	 */
	private static function get( string $url ): ?array {
		$response = wp_remote_get(
			$url,
			array(
				'timeout'             => self::TIMEOUT,
				'redirection'         => 0,
				'limit_response_size' => 4096,
			)
		);
		return is_wp_error( $response ) ? null : $response;
	}

	/**
	 * HTTP version the site's own address offers over TLS. WordPress's HTTP API only
	 * speaks HTTP/1.x, so this asks curl directly.
	 *
	 * @param string $url Home URL.
	 */
	private static function protocol( string $url ): ?string {
		if ( ! function_exists( 'curl_init' ) || ! defined( 'CURL_HTTP_VERSION_2TLS' ) ) {
			return null;
		}
		// phpcs:disable WordPress.WP.AlternativeFunctions -- the HTTP API cannot negotiate HTTP/2.
		$handle = curl_init( $url );
		if ( false === $handle ) {
			return null;
		}
		curl_setopt_array(
			$handle,
			array(
				CURLOPT_NOBODY         => true,
				CURLOPT_RETURNTRANSFER => true,
				CURLOPT_FOLLOWLOCATION => false,
				CURLOPT_TIMEOUT        => self::TIMEOUT,
				CURLOPT_CONNECTTIMEOUT => 5,
				CURLOPT_PROTOCOLS      => CURLPROTO_HTTPS,
				CURLOPT_HTTP_VERSION   => CURL_HTTP_VERSION_2TLS,
				CURLOPT_CAINFO         => ABSPATH . WPINC . '/certificates/ca-bundle.crt',
			)
		);
		$ok      = curl_exec( $handle );
		$version = curl_getinfo( $handle, CURLINFO_HTTP_VERSION );
		// phpcs:enable WordPress.WP.AlternativeFunctions
		if ( false === $ok ) {
			return null;
		}
		if ( defined( 'CURL_HTTP_VERSION_3' ) && CURL_HTTP_VERSION_3 === $version ) {
			return '3';
		}
		return CURL_HTTP_VERSION_2_0 === $version ? '2' : '1.1';
	}

	/**
	 * When the certificate visitors get expires. Read without verifying it, so an
	 * expired certificate can still be dated; nothing is sent over the connection.
	 *
	 * @param string $home Home URL.
	 */
	private static function certificate( string $home ): ?int {
		$host = wp_parse_url( $home, PHP_URL_HOST );
		$port = wp_parse_url( $home, PHP_URL_PORT );
		if ( ! is_string( $host ) || ! function_exists( 'openssl_x509_parse' ) ) {
			return null;
		}
		$context = stream_context_create(
			array(
				'ssl' => array(
					'capture_peer_cert' => true,
					'verify_peer'       => false,
					'verify_peer_name'  => false,
					'SNI_enabled'       => true,
					'peer_name'         => $host,
				),
			)
		);
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a refused connection is an answer, not an error to log.
		$stream = @stream_socket_client( 'ssl://' . $host . ':' . ( is_int( $port ) ? $port : 443 ), $errno, $errstr, self::TIMEOUT, STREAM_CLIENT_CONNECT, $context );
		if ( false === $stream ) {
			return null;
		}
		$params = stream_context_get_params( $stream );
		fclose( $stream ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- a socket, not a file.
		$cert = $params['options']['ssl']['peer_certificate'] ?? null;
		if ( ! $cert instanceof \OpenSSLCertificate ) {
			return null;
		}
		$parsed = openssl_x509_parse( $cert );
		return is_array( $parsed ) && isset( $parsed['validTo_time_t'] ) ? (int) $parsed['validTo_time_t'] : null;
	}
}
