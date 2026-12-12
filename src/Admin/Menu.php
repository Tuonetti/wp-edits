<?php
/**
 * The Tuonetti admin menu and the hooks of the admin screens.
 *
 * @package WP_Edits_By_Tuonetti
 */

declare(strict_types=1);

namespace Tuonetti\WPEdits\Admin;

use Tuonetti\WPEdits\Access;
use Tuonetti\WPEdits\Brand;

/**
 * Registered only in wp-admin. The menu is shown only to users who may manage WP-Edits.
 */
final class Menu {

	public const SLUG = 'wpe-tuo-settings';

	/** Where release notes live. */
	public const CHANGELOG_URL = 'https://github.com/Tuonetti/wp-edits/blob/main/CHANGELOG.md';

	/**
	 * Hook the admin screens.
	 */
	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'redirect_old_url' ), 1 );
		add_action( 'admin_menu', array( self::class, 'add_menu' ) );
		add_action( 'admin_enqueue_scripts', array( Page::class, 'enqueue' ) );
		add_action( 'admin_notices', array( Notices::class, 'render' ) );
		add_action( 'admin_post_wpe_tuo_save', array( Page::class, 'handle_save' ) );
		add_action( 'admin_post_wpe_tuo_export', array( ImportExport::class, 'handle_export' ) );
		add_action( 'admin_post_wpe_tuo_import', array( ImportExport::class, 'handle_import' ) );
		add_action( 'admin_post_wpe_tuo_env_check', array( ImportExport::class, 'handle_env_check' ) );
		add_action( 'admin_post_wpe_tuo_dismiss', array( Notices::class, 'handle_dismiss' ) );
		add_filter( 'plugin_row_meta', array( self::class, 'row_meta' ), 10, 2 );
	}

	/**
	 * Top-level Tuonetti menu with the mark as icon.
	 */
	public static function add_menu(): void {
		if ( ! Access::can_manage() ) {
			return;
		}
		add_menu_page(
			__( 'Tuonetti', 'wpe-tuo' ),
			__( 'Tuonetti', 'wpe-tuo' ),
			'manage_options',
			self::SLUG,
			array( Page::class, 'render' ),
			Brand::menu_icon(),
			81
		);
	}

	/**
	 * The 1.x settings page lived under Settings; send old links to the new place.
	 */
	public static function redirect_old_url(): void {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only redirect.
		if ( 'options-general.php' === ( $GLOBALS['pagenow'] ?? '' ) && self::SLUG === $page ) {
			wp_safe_redirect( admin_url( 'admin.php?page=' . self::SLUG ) );
			exit;
		}
	}

	/**
	 * Support and changelog links on the Plugins screen.
	 *
	 * @param array<int|string, string> $links Row links.
	 * @param string                    $file  Plugin file.
	 * @return array<int|string, string>
	 */
	public static function row_meta( array $links, string $file ): array {
		if ( plugin_basename( WPE_TUO_FILE ) !== $file ) {
			return $links;
		}
		$links[] = sprintf( '<a href="%s">%s</a>', esc_url( 'mailto:' . Brand::SUPPORT_EMAIL ), esc_html__( 'Support', 'wpe-tuo' ) );
		$links[] = sprintf( '<a href="%s">%s</a>', esc_url( self::CHANGELOG_URL ), esc_html__( 'Changelog', 'wpe-tuo' ) );
		return $links;
	}
}
