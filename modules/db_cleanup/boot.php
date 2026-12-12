<?php
/**
 * Database cleanup.
 *
 * @package WP_Edits_By_Tuonetti
 */

use Tuonetti\WPEdits\Modules\DbCleanup\Cleaner;

return static function ( array $settings ): void {
	add_action(
		Cleaner::EVENT,
		static function () use ( $settings ): void {
			Cleaner::run_event( $settings );
		}
	);
	// Puts the weekly event back if something removed it.
	add_action( 'admin_init', array( Cleaner::class, 'install' ) );
};
