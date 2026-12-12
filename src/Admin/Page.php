<?php
/**
 * The WP-Edits settings page.
 *
 * @package WP_Edits_By_Tuonetti
 */

declare(strict_types=1);

namespace Tuonetti\WPEdits\Admin;

use Tuonetti\WPEdits\Access;
use Tuonetti\WPEdits\Brand;
use Tuonetti\WPEdits\ModuleIndex;
use Tuonetti\WPEdits\Options;
use Tuonetti\WPEdits\Settings;

/**
 * One tab per module group plus Tools. Each tab is one form; every module in it
 * is saved through Settings::save_module(), and modules whose state and settings
 * did not change are left alone.
 */
final class Page {

	public const GROUPS = array( 'speed', 'security', 'content', 'admin', 'agency' );

	/**
	 * Print the page.
	 */
	public static function render(): void {
		if ( ! Access::can_manage() ) {
			wp_die( esc_html__( 'You are not allowed to change WP-Edits.', 'wpe-tuo' ), 403 );
		}
		$tab = self::current_tab();
		echo '<div class="wrap wpe-tuo">';
		printf(
			'<h1 class="wpe-tuo-title"><span class="wpe-tuo-logo" aria-hidden="true">%1$s</span><span class="screen-reader-text">%2$s</span></h1>',
			wp_kses( Brand::svg( 'horizontal' ), Brand::svg_kses() ),
			esc_html__( 'Tuonetti', 'wpe-tuo' )
		);
		self::render_results();
		echo '<nav class="nav-tab-wrapper wpe-tuo-tabs">';
		foreach ( self::tabs() as $slug => $label ) {
			printf(
				'<a href="%1$s" class="nav-tab%2$s">%3$s</a>',
				esc_url( self::url( $slug ) ),
				$slug === $tab ? ' nav-tab-active' : '',
				esc_html( $label )
			);
		}
		echo '</nav>';
		if ( 'tools' === $tab ) {
			ImportExport::render();
		} else {
			self::render_group( $tab );
		}
		echo '</div>';
	}

	/**
	 * Save one tab (admin-post wpe_tuo_save).
	 */
	public static function handle_save(): void {
		// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- every value is checked against its field type in Settings::save_module().
		$group = isset( $_POST['group'] ) ? sanitize_key( wp_unslash( $_POST['group'] ) ) : '';
		if ( ! in_array( $group, self::GROUPS, true ) ) {
			wp_die( esc_html__( 'Unknown settings group.', 'wpe-tuo' ), 400 );
		}
		check_admin_referer( 'wpe_tuo_save_' . $group );
		if ( ! Access::can_manage() ) {
			wp_die( esc_html__( 'You are not allowed to change WP-Edits.', 'wpe-tuo' ), 403 );
		}
		$modules  = isset( $_POST['modules'] ) && is_array( $_POST['modules'] ) ? wp_unslash( $_POST['modules'] ) : array();
		$settings = isset( $_POST['settings'] ) && is_array( $_POST['settings'] ) ? wp_unslash( $_POST['settings'] ) : array();
		$clear    = isset( $_POST['clear'] ) && is_array( $_POST['clear'] ) ? wp_unslash( $_POST['clear'] ) : array();
		$confirm  = isset( $_POST['confirm'] ) && is_array( $_POST['confirm'] ) ? wp_unslash( $_POST['confirm'] ) : array();
		// phpcs:enable

		$user    = get_current_user_id();
		$results = array();
		foreach ( self::modules_in( $group ) as $id => $entry ) {
			$catalog = Settings::catalogue( $id );
			if ( null === $catalog ) {
				continue;
			}
			$was_on = Options::is_on( $id );
			$on     = version_compare( (string) $GLOBALS['wp_version'], $entry['min_wp'], '<' ) ? $was_on : ! empty( $modules[ $id ] );
			$input  = Fields::from_post( $catalog, $settings[ $id ] ?? array(), $clear[ $id ] ?? array() );
			if ( $on === $was_on && self::unchanged( $id, $input ) ) {
				continue;
			}
			$result = Settings::save_module( $id, $on, $input, $user, ! empty( $confirm[ $id ] ) );
			if ( is_wp_error( $result ) ) {
				$results[] = array(
					'type'    => 'error',
					/* translators: 1: a name, 2: a detail about it (a module and what went wrong, or an option and its size). */
					'message' => sprintf( __( '%1$s: %2$s', 'wpe-tuo' ), (string) $catalog['title'], $result->get_error_message() ),
				);
			}
		}
		if ( array() === $results ) {
			$results[] = array(
				'type'    => 'success',
				'message' => __( 'Settings saved.', 'wpe-tuo' ),
			);
		}
		self::finish( $group, $results );
	}

