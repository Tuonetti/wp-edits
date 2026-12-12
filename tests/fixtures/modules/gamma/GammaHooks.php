<?php
declare(strict_types=1);

namespace Tuonetti\WPEdits\Tests\Fixtures;

/**
 * Catalogue callbacks of the gamma fixture module. Each call is recorded.
 */
final class GammaHooks {

	public static function install( array $settings ): void {
		$GLOBALS['wpe_fixture_calls'][] = 'install';
	}

	public static function uninstall( array $settings ): void {
		$GLOBALS['wpe_fixture_calls'][] = 'uninstall';
	}

	/** Refuses count 299; otherwise records the call and returns the settings. */
	public static function normalize( array $settings, int $actor, bool $on ) {
		if ( 299 === $settings['count'] ) {
			return new \WP_Error( 'fixture_refuses', 'Gamma refuses 299.' );
		}
		$GLOBALS['wpe_fixture_calls'][] = 'normalize';
		return $settings;
	}
}
