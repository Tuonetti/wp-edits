<?php
/**
 * Removes the plugin's data when it is deleted from the Plugins screen.
 *
 * @package WP_Edits_By_Tuonetti
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'wpe_tuo_options' );
delete_option( 'wpe_tuo_db_version' );
delete_option( 'wpe_tuo_notice_access_key_changed' );
delete_option( 'external_updates-wp-edits-by-tuonetti' );
delete_site_option( 'external_updates-wp-edits-by-tuonetti' );
