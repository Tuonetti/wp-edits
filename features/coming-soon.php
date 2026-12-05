<?php
/**
 * Coming Soon mode.
 *
 * @package WP_Edits_By_Tuonetti
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Cookie value that lets a visitor past the Coming Soon page.
 *
 * Signed with the site's own secret salt, so it cannot be worked out from the
 * access key alone. Changing the key makes old cookies stop working.
 *
 * @param string $access_key The site's access key.
 * @return string
 */
function wpe_tuo_coming_soon_token( $access_key ) {
	return hash_hmac( 'sha256', 'wpe_cs_access|' . $access_key, wp_salt( 'auth' ) );
}

wpe_register_feature([
	'id'          => 'coming_soon',
	'title'       => 'Coming Soon Mode',
	'description' => 'Show a customizable Coming Soon page to visitors. Admins always bypass. A secret link sets a signed cookie for preview access. The REST API is not covered: to hide content there too, also turn on "Restrict REST API".',
	'default'     => false,
	'fields'      => [
		[
			'id'              => 'access_key',
			'label'           => 'Secret Access Key (URL parameter)',
			'type'            => 'text',
			'sanitize'        => 'text',
			'random_if_empty' => true,
			'help'            => 'Visitors unlock access by visiting ?access=yourkey. Leave empty to get a new random key. Changing the key ends access for everyone who used the old one.',
		],
		[
			'id'      => 'cookie_days',
			'label'   => 'Access Cookie Duration (days)',
			'type'    => 'number',
			'default' => 30,
			'min'     => 1,
			'max'     => 365,
			'help'    => 'How long a visitor\'s bypass cookie stays valid (1–365).',
		],
		[
			'id'       => 'bypass_logged_in',
			'label'    => 'Allow all logged-in users to bypass',
			'type'     => 'checkbox',
			'default'  => 0,
			'help'     => 'Lets editors and authors view the site while it is under construction.',
		],
		[
			'id'       => 'show_login_link',
			'label'    => 'Show admin login link on page',
			'type'     => 'checkbox',
			'default'  => 1,
			'help'     => 'Adds a small login link at the bottom of the Coming Soon page.',
		],
		[
			'id'       => 'logo_url',
			'label'    => 'Logo URL',
			'type'     => 'text',
			'sanitize' => 'url',
			'default'  => 'https://s3.eu-north-1.amazonaws.com/static.tuonetti/brand/tuonetti_logo_Logo_Transaprent_Horizontal_White.png',
			'help'     => 'Displayed at the top of the Coming Soon page.',
		],
		[
			'id'      => 'message',
			'label'   => 'Message',
			'type'    => 'text',
			'sanitize' => 'text',
			'default' => 'Sivusto rakenteilla. Sivustoa kehittää Tuonetti.',
			'help'    => 'Displayed below the logo.',
		],
	],
	'callback'    => function( $settings ) {

		// Priority 0: before core's canonical redirects and sitemaps.
		add_action( 'template_redirect', function() use ( $settings ) {

			// Admins always pass
			if ( current_user_can( 'manage_options' ) ) {
				return;
			}

			// Optionally allow all logged-in users
			if ( ! empty( $settings['bypass_logged_in'] ) && is_user_logged_in() ) {
				return;
			}

			$access_key  = trim( (string) ( $settings['access_key'] ?? '' ) );
			$cookie_days = min( 365, max( 1, absint( $settings['cookie_days'] ?? 30 ) ) );

			// An empty key never opens the site.
			if ( '' !== $access_key ) {
				$valid_token = wpe_tuo_coming_soon_token( $access_key );

				// Allow visitors with a valid signed cookie
				$cookie_val = isset( $_COOKIE['wpe_cs_access'] ) ? sanitize_text_field( wp_unslash( $_COOKIE['wpe_cs_access'] ) ) : '';
				if ( '' !== $cookie_val && hash_equals( $valid_token, $cookie_val ) ) {
					return;
				}

				// Allow visitors presenting the secret key in the link, then drop it from the address
				$param = isset( $_GET['access'] ) ? sanitize_text_field( wp_unslash( $_GET['access'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- the key itself is the credential.
				if ( '' !== $param && hash_equals( $access_key, $param ) ) {
					setcookie( 'wpe_cs_access', $valid_token, [
						'expires'  => time() + ( DAY_IN_SECONDS * $cookie_days ),
						'path'     => COOKIEPATH ? COOKIEPATH : '/',
						'domain'   => COOKIE_DOMAIN ? COOKIE_DOMAIN : '',
						'httponly' => true,
						'secure'   => is_ssl(),
						'samesite' => 'Lax',
					] );
					nocache_headers();
					wp_safe_redirect( remove_query_arg( 'access' ) );
					exit;
				}
			}

			// Show Coming Soon page
			while ( ob_get_level() ) {
				ob_end_clean();
			}

			status_header( 503 );
			nocache_headers();
			header( 'Content-Type: text/html; charset=UTF-8' );
			header( 'Retry-After: 3600' );
			header( 'X-Robots-Tag: noindex, nofollow' );

			$logo            = (string) ( $settings['logo_url'] ?? '' );
			$message         = (string) ( $settings['message'] ?? '' );
			$show_login_link = ! empty( $settings['show_login_link'] );

			echo '<!DOCTYPE html>
<html lang="fi">
<head>
	<meta charset="UTF-8">
	<title>Sivusto rakenteilla</title>
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<meta name="robots" content="noindex, nofollow">
	<style>
		*{box-sizing:border-box;margin:0;padding:0}
		body{background:#000;color:#fff;font-family:Arial,sans-serif;display:flex;flex-direction:column;justify-content:center;align-items:center;min-height:100vh;text-align:center;padding:20px}
		.logo{max-width:500px;width:100%;height:auto;margin-bottom:20px}
		.text{font-size:1.2em}
		.login-link{margin-top:40px;font-size:.8em;opacity:.4}
		.login-link a{color:inherit}
		@media(max-width:480px){.logo{max-width:100%}}
	</style>
</head>
<body>
	' . ( '' !== $logo ? '<img class="logo" src="' . esc_url( $logo ) . '" alt="Logo">' : '' ) . '
	<div class="text">' . esc_html( $message ) . '</div>
	' . ( $show_login_link ? '<div class="login-link"><a href="' . esc_url( wp_login_url( home_url( '/' ) ) ) . '">Admin login</a></div>' : '' ) . '
</body>
</html>';
			exit();
		}, 0 );
	},
]);
