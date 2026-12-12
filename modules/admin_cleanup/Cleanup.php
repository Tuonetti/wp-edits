<?php
/**
 * Admin cleanup: the callbacks.
 *
 * @package WP_Edits_By_Tuonetti
 */

declare(strict_types=1);

namespace Tuonetti\WPEdits\Modules\AdminCleanup;

/**
 * Removes what the settings name, for the users they name.
 */
final class Cleanup {

	/** Dashboard widgets that can be hidden. */
	public const WIDGETS = array( 'dashboard_right_now', 'dashboard_activity', 'dashboard_quick_press', 'dashboard_primary', 'dashboard_site_health', 'welcome_panel', 'dashboard_recent_drafts' );

	/** Every place a dashboard widget can sit. */
	private const CONTEXTS = array( 'normal', 'side', 'column3', 'column4' );

	/**
	 * Remove the listed widgets, wherever the user has dragged them.
	 *
	 * @param list<string> $widgets Widget ids.
	 */
	public static function dashboard( array $widgets ): void {
		foreach ( $widgets as $id ) {
			if ( 'welcome_panel' === $id ) {
				remove_action( 'welcome_panel', 'wp_welcome_panel' );
				continue;
			}
			foreach ( self::CONTEXTS as $context ) {
				remove_meta_box( $id, 'dashboard', $context );
			}
		}
	}

	/**
	 * The account items show the name alone. WordPress up to 7.1 greets in the bar item
	 * (my-account), 7.2 in the account menu (user-info). Built from the same translated string
	 * core uses, so it works in every language; an item is left alone if it looks different.
	 *
	 * @param mixed $bar The admin bar.
	 */
	public static function howdy( $bar ): void {
		if ( ! $bar instanceof \WP_Admin_Bar ) {
			return;
		}
		$escaped = preg_quote( esc_html( wp_get_current_user()->display_name ), '#' );
		foreach ( array( 'my-account', 'user-info' ) as $id ) {
			$node = $bar->get_node( $id );
			if ( null === $node || ! is_string( $node->title ) ) {
				continue;
			}
			$title = $node->title;
			$plain = '';
			preg_match_all( '#<span class=(["\'])[^"\']*display-name[^"\']*\1>' . $escaped . '</span>#', $title, $spans );
			foreach ( array_unique( $spans[0] ) as $name ) {
				/* translators: %s: user's display name. */
				$howdy = sprintf( __( 'Howdy, %s' ), $name ); // phpcs:ignore WordPress.WP.I18n.MissingArgDomain -- core's own string, so it matches core's translation.
				if ( str_contains( $title, $howdy ) ) {
					$title = str_replace( $howdy, $name, $title );
					$plain = wp_strip_all_tags( $name );
				}
			}
			if ( '' === $plain ) {
				continue;
			}
			$args = array(
				'id'    => $id,
				'title' => $title,
			);
			if ( 'my-account' === $id ) {
				$args['meta']               = is_array( $node->meta ) ? $node->meta : array();
				$args['meta']['menu_title'] = $plain;
			}
			$bar->add_node( $args );
		}
	}

	/**
	 * The admin bar on the site, for administrators only.
	 *
	 * @param mixed $show Whether to show it.
	 * @return mixed
	 */
	public static function admin_bar( $show ) {
		return current_user_can( 'manage_options' ) ? $show : false;
	}

	/**
	 * Admin notices, for administrators only.
	 */
	public static function notices(): void {
		if ( current_user_can( 'manage_options' ) ) {
			return;
		}
		foreach ( array( 'admin_notices', 'all_admin_notices', 'user_admin_notices' ) as $hook ) {
			remove_all_actions( $hook );
		}
	}
}
