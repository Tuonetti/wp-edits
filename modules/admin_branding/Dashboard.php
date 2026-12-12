<?php
/**
 * Admin branding: the Tuonetti dashboard box.
 *
 * @package WP_Edits_By_Tuonetti
 */

declare(strict_types=1);

namespace Tuonetti\WPEdits\Modules\AdminBranding;

use Tuonetti\WPEdits\Brand;

/**
 * Logo, who maintains the site, how to get help, and the hosting health summary.
 */
final class Dashboard {

	public const WIDGET = 'wpe_tuo_dashboard';

	/** Filter that the site health module fills with its summary. */
	public const HEALTH_FILTER = 'wpe_tuo_dashboard_health';

	/**
	 * Register the box at the top of the first column.
	 */
	public static function add(): void {
		wp_add_dashboard_widget( self::WIDGET, __( 'Tuonetti', 'wpe-tuo' ), array( self::class, 'render' ), null, null, 'normal', 'high' );
	}

	/**
	 * The box itself.
	 */
	public static function render(): void {
		$email  = '<a href="' . esc_url( 'mailto:' . Brand::SUPPORT_EMAIL ) . '">' . esc_html( Brand::SUPPORT_EMAIL ) . '</a>';
		$portal = '<a href="' . esc_url( Brand::PORTAL_URL ) . '" target="_blank" rel="noopener">' . esc_html( (string) wp_parse_url( Brand::PORTAL_URL, PHP_URL_HOST ) ) . '</a>';
		echo '<div class="wpe-tuo-dashboard">';
		echo '<div class="wpe-tuo-dashboard-logo">' . wp_kses( Brand::svg( 'horizontal' ), Brand::svg_kses() ) . '</div>';
		echo '<p><strong>' . esc_html__( 'This site is maintained by Tuonetti.', 'wpe-tuo' ) . '</strong></p>';
		/* translators: 1: support email address as a link, 2: client portal address as a link. */
		echo '<p>' . sprintf( esc_html__( 'Need help? Email %1$s or sign in to the client portal at %2$s.', 'wpe-tuo' ), $email, $portal ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- both links are built from escaped parts above.
		self::health_slot();
		echo '</div>';
	}

	/**
	 * The hosting health summary, from the site health module. Empty when nothing fills it.
	 */
	public static function health_slot(): void {
		$html = apply_filters( 'wpe_tuo_dashboard_health', '' );
		if ( ! is_string( $html ) || '' === $html ) {
			return;
		}
		echo '<div class="wpe-tuo-dashboard-health">' . wp_kses_post( $html ) . '</div>';
	}
}
