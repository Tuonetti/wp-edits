<?php
/**
 * Admin alerts.
 *
 * @package WP_Edits_By_Tuonetti
 */

use Tuonetti\WPEdits\Alerts;
use Tuonetti\WPEdits\Modules\AdminAlerts\Queue;
use Tuonetti\WPEdits\Modules\AdminAlerts\Sender;
use Tuonetti\WPEdits\Modules\AdminAlerts\Watch;

return static function ( array $settings ): void {
	add_action( Queue::EVENT, static fn() => Sender::flush() );
	add_filter( 'wp_pre_insert_user_data', array( Watch::class, 'before_insert' ), 10, 2 );
	add_action( 'user_register', array( Watch::class, 'registered' ) );
	add_action( 'add_user_role', array( Watch::class, 'role_added' ), 10, 2 );
	add_action( 'granted_super_admin', array( Watch::class, 'super_admin' ) );
	add_action( 'upgrader_process_complete', array( Watch::class, 'upgraded' ), 10, 2 );
	add_action( 'activated_plugin', array( Watch::class, 'activated' ), 10, 2 );
	add_action( 'switch_theme', array( Watch::class, 'theme' ), 10, 3 );
	add_action(
		'wpe_tuo_settings_changed',
		static function ( $id, $before, $after, $actor ) use ( $settings ): void {
			$context = Watch::settings_context( (string) $id, (array) $before, (array) $after, (int) $actor );
			if ( 'admin_alerts' === $id && 'off' === $context['change'] ) {
				// The facade is silent from now on, so the last alert goes out here, to the addresses set before.
				Sender::farewell( $context, $settings );
				return;
			}
			Alerts::notify( 'settings_changed', $context );
		},
		10,
		4
	);
};
