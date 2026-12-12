<?php
/**
 * Admin cleanup: only the hooks for the settings that change something.
 *
 * @package WP_Edits_By_Tuonetti
 */

use Tuonetti\WPEdits\Modules\AdminCleanup\Cleanup;

return static function ( array $settings ): void {
	$widgets = array_values( array_intersect( (array) ( $settings['widgets'] ?? array() ), Cleanup::WIDGETS ) );
	if ( array() !== $widgets ) {
		add_action(
			'wp_dashboard_setup',
			static function () use ( $widgets ) {
				Cleanup::dashboard( $widgets );
			},
			999
		);
	}
	if ( ! empty( $settings['no_howdy'] ) ) {
		add_action( 'admin_bar_menu', array( Cleanup::class, 'howdy' ), 9999 );
	}
	if ( ! empty( $settings['admin_bar_admins_only'] ) ) {
		add_filter( 'show_admin_bar', array( Cleanup::class, 'admin_bar' ), 20 );
	}
	if ( ! empty( $settings['notices_admins_only'] ) ) {
		add_action( 'in_admin_header', array( Cleanup::class, 'notices' ), 1 );
	}
};
