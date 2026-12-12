<?php
/**
 * Updates from the plugin's public GitHub releases.
 *
 * @package WP_Edits_By_Tuonetti
 */

declare(strict_types=1);

namespace Tuonetti\WPEdits;

use YahnisElsts\PluginUpdateChecker\v6\PucFactory;

/**
 * Starts the bundled update checker. It reads a small JSON file from the
 * latest public release: no token or account is needed, and nothing about the
 * site is sent with the check.
 */
final class Updater {

	/**
	 * The only address an update package may come from.
	 */
	public const PACKAGE_URL_PREFIX = 'https://github.com/Tuonetti/wp-edits/releases/download/';

	/**
	 * Start the update checker in wp-admin, cron and WP-CLI. Anywhere else, start it
	 * only when something reads the plugin update list: MainWP and similar tools read
	 * and apply updates in a signed front-end request. A visitor's page view never
	 * reads that list, so it builds nothing.
	 */
	public static function register(): void {
		if ( is_admin() || wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			self::build();
			return;
		}
		add_filter( 'site_transient_update_plugins', array( self::class, 'build_on_read' ), 1 );
	}

	/**
	 * site_transient_update_plugins, first read outside wp-admin: start the checker, whose
	 * own filter on this hook then runs later in the same read.
	 *
	 * @param mixed $value The update list.
	 * @return mixed
	 */
	public static function build_on_read( $value ) {
		// Started already when its own request filter is in place. (Removing this filter
		// mid-read would make WordPress skip the checker's filter in this same read.)
		if ( false === has_filter( 'puc_request_info_query_args-' . WPE_TUO_SLUG ) ) {
			self::build();
		}
		return $value;
	}

	/**
	 * Build the update checker with its filters.
	 */
	private static function build(): void {
		if ( ! class_exists( PucFactory::class, false ) ) {
			$loader = WPE_TUO_DIR . 'lib/plugin-update-checker/plugin-update-checker.php';
			if ( ! is_file( $loader ) ) {
				// A copy built without its libraries: run, but do not check for updates.
				return;
			}
			require_once $loader;
		}

		$checker = PucFactory::buildUpdateChecker( WPE_TUO_UPDATE_METADATA_URL, WPE_TUO_FILE, WPE_TUO_SLUG );

		// No site details in the request: no version, PHP version or locale.
		$checker->addQueryArgFilter( static fn(): array => array() );

		$checker->addHttpRequestArgFilter(
			static function ( $options ) {
				$options               = is_array( $options ) ? $options : array();
				$options['timeout']    = 10;
				$options['sslverify']  = true;
				$options['user-agent'] = 'WP-Edits-by-Tuonetti/' . WPE_TUO_VERSION;
				return $options;
			}
		);

		// Offer an update only when its package is one of this plugin's own releases.
		$checker->addResultFilter(
			static function ( $info ) {
				if ( ! is_object( $info ) ) {
					return null;
				}
				$url = isset( $info->download_url ) && is_string( $info->download_url ) ? $info->download_url : '';
				return self::is_trusted_package_url( $url ) ? $info : null;
			}
		);
	}

	/**
	 * Whether a package address points at a release of the public repository:
	 * exactly "<prefix>v<major>.<minor>.<patch>/wp-edits-by-tuonetti.zip".
	 *
	 * @param string $url Package address from the release metadata.
	 */
	public static function is_trusted_package_url( string $url ): bool {
		if ( ! str_starts_with( $url, self::PACKAGE_URL_PREFIX ) ) {
			return false;
		}
		$rest = substr( $url, strlen( self::PACKAGE_URL_PREFIX ) );
		return 1 === preg_match( '#^v[0-9]+\.[0-9]+\.[0-9]+/wp-edits-by-tuonetti\.zip$#D', $rest );
	}
}
