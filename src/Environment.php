<?php
/**
 * What the site runs on and what is in front of it.
 *
 * @package WP_Edits_By_Tuonetti
 */

declare(strict_types=1);

namespace Tuonetti\WPEdits;

/**
 * Host detection, loaded only by modules that ask for it. get() reads the cached
 * result and never makes a request; refresh() runs from the daily event or the
 * settings page and asks the site for its own home page once.
 */
final class Environment {

	public const OPTION = 'wpe_tuo_env';
	public const EVENT  = 'wpe_tuo_env_refresh';

	/** Headers some CDN other than Cloudflare adds. */
	private const OTHER_CDN_HEADERS = array( 'x-amz-cf-id', 'x-akamai-transformed', 'x-sucuri-id', 'x-fastly-request-id', 'x-bunny-cache', 'cdn-pullzone', 'x-cdn', 'x-azure-ref', 'x-qc-pop' );

	/**
	 * The cached facts, or the local ones when nothing was checked yet. Never requests anything.
	 *
	 * @return array<string, mixed>
	 */
	public static function get(): array {
		$cached = get_option( self::OPTION );
		if ( is_array( $cached ) && isset( $cached['checked_at'] ) && is_int( $cached['checked_at'] ) ) {
			return array_merge( self::blank(), array_intersect_key( $cached, self::blank() ) );
		}
		return array_merge( self::blank(), self::local( self::blank() ) );
	}

	/**
	 * Detect everything again, including one request to the site's own home page, and cache it.
	 *
	 * @return array<string, mixed>
	 */
	public static function refresh(): array {
		$previous = self::get();
		$env      = array_merge( self::blank(), self::local( $previous ), self::probe( $previous ) );

		$env['checked_at'] = time();
		update_option( self::OPTION, $env, false );
		return $env;
	}

	/**
	 * Hook the daily refresh and schedule it once.
	 */
	public static function schedule(): void {
		add_action( self::EVENT, array( self::class, 'refresh' ) );
		if ( false === wp_next_scheduled( self::EVENT ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::EVENT );
		}
	}

	/**
	 * Every key with its "not known" value.
	 *
	 * @return array<string, mixed>
	 */
	private static function blank(): array {
		return array(
			'cdn'             => null,
			'local_proxy'     => false,
			'server'          => 'other',
			'sapi'            => PHP_SAPI,
			'panel'           => null,
			'managed'         => null,
			'loopback'        => null,
			'headers_present' => null,
			'page_cache'      => null,
			'object_cache'    => false,
			'opcache'         => false,
			'https'           => false,
			'checked_at'      => 0,
		);
	}

	/**
	 * Facts readable without any request. Values that only a visitor's request shows
	 * (server software, a proxy in front) keep their previous value in WP-CLI and cron.
	 *
	 * @param array<string, mixed> $previous Last known facts.
	 * @return array<string, mixed>
	 */
	private static function local( array $previous ): array {
		$software = isset( $_SERVER['SERVER_SOFTWARE'] ) ? strtolower( sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) ) : '';
		$from_web = 'cli' !== PHP_SAPI && ! wp_doing_cron();

