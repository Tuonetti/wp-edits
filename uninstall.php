<?php
/**
 * Removes everything the plugin stored when it is deleted from the Plugins screen:
 * options, transients, user and post meta, scheduled events and the login table, on every site.
 * The plugin's classes are not loaded here, so this file stands alone.
 *
 * @package WP_Edits_By_Tuonetti
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

( static function (): void {
	global $wpdb;

	$prefix = $wpdb->esc_like( 'wpe_tuo_' ) . '%';

	$one_site = static function () use ( $wpdb, $prefix ): void {
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- uninstall removes the plugin's own rows by prefix.
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
				$prefix,
				$wpdb->esc_like( '_transient_wpe_tuo_' ) . '%',
				$wpdb->esc_like( '_transient_timeout_wpe_tuo_' ) . '%'
			)
		);
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE %s", $wpdb->esc_like( '_wpe_tuo_' ) . '%' ) );
		$wpdb->query( 'DROP TABLE IF EXISTS `' . esc_sql( $wpdb->prefix . 'wpe_tuo_login' ) . '`' ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange -- the table name is the plugin's own.
		// phpcs:enable
		delete_option( 'external_updates-wp-edits-by-tuonetti' );

		$hooks = array();
		foreach ( _get_cron_array() as $events ) {
			foreach ( array_keys( $events ) as $hook ) {
				if ( str_starts_with( (string) $hook, 'wpe_tuo_' ) ) {
					$hooks[ $hook ] = true;
				}
			}
		}
		foreach ( array_keys( $hooks ) as $hook ) {
			wp_unschedule_hook( $hook );
		}
		wp_cache_delete( 'alloptions', 'options' );
	};

	if ( is_multisite() ) {
		foreach ( get_sites(
			array(
				'fields' => 'ids',
				'number' => 0,
			)
		) as $site_id ) {
			switch_to_blog( (int) $site_id );
			$one_site();
			restore_current_blog();
		}
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->sitemeta} WHERE meta_key LIKE %s", $prefix ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	} else {
		$one_site();
	}

	// One users table for the whole network.
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE %s", $prefix ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	delete_site_option( 'external_updates-wp-edits-by-tuonetti' );
} )();
