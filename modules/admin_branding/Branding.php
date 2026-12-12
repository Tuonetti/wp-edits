<?php
/**
 * Admin branding: the admin bar menu, the footer line and the styles.
 *
 * @package WP_Edits_By_Tuonetti
 */

declare(strict_types=1);

namespace Tuonetti\WPEdits\Modules\AdminBranding;

use Tuonetti\WPEdits\Access;
use Tuonetti\WPEdits\Brand;

/**
 * The Tuonetti mark and menu in place of the WordPress logo, for every user.
 */
final class Branding {

	public const HANDLE = 'wpe-tuo-branding';

	/**
	 * Swap the WordPress logo menu for the Tuonetti one.
	 *
	 * @param mixed $bar The admin bar.
	 */
	public static function admin_bar( $bar ): void {
		if ( ! $bar instanceof \WP_Admin_Bar ) {
			return;
		}
		$bar->remove_node( 'wp-logo' );
		$bar->add_node(
			array(
				'id'    => 'wpe-tuo',
				'title' => '<span class="wpe-tuo-ab-icon" aria-hidden="true">' . wp_kses( Brand::svg( 'mark' ), Brand::svg_kses() ) . '</span>'
					. '<span class="screen-reader-text">' . esc_html__( 'Tuonetti', 'wpe-tuo' ) . '</span>',
				// A link, so keyboard users can reach the menu; it opens the Tuonetti box on the dashboard.
				'href'  => admin_url( 'index.php#' . Dashboard::WIDGET ),
				'meta'  => array( 'menu_title' => __( 'Tuonetti', 'wpe-tuo' ) ),
			)
		);
		$bar->add_node(
			array(
				'parent' => 'wpe-tuo',
				'id'     => 'wpe-tuo-support',
				/* translators: %s: Tuonetti's support email address. */
				'title'  => esc_html( sprintf( __( 'Support: %s', 'wpe-tuo' ), Brand::SUPPORT_EMAIL ) ),
				'href'   => 'mailto:' . Brand::SUPPORT_EMAIL,
			)
		);
		$bar->add_node(
			array(
				'parent' => 'wpe-tuo',
				'id'     => 'wpe-tuo-portal',
				'title'  => esc_html__( 'Client portal', 'wpe-tuo' ),
				'href'   => Brand::PORTAL_URL,
				'meta'   => array(
					'target' => '_blank',
					'rel'    => 'noopener',
				),
			)
		);
		if ( Access::can_manage() ) {
			$bar->add_node(
				array(
					'parent' => 'wpe-tuo',
					'id'     => 'wpe-tuo-status',
					'title'  => esc_html__( 'Site status', 'wpe-tuo' ),
					'href'   => admin_url( 'index.php#' . Dashboard::WIDGET ),
				)
			);
		}
	}

	/**
	 * The admin footer line.
	 *
	 * @param mixed $text Core's footer text.
	 */
	public static function footer( $text ): string {
		unset( $text );
		return self::line();
	}

	/**
	 * "Site maintained by Tuonetti" with the support link, as safe HTML.
	 */
	public static function line(): string {
		$link = '<a href="' . esc_url( 'mailto:' . Brand::SUPPORT_EMAIL ) . '">' . esc_html( Brand::SUPPORT_EMAIL ) . '</a>';
		/* translators: %s: Tuonetti's support email address as a link. */
		return sprintf( esc_html__( 'Site maintained by Tuonetti. Support: %s', 'wpe-tuo' ), $link );
	}

	/**
	 * Size the mark in the admin bar and style the dashboard box. On the site only when the admin bar shows.
	 */
	public static function assets(): void {
		if ( ! is_admin() && ! is_admin_bar_showing() ) {
			return;
		}
		wp_enqueue_style( self::HANDLE, WPE_TUO_URL . 'assets/admin/branding.css', array(), WPE_TUO_VERSION );
	}
}
