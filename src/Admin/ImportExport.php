<?php
/**
 * The Tools tab: export, import and the host summary.
 *
 * @package WP_Edits_By_Tuonetti
 */

declare(strict_types=1);

namespace Tuonetti\WPEdits\Admin;

use Tuonetti\WPEdits\Access;
use Tuonetti\WPEdits\Environment;
use Tuonetti\WPEdits\Settings;

/**
 * Export downloads a JSON file without secrets; import applies one through Settings::import_json().
 */
final class ImportExport {

	/**
	 * Print the Tools tab.
	 */
	public static function render(): void {
		$post = esc_url( admin_url( 'admin-post.php' ) );

		printf( '<h2>%s</h2>', esc_html__( 'Export', 'wpe-tuo' ) );
		printf( '<p>%s</p>', esc_html__( 'Download this site\'s WP-Edits settings as a file. Secrets such as access keys and webhook addresses are never included.', 'wpe-tuo' ) );
		printf( '<form method="post" action="%s"><input type="hidden" name="action" value="wpe_tuo_export">', $post ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
		wp_nonce_field( 'wpe_tuo_export' );
		submit_button( __( 'Download export', 'wpe-tuo' ), 'secondary', 'submit', false );
		echo '</form>';

		printf( '<h2>%s</h2>', esc_html__( 'Import', 'wpe-tuo' ) );
		printf( '<p>%s</p>', esc_html__( 'Apply an export file from another site. Modules not in the file are turned off. Secrets on this site stay as they are. Nothing changes if any part of the file is wrong.', 'wpe-tuo' ) );
		printf( '<form method="post" action="%s" enctype="multipart/form-data"><input type="hidden" name="action" value="wpe_tuo_import">', $post ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
		wp_nonce_field( 'wpe_tuo_import' );
		echo '<p><input type="file" name="wpe_tuo_import_file" accept="application/json,.json" required></p>';
		printf( '<p><label><input type="checkbox" name="confirm_risky" value="1"> %s</label></p>', esc_html__( 'Also turn on modules that need a confirmation.', 'wpe-tuo' ) );
		submit_button( __( 'Import', 'wpe-tuo' ), 'secondary', 'submit', false );
		echo '</form>';

		self::render_environment( $post );
	}

	/**
	 * Send the export file (admin-post wpe_tuo_export).
	 */
	public static function handle_export(): void {
		check_admin_referer( 'wpe_tuo_export' );
		self::require_manager();
		$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="wp-edits-' . sanitize_file_name( $host ) . '-' . gmdate( 'Y-m-d' ) . '.json"' );
		echo wp_json_encode( Settings::export(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );
		exit;
	}

	/**
	 * Apply an uploaded export (admin-post wpe_tuo_import).
	 */
	public static function handle_import(): void {
		check_admin_referer( 'wpe_tuo_import' );
		self::require_manager();
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- the temporary path is only checked with is_uploaded_file() and read.
		$tmp     = isset( $_FILES['wpe_tuo_import_file']['tmp_name'] ) && is_string( $_FILES['wpe_tuo_import_file']['tmp_name'] ) ? $_FILES['wpe_tuo_import_file']['tmp_name'] : '';
		$content = '' !== $tmp && is_uploaded_file( $tmp ) ? file_get_contents( $tmp, false, null, 0, Settings::IMPORT_MAX_BYTES + 1 ) : false; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- uploaded file.
		if ( false === $content ) {
			Page::finish(
				'tools',
				array(
					array(
						'type'    => 'error',
						'message' => __( 'No file was uploaded.', 'wpe-tuo' ),
					),
				)
			);
			return;
		}
		$result = Settings::import_json( $content, get_current_user_id(), ! empty( $_POST['confirm_risky'] ) );
		Page::finish(
			'tools',
			array(
				is_wp_error( $result )
					? array(
						'type'    => 'error',
						'message' => $result->get_error_message(),
					)
					: array(
						'type'    => 'success',
						'message' => __( 'Settings imported.', 'wpe-tuo' ),
					),
			)
		);
	}

	/**
	 * Check the host again (admin-post wpe_tuo_env_check).
	 */
	public static function handle_env_check(): void {
		check_admin_referer( 'wpe_tuo_env_check' );
		self::require_manager();
		Environment::refresh();
		Page::finish(
			'tools',
			array(
				array(
					'type'    => 'success',
					'message' => __( 'Host details checked.', 'wpe-tuo' ),
				),
			)
		);
	}

	private static function require_manager(): void {
		if ( ! Access::can_manage() ) {
			wp_die( esc_html__( 'You are not allowed to change WP-Edits.', 'wpe-tuo' ), 403 );
		}
	}

	/**
	 * What WP-Edits knows about the host, with a "Check now" button.
	 *
	 * @param string $post Escaped admin-post URL.
	 */
	private static function render_environment( string $post ): void {
		$env     = Environment::get();
		$unknown = __( 'not known', 'wpe-tuo' );
		$yes_no  = static fn( $value ) => null === $value ? $unknown : ( $value ? __( 'yes', 'wpe-tuo' ) : __( 'no', 'wpe-tuo' ) );
		$rows    = array(
			__( 'CDN or proxy in front', 'wpe-tuo' )   => null === $env['cdn'] ? __( 'none found', 'wpe-tuo' ) : (string) $env['cdn'],
			__( 'Local reverse proxy', 'wpe-tuo' )     => $yes_no( $env['local_proxy'] ),
			__( 'Web server', 'wpe-tuo' )              => (string) $env['server'],
			__( 'PHP mode', 'wpe-tuo' )                => (string) $env['sapi'],
			__( 'Hosting panel', 'wpe-tuo' )           => null === $env['panel'] ? $unknown : (string) $env['panel'],
			__( 'Managed host', 'wpe-tuo' )            => null === $env['managed'] ? __( 'none found', 'wpe-tuo' ) : (string) $env['managed'],
			__( 'Request to itself', 'wpe-tuo' )       => null === $env['loopback'] ? $unknown : (string) $env['loopback'],
			__( 'Headers already sent', 'wpe-tuo' )    => is_array( $env['headers_present'] ) ? implode( ', ', $env['headers_present'] ) : $unknown,
			__( 'Page cache', 'wpe-tuo' )              => $yes_no( $env['page_cache'] ),
			__( 'Persistent object cache', 'wpe-tuo' ) => $yes_no( $env['object_cache'] ),
			__( 'OPcache', 'wpe-tuo' )                 => $yes_no( $env['opcache'] ),
			__( 'HTTPS', 'wpe-tuo' )                   => $yes_no( $env['https'] ),
			__( 'Last checked', 'wpe-tuo' )            => $env['checked_at'] > 0 ? wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $env['checked_at'] ) : __( 'never', 'wpe-tuo' ),
		);
		printf( '<h2>%s</h2><table class="widefat striped wpe-tuo-env"><tbody>', esc_html__( 'Host', 'wpe-tuo' ) );
		foreach ( $rows as $label => $value ) {
			printf( '<tr><th scope="row">%1$s</th><td>%2$s</td></tr>', esc_html( $label ), esc_html( (string) $value ) );
		}
		echo '</tbody></table>';
		printf( '<form method="post" action="%s"><input type="hidden" name="action" value="wpe_tuo_env_check">', $post ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the caller.
		wp_nonce_field( 'wpe_tuo_env_check' );
		submit_button( __( 'Check now', 'wpe-tuo' ), 'secondary', 'submit', false );
		echo '</form>';
	}
}
