<?php
/**
 * Branded login page: the callbacks.
 *
 * @package WP_Edits_By_Tuonetti
 */

declare(strict_types=1);

namespace Tuonetti\WPEdits\Modules\LoginBranding;

use Tuonetti\WPEdits\Brand;

/**
 * Everything comes from the plugin's own files: no outside requests from the login page.
 */
final class Login {

	public const HANDLE = 'wpe-tuo-login';

	/**
	 * The login styles, with the colour logo as the heading's background.
	 */
	public static function assets(): void {
		wp_enqueue_style( self::HANDLE, WPE_TUO_URL . 'assets/login.css', array( 'login' ), WPE_TUO_VERSION );
	}

	/**
	 * The logo links to the site, not to WordPress.org.
	 *
	 * @param mixed $url Core's link.
	 */
	public static function logo_url( $url ): string {
		unset( $url );
		return home_url();
	}

	/**
	 * The logo's text is the site's name.
	 *
	 * @param mixed $text Core's text.
	 */
	public static function logo_text( $text ): string {
		unset( $text );
		return (string) get_bloginfo( 'name', 'display' );
	}

	/**
	 * "Site maintained by Tuonetti" with the support link, under the form.
	 */
	public static function footer(): void {
		$link = '<a href="' . esc_url( 'mailto:' . Brand::SUPPORT_EMAIL ) . '">' . esc_html( Brand::SUPPORT_EMAIL ) . '</a>';
		/* translators: %s: Tuonetti's support email address as a link. */
		echo '<p class="wpe-tuo-login-footer">' . sprintf( esc_html__( 'Site maintained by Tuonetti. Support: %s', 'wpe-tuo' ), $link ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the link is built from escaped parts.
	}
}
