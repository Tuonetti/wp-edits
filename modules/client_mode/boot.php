<?php
/**
 * Client mode: permission checks, hidden menus and the daily MainWP check.
 *
 * @package WP_Edits_By_Tuonetti
 */

use Tuonetti\WPEdits\Modules\ClientMode\Caps;
use Tuonetti\WPEdits\Modules\ClientMode\MainWp;

return static function ( array $settings ): void {
	add_filter( 'user_has_cap', array( Caps::class, 'user_has_cap' ), 10, 4 );
	add_filter( 'map_meta_cap', array( Caps::class, 'map_meta_cap' ), 10, 4 );
	if ( array() !== (array) ( $settings['hide_menus'] ?? array() ) ) {
		add_action( 'admin_menu', array( Caps::class, 'hide_menus' ), 999 );
	}
	add_action( MainWp::EVENT, array( MainWp::class, 'sync' ) );
	add_action( 'admin_init', array( MainWp::class, 'install' ) );
};