		$facts = array(
			'server'       => '' === $software ? $previous['server'] : self::server( $software ),
			'sapi'         => PHP_SAPI,
			'panel'        => self::panel(),
			'managed'      => self::managed(),
			'object_cache' => (bool) wp_using_ext_object_cache(),
			'opcache'      => extension_loaded( 'Zend OPcache' ) && filter_var( ini_get( 'opcache.enable' ), FILTER_VALIDATE_BOOLEAN ),
			'https'        => str_starts_with( (string) home_url(), 'https://' ),
			'local_proxy'  => $previous['local_proxy'],
		);
		if ( $from_web ) {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- RealIp only reads it as an address.
			$remote               = isset( $_SERVER['REMOTE_ADDR'] ) ? (string) wp_unslash( $_SERVER['REMOTE_ADDR'] ) : '';
			$forwarded            = isset( $_SERVER['HTTP_X_FORWARDED_FOR'] ) || isset( $_SERVER['HTTP_CF_CONNECTING_IP'] );
			$facts['local_proxy'] = $forwarded && RealIp::is_local( $remote );
		}
		return $facts;
	}

	/**
	 * Ask the site for its home page and read what came back. A challenge, a refusal,
	 * a redirect elsewhere or an error makes header and cache facts unknown, never "present".
	 *
	 * @param array<string, mixed> $previous Last known facts.
	 * @return array<string, mixed>
	 */
	private static function probe( array $previous ): array {
		$home     = home_url( '/' );
		$response = wp_remote_get(
			add_query_arg( 'wpe_tuo_probe', Signer::sign( 'probe', 'home', time() + 60 ), $home ),
			array(
				'timeout'     => 10,
				'sslverify'   => true,
				'redirection' => 3,
				'headers'     => array( 'Cache-Control' => 'no-cache' ),
			)
		);
		$unknown  = array(
			'loopback'        => 'error',
			'headers_present' => null,
			'page_cache'      => self::cache_plugin() ? true : null,
			'cdn'             => $previous['cdn'],
		);
		if ( is_wp_error( $response ) ) {
			return $unknown;
		}
		$code    = (int) wp_remote_retrieve_response_code( $response );
		$headers = array();
		foreach ( wp_remote_retrieve_headers( $response ) as $name => $value ) {
			$headers[ strtolower( (string) $name ) ] = is_array( $value ) ? implode( ', ', $value ) : (string) $value;
		}
		$final_host = self::final_host( $response );
		if ( isset( $headers['cf-mitigated'] ) || ( null !== $final_host && str_ends_with( $final_host, 'cloudflareaccess.com' ) ) ) {
			return array_merge( $unknown, array( 'loopback' => 'challenge' ) );
		}
		if ( in_array( $code, array( 401, 403, 407, 429 ), true ) || ( null !== $final_host && wp_parse_url( $home, PHP_URL_HOST ) !== $final_host ) ) {
			return array_merge( $unknown, array( 'loopback' => 'blocked' ) );
		}
		if ( $code < 200 || $code >= 500 ) {
			return $unknown;
		}
		return array(
			'loopback'        => 'ok',
			'headers_present' => array_keys( $headers ),
			'page_cache'      => self::cache_plugin() || self::cache_headers( $headers ),
			'cdn'             => self::cdn( $headers ),
		);
	}

	/**
	 * @param array<string, string> $headers Lower-case name => value.
	 */
	private static function cdn( array $headers ): ?string {
		if ( isset( $headers['cf-ray'] ) || 'cloudflare' === strtolower( $headers['server'] ?? '' ) ) {
			return 'cloudflare';
		}
		return array() !== array_intersect_key( $headers, array_flip( self::OTHER_CDN_HEADERS ) ) ? 'other' : null;
	}

	/**
	 * Whether the response shows a caching layer.
	 *
	 * @param array<string, string> $headers Lower-case name => value.
	 */
	private static function cache_headers( array $headers ): bool {
		foreach ( $headers as $name => $value ) {
			$value = strtolower( $value );
			if ( 'cf-cache-status' === $name ) {
				if ( ! in_array( $value, array( 'dynamic', 'bypass' ), true ) ) {
					return true;
				}
				continue;
			}
			if ( 'age' === $name && (int) $value > 0 ) {
				return true;
			}
			if ( in_array( $name, array( 'x-litespeed-cache', 'x-varnish', 'x-srcache-fetch-status', 'x-proxy-cache' ), true ) ) {
				return true;
			}
			if ( 'x-cache-enabled' === $name && 'true' === $value ) {
				return true;
			}
			if ( str_contains( $name, 'cache' ) && ( str_contains( $value, 'hit' ) || str_contains( $value, 'miss' ) ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether a page cache plugin is installed the WordPress way (advanced-cache.php).
	 */
	private static function cache_plugin(): bool {
		return defined( 'WP_CACHE' ) && WP_CACHE && is_file( WP_CONTENT_DIR . '/advanced-cache.php' );
	}

	/**
	 * Host the request ended on after redirects, when WordPress tells us.
	 *
	 * @param array<string, mixed> $response HTTP API response.
	 */
	private static function final_host( array $response ): ?string {
		$http = $response['http_response'] ?? null;
		if ( ! $http instanceof \WP_HTTP_Requests_Response ) {
			return null;
		}
		$host = wp_parse_url( (string) $http->get_response_object()->url, PHP_URL_HOST );
		return is_string( $host ) ? strtolower( $host ) : null;
	}

	/**
	 * @param string $software Lower-case SERVER_SOFTWARE.
	 */
	private static function server( string $software ): string {
		foreach ( array( 'litespeed', 'nginx', 'apache' ) as $name ) {
			if ( str_contains( $software, $name ) ) {
				return $name;
			}
		}
		return 'other';
	}

	/**
	 * Hosting panel from the install path and environment values.
	 */
	private static function panel(): ?string {
		$path = (string) ABSPATH;
		if ( str_contains( $path, '/webapps/' ) ) {
			return 'runcloud';
		}
		if ( str_starts_with( $path, '/var/www/vhosts/' ) ) {
			return 'plesk';
		}
		if ( 1 === preg_match( '#^/home\d*/[^/]+/public_html/#', $path ) ) {
			return 'cpanel';
		}
		if ( false !== getenv( 'KUBERNETES_SERVICE_HOST' ) || false !== getenv( 'WORDPRESS_DB_HOST' ) ) {
			return 'container';
		}
		return null;
	}

	/**
	 * Managed host from the constants, classes and paths it adds.
	 */
	private static function managed(): ?string {
		$path  = (string) ABSPATH;
		$hosts = array(
			'Kinsta'        => defined( 'KINSTAMU_VERSION' ),
			'WP Engine'     => defined( 'WPE_APIKEY' ) || class_exists( 'WpeCommon', false ),
			'SiteGround'    => str_starts_with( $path, '/home/customer/www/' ),
			'Pantheon'      => defined( 'PANTHEON_ENVIRONMENT' ) || false !== getenv( 'PANTHEON_ENVIRONMENT' ),
			'Flywheel'      => defined( 'FLYWHEEL_CONFIG_DIR' ),
			'Pressable'     => defined( 'IS_PRESSABLE' ),
			'WordPress.com' => defined( 'IS_ATOMIC' ) || defined( 'WPCOMSH_VERSION' ),
			'GoDaddy'       => defined( 'GD_SYSTEM_PLUGIN_DIR' ),
			'Cloudways'     => str_contains( $path, '/applications/' ) && str_contains( $path, '/public_html/' ),
		);
		foreach ( $hosts as $name => $found ) {
			if ( $found ) {
				return $name;
			}
		}
		return null;
	}
}