	/**
	 * Store results for the next page view and go back to the tab.
	 *
	 * @param string                                       $tab     Tab to return to.
	 * @param list<array{type: string, message: string}> $results Messages.
	 */
	public static function finish( string $tab, array $results ): void {
		set_transient( 'wpe_tuo_save_' . get_current_user_id(), $results, MINUTE_IN_SECONDS );
		wp_safe_redirect( self::url( $tab ) );
		exit;
	}

	/**
	 * Styles and script for this screen only.
	 *
	 * @param string $hook Screen hook suffix.
	 */
	public static function enqueue( string $hook ): void {
		if ( 'toplevel_page_' . Menu::SLUG !== $hook ) {
			return;
		}
		wp_enqueue_style( 'wpe-tuo-settings', WPE_TUO_URL . 'assets/admin/settings.css', array(), WPE_TUO_VERSION );
		wp_enqueue_script(
			'wpe-tuo-settings',
			WPE_TUO_URL . 'assets/admin/settings.js',
			array(),
			WPE_TUO_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
	}

	/**
	 * Link to a tab.
	 *
	 * @param string $tab Tab slug.
	 */
	public static function url( string $tab ): string {
		return add_query_arg(
			array(
				'page' => Menu::SLUG,
				'tab'  => $tab,
			),
			admin_url( 'admin.php' )
		);
	}

	/**
	 * @return array<string, string> Slug => label.
	 */
	private static function tabs(): array {
		return array(
			'speed'    => __( 'Speed', 'wpe-tuo' ),
			'security' => __( 'Security', 'wpe-tuo' ),
			'content'  => __( 'Content', 'wpe-tuo' ),
			'admin'    => __( 'Admin', 'wpe-tuo' ),
			'agency'   => __( 'Agency', 'wpe-tuo' ),
			'tools'    => __( 'Tools', 'wpe-tuo' ),
		);
	}

	private static function current_tab(): string {
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only.
		return array_key_exists( $tab, self::tabs() ) ? $tab : 'speed';
	}

	/**
	 * @param string $group Group slug.
	 * @return array<string, array{group: string, min_wp: string, default_on: bool, boot: string, defaults: array<string, mixed>, secrets: list<string>, local: list<string>}>
	 */
	private static function modules_in( string $group ): array {
		return array_filter( ModuleIndex::all(), static fn( $entry ) => $group === $entry['group'] );
	}

	/**
	 * Whether posted input leaves a module's settings as they are.
	 *
	 * @param string               $id    Module id.
	 * @param array<string, mixed> $input Posted input.
	 */
	private static function unchanged( string $id, array $input ): bool {
		$checked = Settings::validate( $id, $input );
		if ( is_wp_error( $checked ) ) {
			return false;
		}
		$current = Options::settings( $id );
		return array_merge( $current, $checked ) === $current;
	}

	/**
	 * @param string $group Group slug.
	 */
	private static function render_group( string $group ): void {
		$modules = self::modules_in( $group );
		printf( '<form method="post" action="%s" class="wpe-tuo-form">', esc_url( admin_url( 'admin-post.php' ) ) );
		echo '<input type="hidden" name="action" value="wpe_tuo_save">';
		printf( '<input type="hidden" name="group" value="%s">', esc_attr( $group ) );
		wp_nonce_field( 'wpe_tuo_save_' . $group );
		if ( array() === $modules ) {
			printf( '<p>%s</p>', esc_html__( 'No modules in this group yet.', 'wpe-tuo' ) );
		}
		echo '<div class="wpe-tuo-cards">';
		foreach ( $modules as $id => $entry ) {
			$catalog = Settings::catalogue( $id );
			if ( null !== $catalog ) {
				Fields::card( $id, $entry, $catalog, Options::is_on( $id ), Options::settings( $id ) );
			}
		}
		echo '</div>';
		if ( array() !== $modules ) {
			submit_button( __( 'Save changes', 'wpe-tuo' ) );
		}
		echo '</form>';
	}

	/**
	 * Messages from the last save, shown once.
	 */
	private static function render_results(): void {
		$key     = 'wpe_tuo_save_' . get_current_user_id();
		$results = get_transient( $key );
		if ( ! is_array( $results ) ) {
			return;
		}
		delete_transient( $key );
		foreach ( $results as $result ) {
			if ( is_array( $result ) && is_string( $result['message'] ?? null ) ) {
				printf(
					'<div class="notice notice-%1$s"><p>%2$s</p></div>',
					'error' === ( $result['type'] ?? '' ) ? 'error' : 'success',
					esc_html( $result['message'] )
				);
			}
		}
	}
}
