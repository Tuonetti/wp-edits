<?php
/**
 * Heartbeat and autosave.
 *
 * @package WP_Edits_By_Tuonetti
 */

use Tuonetti\WPEdits\Modules\HeartbeatAutosave\Heartbeat;

return static function ( array $settings ): void {
	$place = Heartbeat::place( is_admin(), (string) ( $GLOBALS['pagenow'] ?? '' ) );
	$mode  = (string) ( $settings[ 'heartbeat_' . $place ] ?? 'normal' );
	if ( 'off' === $mode ) {
		add_action( 'init', array( Heartbeat::class, 'deregister' ), 1 );
	} elseif ( 'custom' === $mode ) {
		Heartbeat::$interval = (int) ( $settings['interval'] ?? 60 );
		add_filter( 'heartbeat_settings', array( Heartbeat::class, 'interval' ) );
	}

	$autosave = (int) ( $settings['autosave'] ?? 0 );
	if ( $autosave > 0 ) {
		Heartbeat::$autosave = $autosave;
		if ( ! defined( 'AUTOSAVE_INTERVAL' ) ) {
			// Read by the classic editor; WordPress defines its default right after plugins load.
			define( 'AUTOSAVE_INTERVAL', $autosave );
		}
		add_filter( 'block_editor_settings_all', array( Heartbeat::class, 'autosave' ) );
	}

	$revisions = (int) ( $settings['revisions'] ?? -1 );
	$by_type   = array_map( 'intval', (array) ( $settings['revisions_by_type'] ?? array() ) );
	if ( -1 !== $revisions || array() !== $by_type ) {
		Heartbeat::$revisions = $revisions;
		Heartbeat::$by_type   = $by_type;
		add_filter( 'wp_revisions_to_keep', array( Heartbeat::class, 'revisions' ), 10, 2 );
	}
};
