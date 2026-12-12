<?php
/**
 * Security headers: which headers to add, and the module card.
 *
 * @package WP_Edits_By_Tuonetti
 */

declare(strict_types=1);

namespace Tuonetti\WPEdits\Modules\SecurityHeaders;

use Tuonetti\WPEdits\Environment;
use Tuonetti\WPEdits\Options;
use Tuonetti\WPEdits\Signer;

/**
 * Adds only the headers the server or CDN did not send when the host was last checked.
 */
final class Headers {

	/** REST namespace and route of the report collector. */
	public const REST_NAMESPACE = 'wpe-tuo/v1';
	public const REST_ROUTE     = '/csp-report';

	/** HSTS lengths offered, in seconds. */
	private const HSTS = array( '300', '86400', '31536000' );

	/** Referrer policies offered. */
	private const REFERRER = array( 'strict-origin-when-cross-origin', 'same-origin', 'no-referrer' );

	/**
	 * send_headers and login_init: add the planned headers.
	 *
	 * @param array<string, mixed> $settings Module settings.
	 */
	public static function send( array $settings ): void {
		if ( headers_sent() ) {
			return;
		}
		foreach ( self::for_request( $settings ) as $name => $value ) {
			header( $name . ': ' . str_replace( array( "\r", "\n" ), '', $value ) );
		}
	}

	/**
	 * Headers for this request: none for the host check's own request, so it sees only what the server sends.
	 *
	 * @param array<string, mixed> $settings Module settings.
	 * @return array<string, string> Name => value.
	 */
	public static function for_request( array $settings ): array {
		if ( self::is_probe() ) {
			return array();
		}
		return self::planned( $settings, Environment::get(), is_ssl() );
	}

