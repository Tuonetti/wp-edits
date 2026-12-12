<?php
/**
 * WordPress 7 controls: names taken from WordPress 7.1's source, and the Connectors guard.
 *
 * @package WP_Edits_By_Tuonetti
 */

declare(strict_types=1);

namespace Tuonetti\WPEdits\Modules\Wp7Controls;

use Tuonetti\WPEdits\Access;

/**
 * Checked against WordPress 7.1.5 (github.com/WordPress/WordPress, tag 7.1.5):
 * - wp-includes/ai-client.php, wp_supports_ai(): returns false when WP_AI_SUPPORT is defined and
 *   false, otherwise apply_filters( 'wp_supports_ai', true ).
 * - wp-admin/menu.php: $submenu['options-general.php'][12] = Connectors, slug options-connectors.php,
 *   capability manage_options; wp-admin/admin.php fires "load-options-connectors.php" before it.
 */
final class Controls {

	/** Filter behind wp_supports_ai(). */
	public const AI_FILTER = 'wp_supports_ai';

	/** Connectors screen: parent menu and slug. */
	public const CONNECTORS_PARENT = 'options-general.php';

	public const CONNECTORS_SLUG = 'options-connectors.php';

	/** Fired by wp-admin/admin.php before the Connectors screen loads. */
	public const CONNECTORS_HOOK = 'load-options-connectors.php';

	/**
	 * Take Connectors out of the Settings menu for users outside the allow-list.
	 */
	public static function menu(): void {
		if ( ! Access::can_manage() ) {
			remove_submenu_page( self::CONNECTORS_PARENT, self::CONNECTORS_SLUG );
		}
	}

	/**
	 * Refuse a direct load of the Connectors screen for users outside the allow-list.
	 */
	public static function guard(): void {
		if ( Access::can_manage() ) {
			return;
		}
		wp_die(
			esc_html__( 'The Connectors screen is managed by Tuonetti on this site.', 'wpe-tuo' ),
			esc_html__( 'Not allowed', 'wpe-tuo' ),
			array( 'response' => 403 )
		);
	}
}
