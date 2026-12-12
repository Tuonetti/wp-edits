<?php
/**
 * Decides which REST calls visitors may make.
 *
 * @package WP_Edits_By_Tuonetti
 */

declare(strict_types=1);

namespace Tuonetti\WPEdits\Modules\RestAccess;

/**
 * The decision runs on rest_request_before_callbacks, once per route: for
 * /wp-json/ and ?rest_route= alike, and for every request inside batch/v1.
 * Routes are compared normalised (lower case, single slashes, no slashes at
 * the ends), as WordPress itself matches them without regard to case.
 */
final class Gate {

	/** Methods that only read. */
	private const READ = array( 'GET', 'HEAD' );

	/** Core routes visitors keep whatever their method; batch/v1 sub-requests are decided one by one. */
	private const CORE_OPEN = array( 'oembed/1.0', 'batch/v1' );

	/** Core namespace visitors may read. */
	private const CORE_READ = 'wp/v2';

	/** Core routes that list accounts; closed unless allowed by name. */
	private const USERS = 'wp/v2/users';

	/** WP-Edits' own visitor route: browsers post CSP reports to it (Security headers; exists only while CSP is on). */
	private const CSP_REPORTS = 'wpe-tuo/v1/csp-report';

	/**
	 * Lower case, single slashes, no slash at either end.
	 *
	 * @param string $route Route or namespace.
	 */
	public static function normalise( string $route ): string {
		return trim( (string) preg_replace( '#/+#', '/', strtolower( $route ) ), '/' );
	}

	/**
	 * The namespace a route belongs to: the longest registered namespace it
	 * starts with, or else its first two segments (one when there is only one).
	 *
	 * @param string       $route Route.
	 * @param list<string> $known Registered namespaces.
	 */
	public static function namespace_of( string $route, array $known = array() ): string {
		$route = self::normalise( $route );
		$best  = '';
		foreach ( $known as $ns ) {
			$ns = self::normalise( (string) $ns );
			if ( '' !== $ns && self::matches( $route, $ns ) && strlen( $ns ) > strlen( $best ) ) {
				$best = $ns;
			}
		}
		if ( '' !== $best ) {
			return $best;
		}
		return implode( '/', array_slice( explode( '/', $route ), 0, 2 ) );
	}

	/**
	 * Whether a normalised route is $prefix or lies under it, on whole segments.
	 *
	 * @param string $route  Normalised route.
	 * @param string $prefix Namespace or route prefix, any form.
	 */
	public static function matches( string $route, string $prefix ): bool {
		$prefix = self::normalise( $prefix );
		return '' !== $prefix && ( $route === $prefix || str_starts_with( $route, $prefix . '/' ) );
	}

	/**
	 * rest_request_before_callbacks: refuse a visitor's call outside the allow-list.
	 *
	 * @param mixed                $response Response so far.
	 * @param mixed                $handler  Matched handler.
	 * @param mixed                $request  Request.
	 * @param array<string, mixed> $settings Module settings.
	 * @return mixed
	 */
	public static function decide( mixed $response, mixed $handler, mixed $request, array $settings ): mixed {
		unset( $handler );
		if ( is_wp_error( $response ) || ! $request instanceof \WP_REST_Request || 0 !== get_current_user_id() ) {
			return $response;
		}
		/**
		 * Whether the gate decides this call. By default only real REST
		 * requests: a call a theme or plugin makes with rest_do_request()
		 * while it builds a page is not a visitor's door.
		 *
		 * @param bool $applies Whether to decide.
		 */
		if ( ! apply_filters( 'wpe_tuo_rest_gate_applies', wp_is_serving_rest_request() ) ) {
			return $response;
		}
		$route = self::normalise( $request->get_route() );
		if ( self::allowed( $route, strtoupper( $request->get_method() ), $settings ) ) {
			return $response;
		}
		Counter::hit( '' === $route ? '/' : self::namespace_of( $route, rest_get_server()->get_namespaces() ) );
		return new \WP_Error( 'rest_forbidden', __( 'Visitors cannot use this part of the REST API on this site.', 'wpe-tuo' ), array( 'status' => 401 ) );
	}

	/**
	 * rest_authentication_errors in the "logged-in only" and "admins only"
	 * modes, exactly as 1.1.0 did it.
	 *
	 * @param mixed  $result Earlier result.
	 * @param string $mode   logged_in or admins.
	 * @return mixed
	 */
	public static function legacy( mixed $result, string $mode ): mixed {
		if ( ! empty( $result ) ) {
			return $result;
		}
		if ( 'admins' === $mode && ! current_user_can( 'manage_options' ) ) {
			return new \WP_Error( 'rest_forbidden', __( 'REST API restricted to administrators.', 'wpe-tuo' ), array( 'status' => 403 ) );
		}
		if ( 'logged_in' === $mode && ! is_user_logged_in() ) {
			return new \WP_Error( 'rest_forbidden', __( 'REST API restricted to logged-in users.', 'wpe-tuo' ), array( 'status' => 401 ) );
		}
		return $result;
	}

	/**
	 * The allow-list: core's open and read-only routes, visitor routes of
	 * active known plugins and the owner's own list, minus the block list.
	 *
	 * @param string               $route    Normalised route.
	 * @param string               $method   HTTP method.
	 * @param array<string, mixed> $settings Module settings.
	 */
	private static function allowed( string $route, string $method, array $settings ): bool {
		$allow = array_map( 'strval', (array) ( $settings['allow'] ?? array() ) );
		foreach ( (array) ( $settings['block'] ?? array() ) as $prefix ) {
			if ( self::matches( $route, (string) $prefix ) ) {
				return false;
			}
		}
		if ( self::CSP_REPORTS === $route && 'POST' === $method ) {
			return true;
		}
		if ( self::matches( $route, self::USERS ) ) {
			// Only an allow entry that names the users route itself opens it.
			foreach ( $allow as $prefix ) {
				if ( self::matches( $route, $prefix ) && strlen( self::normalise( $prefix ) ) >= strlen( self::USERS ) ) {
					return true;
				}
			}
			return false;
		}
		foreach ( self::CORE_OPEN as $prefix ) {
			if ( self::matches( $route, $prefix ) ) {
				return true;
			}
		}
		if ( in_array( $method, self::READ, true ) && self::matches( $route, self::CORE_READ ) ) {
			return true;
		}
		if ( Map::visitor_allowed( $route ) ) {
			return true;
		}
		foreach ( $allow as $prefix ) {
			if ( self::matches( $route, $prefix ) ) {
				return true;
			}
		}
		return false;
	}
}