	/**
	 * Whether this request carries a valid host-check token.
	 */
	public static function is_probe(): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- a signed token, verified here.
		$token = isset( $_GET['wpe_tuo_probe'] ) ? wp_unslash( $_GET['wpe_tuo_probe'] ) : null;
		return is_string( $token ) && Signer::verify( 'probe', 'home', $token );
	}

	/**
	 * The headers to add: the ticked ones, minus those already present. Nothing when the
	 * host check could not tell what is present, unless the owner forces it.
	 *
	 * @param array<string, mixed> $settings Module settings.
	 * @param array<string, mixed> $env      Environment::get().
	 * @param bool                 $ssl      Whether this request came over https.
	 * @return array<string, string> Name => value.
	 */
	public static function planned( array $settings, array $env, bool $ssl ): array {
		$present = $env['headers_present'] ?? null;
		if ( ! is_array( $present ) ) {
			if ( empty( $settings['add_when_unknown'] ) ) {
				return array();
			}
			$present = array();
		}
		$present = array_map( static fn( $name ): string => strtolower( (string) $name ), $present );

		$wanted = array();
		if ( ! empty( $settings['nosniff'] ) ) {
			$wanted['X-Content-Type-Options'] = 'nosniff';
		}
		$referrer = $settings['referrer'] ?? 'off';
		if ( in_array( $referrer, self::REFERRER, true ) ) {
			$wanted['Referrer-Policy'] = $referrer;
		}
		$frames = $settings['frames'] ?? 'off';
		if ( 'sameorigin' === $frames || 'deny' === $frames ) {
			$wanted['X-Frame-Options'] = strtoupper( $frames );
		}
		$permissions = trim( (string) ( $settings['permissions'] ?? '' ) );
		if ( '' !== $permissions ) {
			$wanted['Permissions-Policy'] = $permissions;
		}
		$hsts = $settings['hsts'] ?? 'off';
		if ( in_array( $hsts, self::HSTS, true ) && $ssl && ! empty( $env['https'] ) ) {
			$wanted['Strict-Transport-Security'] = 'max-age=' . $hsts . ( empty( $settings['hsts_subdomains'] ) ? '' : '; includeSubDomains' );
		}
		$csp = self::csp( $settings );
		if ( null !== $csp && array() === array_intersect( array( 'content-security-policy', 'content-security-policy-report-only' ), $present ) ) {
			$wanted[ $csp[0] ] = $csp[1];
		}
		return array_filter( $wanted, static fn( string $name ): bool => ! in_array( strtolower( $name ), $present, true ), ARRAY_FILTER_USE_KEY );
	}

	/**
	 * Where browsers send CSP reports.
	 */
	public static function report_url(): string {
		return rest_url( self::REST_NAMESPACE . self::REST_ROUTE );
	}

	/**
	 * Turned on: check the host within a minute, so the headers do not wait for the daily check.
	 */
	public static function install(): void {
		wp_schedule_single_event( time() + 30, Environment::EVENT );
	}

	/**
	 * Turned off: the reports and the host-check schedule go. A module still on that needs
	 * the check (Site health) schedules it again on its next request.
	 */
	public static function uninstall(): void {
		delete_option( CspCollector::OPTION );
		wp_clear_scheduled_hook( Environment::EVENT );
	}

	/**
	 * Before a save: a new policy makes the old reports meaningless.
	 *
	 * @param array<string, mixed> $settings Settings about to be saved.
	 * @return array<string, mixed>
	 */
	public static function normalize( array $settings ): array {
		$before = Options::settings( 'security_headers' );
		if ( ( $before['csp_policy'] ?? null ) !== ( $settings['csp_policy'] ?? null ) ) {
			delete_option( CspCollector::OPTION );
		}
		return $settings;
	}

	/**
	 * Lines for the module card.
	 *
	 * @return list<string|array{text: string, url: string, link: string}>
	 */
	public static function info(): array {
		$settings = Options::settings( 'security_headers' );
		$env      = Environment::get();
		$lines    = array();
		if ( ! is_array( $env['headers_present'] ) ) {
			$lines[] = empty( $settings['add_when_unknown'] )
				? array(
					'text' => __( 'The host has not been checked yet, or the check was blocked, so no header is added.', 'wpe-tuo' ),
					'url'  => wp_nonce_url( admin_url( 'admin-post.php?action=wpe_tuo_env_check' ), 'wpe_tuo_env_check' ),
					'link' => __( 'Check the host now', 'wpe-tuo' ),
				)
				: __( 'The host could not be checked; the headers are added anyway, as set below.', 'wpe-tuo' );
		} else {
			$ours    = array( 'x-content-type-options', 'referrer-policy', 'x-frame-options', 'permissions-policy', 'strict-transport-security', 'content-security-policy', 'content-security-policy-report-only' );
			$already = array_values( array_intersect( $ours, array_map( 'strtolower', $env['headers_present'] ) ) );
			$lines[] = array() === $already
				? __( 'The server and CDN send none of these headers themselves.', 'wpe-tuo' )
				: sprintf( /* translators: %s: header names. */ __( 'Already sent by the server or CDN, so not added: %s', 'wpe-tuo' ), implode( ', ', $already ) );
		}
		$added   = array_keys( self::planned( $settings, $env, is_ssl() ) );
		$lines[] = array() === $added ? __( 'WP-Edits adds no header now.', 'wpe-tuo' ) : sprintf( /* translators: %s: header names. */ __( 'WP-Edits adds: %s', 'wpe-tuo' ), implode( ', ', $added ) );
		if ( 'off' !== $settings['hsts'] && empty( $env['https'] ) ) {
			$lines[] = __( 'HSTS waits until the site address is https://.', 'wpe-tuo' );
		}
		if ( 'off' !== $settings['csp'] ) {
			$lines = array_merge( $lines, self::report_lines() );
		}
		return $lines;
	}

	/**
	 * The policy header: name and value, or null when CSP is off or the policy empty.
	 *
	 * @param array<string, mixed> $settings Module settings.
	 * @return array{string, string}|null
	 */
	private static function csp( array $settings ): ?array {
		$mode   = $settings['csp'] ?? 'off';
		$policy = trim( rtrim( trim( (string) ( $settings['csp_policy'] ?? '' ) ), ';' ) );
		if ( ( 'report_only' !== $mode && 'enforce' !== $mode ) || '' === $policy ) {
			return null;
		}
		$parts  = array( $policy );
		$frames = $settings['frames'] ?? 'off';
		if ( 'sameorigin' === $frames ) {
			$parts[] = "frame-ancestors 'self'";
		} elseif ( 'deny' === $frames ) {
			$parts[] = "frame-ancestors 'none'";
		}
		$parts[] = 'report-uri ' . self::report_url();
		return array( 'enforce' === $mode ? 'Content-Security-Policy' : 'Content-Security-Policy-Report-Only', implode( '; ', $parts ) );
	}

	/**
	 * The most frequent reports, and a warning when the REST API settings keep them out.
	 *
	 * @return list<string>
	 */
	private static function report_lines(): array {
		$lines = array();
		$mode  = Options::is_on( 'rest_access' ) ? ( Options::settings( 'rest_access' )['mode'] ?? 'allowlist' ) : 'allowlist';
		if ( 'allowlist' !== $mode ) {
			$lines[] = __( 'REST API access is limited to signed-in users, so browsers cannot deliver CSP reports. Use its allow-list mode to collect them.', 'wpe-tuo' );
		}
		$top = CspCollector::top( 10 );
		if ( array() === $top ) {
			$lines[] = __( 'No CSP reports yet.', 'wpe-tuo' );
			return $lines;
		}
		$lines[] = __( 'Most reported (directive, blocked source, count):', 'wpe-tuo' );
		foreach ( $top as $key => $count ) {
			[ $directive, $source ] = array_pad( explode( '|', $key, 2 ), 2, '' );
			$lines[]                = sprintf( '%s, %s: %d', $directive, $source, $count );
		}
		return $lines;
	}
}
