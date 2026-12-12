<?php
/**
 * Maintenance and coming soon: who passes, the access link, the page.
 *
 * @package WP_Edits_By_Tuonetti
 */

declare(strict_types=1);

namespace Tuonetti\WPEdits\Modules\Maintenance;

use Tuonetti\WPEdits\Brand;
use Tuonetti\WPEdits\NoCache;
use Tuonetti\WPEdits\Options;
use Tuonetti\WPEdits\Signer;

/**
 * MainWP: MainWP Child answers its dashboard's signed requests during init, before
 * template_redirect (checked 2026-12-07 in mainwp-child 83c9b3b, class/class-mainwp-child.php:
 * parse_init at init priority 9999 verifies mainwpsignature and replies through
 * MainWP_Child_Callable; init_check_login at priority 1 signs the dashboard user in for its signed
 * links, who then passes here as a signed-in role). This gate trusts no MainWP parameter itself.
 */
final class Gate {

	/**
	 * Access cookie. Caches skip pages for wordpress_* cookies (Cloudflare APO, most
	 * cache plugins), and the usual nginx skip lists match "wordpress_no_cache".
	 */
	public const COOKIE = 'wordpress_no_cache_wpe_tuo_access';

	/** The 1.1.0 coming soon cookie, still accepted. */
	public const LEGACY_COOKIE = 'wpe_cs_access';

	/** Query argument of the access link. */
	public const PARAM = 'access';

	private const RETRY = array(
		'maintenance' => 3600,
		'coming_soon' => 86400,
	);

	/**
	 * Whether this request sees the site: admin screens, the login page, cron, WP-CLI, a signed-in
	 * user with a listed role, or a valid access cookie.
	 */
	public static function passes(): bool {
		$settings = self::settings();
		return self::open_context() || self::role_passes( $settings ) || self::cookie_passes( $settings );
	}

