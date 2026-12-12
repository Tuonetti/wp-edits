<?php
/**
 * Answers feed requests.
 *
 * @package WP_Edits_By_Tuonetti
 */

declare(strict_types=1);

namespace Tuonetti\WPEdits\Modules\FeedsOff;

/**
 * A feed request gets "not found" or a permanent redirect to the front page.
 */
final class Feeds {

	/** Whether feed requests are sent to the front page. */
	public static bool $redirect = false;

	/**
	 * Stop a feed request before WordPress builds it.
	 */
	public static function template_redirect(): void {
		if ( ! is_feed() ) {
			return;
		}
		if ( self::$redirect ) {
			wp_safe_redirect( home_url( '/' ), 301 );
			exit;
		}
		wp_die(
			esc_html__( 'This site has no feeds.', 'wpe-tuo' ),
			esc_html__( 'Not found', 'wpe-tuo' ),
			array( 'response' => 404 )
		);
	}
}
