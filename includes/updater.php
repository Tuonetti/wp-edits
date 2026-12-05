<?php
/**
 * Updates from the plugin's public GitHub releases.
 *
 * @package WP_Edits_By_Tuonetti
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use YahnisElsts\PluginUpdateChecker\v6\PucFactory;

/**
 * The only address an update package may come from.
 */
const WPE_TUO_PACKAGE_URL_PREFIX = 'https://github.com/Tuonetti/wp-edits/releases/download/';

/**
 * Start the update checker.
 *
 * It reads a small JSON file from the latest public release. No token or
 * account is needed, and nothing about the site is sent with the check.
 */
function wpe_tuo_register_updater() {
	if ( ! class_exists( PucFactory::class ) ) {
		// A copy built without its dependencies: run, but do not check for updates.
		return;
	}

	$checker = PucFactory::buildUpdateChecker( WPE_TUO_UPDATE_METADATA_URL, WPE_TUO_FILE, WPE_TUO_SLUG );

	// No site details in the request: no version, PHP version or locale.
	$checker->addQueryArgFilter(
		function () {
			return array();
		}
	);

	$checker->addHttpRequestArgFilter(
		function ( $options ) {
			$options['timeout']    = 10;
			$options['sslverify']  = true;
			$options['user-agent'] = 'WP-Edits-by-Tuonetti/' . WPE_TUO_VERSION;
			return $options;
		}
	);

	// Offer an update only when its package is one of this plugin's own releases.
	$checker->addResultFilter(
		function ( $info ) {
			if ( null === $info ) {
				return null;
			}
			if ( ! wpe_tuo_is_trusted_package_url( isset( $info->download_url ) ? (string) $info->download_url : '' ) ) {
				return null;
			}
			return $info;
		}
	);
}

/**
 * Whether a package address points at a release of the public repository.
 *
 * @param string $url Package address from the release metadata.
 * @return bool
 */
function wpe_tuo_is_trusted_package_url( $url ) {
	if ( 0 !== strpos( $url, WPE_TUO_PACKAGE_URL_PREFIX ) ) {
		return false;
	}
	$rest = substr( $url, strlen( WPE_TUO_PACKAGE_URL_PREFIX ) );
	// Expect exactly "v<version>/wp-edits-by-tuonetti.zip".
	return (bool) preg_match( '#^v[0-9]+\.[0-9]+\.[0-9]+/wp-edits-by-tuonetti\.zip$#', $rest );
}