	/**
	 * What to do with this front-end request.
	 *
	 * @return string pass, pass_private (passes by the access cookie), unlock (a valid access link) or page.
	 */
	public static function decide(): string {
		$settings = self::settings();
		if ( self::open_context() || self::role_passes( $settings ) ) {
			return 'pass';
		}
		$key   = self::key( $settings );
		$param = self::request_string( $_GET, self::PARAM ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the key itself is the credential.
		if ( '' !== $key && '' !== $param && hash_equals( $key, $param ) ) {
			return 'unlock';
		}
		return self::cookie_passes( $settings ) ? 'pass_private' : 'page';
	}

	/**
	 * Front end, template_redirect priority 0.
	 */
	public static function template_redirect(): void {
		$settings = self::settings();
		switch ( self::decide() ) {
			case 'pass':
				return;
			case 'pass_private':
				self::no_cache();
				return;
			case 'unlock':
				$days = max( 1, min( 365, (int) ( $settings['cookie_days'] ?? 30 ) ) );
				setcookie(
					self::COOKIE,
					self::cookie_value( self::key( $settings ), $days ),
					array(
						'expires'  => time() + $days * DAY_IN_SECONDS,
						'path'     => (string) COOKIEPATH,
						'domain'   => (string) COOKIE_DOMAIN,
						'secure'   => is_ssl(),
						'httponly' => true,
						'samesite' => 'Lax',
					)
				);
				self::no_cache();
				wp_safe_redirect( remove_query_arg( self::PARAM ) );
				exit;
			default:
				self::render( self::mode( $settings ) );
				exit;
		}
	}

	/**
	 * REST requests from visitors get a 503 too; signed-in users and access-cookie holders pass.
	 *
	 * @param mixed $result  Response so far.
	 * @param mixed $server  REST server.
	 * @param mixed $request Request.
	 * @return mixed
	 */
	public static function rest( $result, $server, $request ) {
		unset( $request );
		if ( null !== $result || is_user_logged_in() || self::passes() ) {
			return $result;
		}
		if ( $server instanceof \WP_REST_Server ) {
			$server->send_header( 'Retry-After', (string) self::RETRY[ self::mode( self::settings() ) ] );
		}
		return new \WP_Error( 'wpe_tuo_maintenance', __( 'This site is closed for maintenance. Please try again soon.', 'wpe-tuo' ), array( 'status' => 503 ) );
	}

	/**
	 * The access cookie's value for a key.
	 *
	 * @param string $key  Access key.
	 * @param int    $days Days it lasts.
	 */
	public static function cookie_value( string $key, int $days ): string {
		return Signer::sign( 'maintenance', $key, time() + max( 1, $days ) * DAY_IN_SECONDS );
	}

	/**
	 * The page's HTML.
	 *
	 * @param string $mode maintenance or coming_soon.
	 */
	public static function page_html( string $mode ): string {
		$wpe_tuo_page = array(
			'lang'     => str_replace( '_', '-', (string) get_locale() ),
			'heading'  => 'coming_soon' === $mode ? __( 'Opening soon', 'wpe-tuo' ) : __( 'We\'ll be back soon', 'wpe-tuo' ),
			'text'     => 'coming_soon' === $mode ? __( 'This site is being built and opens soon.', 'wpe-tuo' ) : __( 'This site is being updated and will be back shortly.', 'wpe-tuo' ),
			'site'     => wp_strip_all_tags( (string) get_bloginfo( 'name' ) ),
			'built'    => __( 'This site is built by Tuonetti', 'wpe-tuo' ),
			'site_url' => Brand::SITE_URL,
			// A namespace is not a request, but the page names no outside address at all.
			'logo'     => (string) preg_replace( '/\sxmlns(?::\w+)?="[^"]*"/', '', Brand::svg( 'horizontal-white' ) ),
		);
		ob_start();
		require __DIR__ . '/page.php';
		return (string) ob_get_clean();
	}

	/**
	 * A key is made when the module is turned on without one; an empty key never opens the site.
	 *
	 * @param array<string, mixed> $settings Settings about to be stored.
	 * @param int                  $actor    Who saves.
	 * @param bool                 $on       Whether the module will be on.
	 * @return array<string, mixed>
	 */
	public static function normalize( array $settings, int $actor = 0, bool $on = true ): array {
		unset( $actor );
		if ( $on && '' === trim( (string) ( $settings['access_key'] ?? '' ) ) ) {
			$settings['access_key'] = wp_generate_password( 32, false, false );
		}
		return $settings;
	}

	/**
	 * Lines for the module card: the access link.
	 *
	 * @return list<string|array{text: string, url: string, link: string}>
	 */
	public static function info(): array {
		$key = self::key( self::settings() );
		if ( '' === $key ) {
			return array( __( 'No access key yet: save the settings to make one.', 'wpe-tuo' ) );
		}
		$url = add_query_arg( self::PARAM, rawurlencode( $key ), home_url( '/' ) );
		return array(
			array(
				'text' => __( 'Access link for people without an account:', 'wpe-tuo' ),
				'url'  => $url,
				'link' => $url,
			),
		);
	}

	/**
	 * Send the page with status 503.
	 *
	 * @param string $mode maintenance or coming_soon.
	 */
	private static function render( string $mode ): void {
		while ( ob_get_level() > 0 ) {
			ob_end_clean();
		}
		status_header( 503 );
		self::no_cache();
		if ( ! headers_sent() ) {
			header( 'Content-Type: text/html; charset=UTF-8' );
			header( 'Retry-After: ' . self::RETRY[ $mode ] );
			header( 'X-Robots-Tag: noindex, nofollow' );
		}
		echo self::page_html( $mode ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- page.php escapes every value it prints.
	}

	/**
	 * Tell browsers and page caches not to keep this response.
	 */
	private static function no_cache(): void {
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- the name page caches look for.
		}
		add_filter( 'nocache_headers', array( self::class, 'no_store' ), 99 );
		nocache_headers();
	}

	/**
	 * nocache_headers: always no-store and private. WordPress before 6.8 sends them
	 * to signed-in users only, which lets a page cache keep the page for everyone.
	 *
	 * @param array<string, string> $headers Headers WordPress sends.
	 * @return array<string, string>
	 */
	public static function no_store( array $headers ): array {
		$headers['Cache-Control'] = 'no-cache, must-revalidate, max-age=0, no-store, private';
		return array_merge( $headers, NoCache::HEADERS );
	}

	/**
	 * Requests that are never gated.
	 */
	private static function open_context(): bool {
		return is_admin()
			|| 'wp-login.php' === ( $GLOBALS['pagenow'] ?? '' )
			|| wp_doing_cron()
			|| ( defined( 'WP_CLI' ) && WP_CLI );
	}

	/**
	 * @param array<string, mixed> $settings Settings.
	 */
	private static function role_passes( array $settings ): bool {
		$user = wp_get_current_user();
		if ( ! $user->exists() ) {
			return false;
		}
		if ( is_multisite() && is_super_admin( $user->ID ) ) {
			return true;
		}
		$roles = array_filter( (array) ( $settings['roles'] ?? array() ), 'is_string' );
		return array() !== array_intersect( (array) $user->roles, $roles );
	}

	/**
	 * A valid access cookie for the current key, or the 1.1.0 cookie.
	 *
	 * @param array<string, mixed> $settings Settings.
	 */
	private static function cookie_passes( array $settings ): bool {
		$key = self::key( $settings );
		if ( '' === $key ) {
			return false;
		}
		$cookie = self::request_string( $_COOKIE, self::COOKIE );
		if ( '' !== $cookie && ! str_starts_with( $cookie, '0.' ) && Signer::verify( 'maintenance', $key, $cookie ) ) {
			return true;
		}
		$legacy = self::request_string( $_COOKIE, self::LEGACY_COOKIE );
		return '' !== $legacy && hash_equals( hash_hmac( 'sha256', 'wpe_cs_access|' . $key, wp_salt( 'auth' ) ), $legacy );
	}

	/**
	 * A string from $_GET or $_COOKIE, unslashed, or ''.
	 *
	 * @param array<mixed> $source Superglobal.
	 * @param string       $name   Name.
	 */
	private static function request_string( array $source, string $name ): string {
		$value = $source[ $name ] ?? '';
		return is_string( $value ) ? (string) wp_unslash( $value ) : '';
	}

	/**
	 * @param array<string, mixed> $settings Settings.
	 */
	private static function key( array $settings ): string {
		return trim( is_string( $settings['access_key'] ?? null ) ? $settings['access_key'] : '' );
	}

	/**
	 * @param array<string, mixed> $settings Settings.
	 */
	private static function mode( array $settings ): string {
		return 'coming_soon' === ( $settings['mode'] ?? '' ) ? 'coming_soon' : 'maintenance';
	}

	/**
	 * @return array<string, mixed>
	 */
	private static function settings(): array {
		return Options::settings( 'maintenance' );
	}
}
