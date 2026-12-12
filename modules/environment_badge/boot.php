<?php
/**
 * Environment badge and staging safety.
 *
 * @package WP_Edits_By_Tuonetti
 */

use Tuonetti\WPEdits\Modules\EnvironmentBadge\Badge;
use Tuonetti\WPEdits\Modules\EnvironmentBadge\Safety;

return static function ( array $settings ): void {
	add_action( 'admin_bar_menu', array( Badge::class, 'admin_bar' ), 100 );
	Safety::register( $settings, wp_get_environment_type() );
	add_action(
		'admin_notices',
		static function () use ( $settings ) {
			Safety::notice( $settings, wp_get_environment_type() );
		}
	);
};
