<?php
/**
 * WordPress 7 controls.
 *
 * @package WP_Edits_By_Tuonetti
 */

use Tuonetti\WPEdits\Modules\Wp7Controls\Controls;

return static function ( array $settings ): void {
	if ( ! empty( $settings['ai_off'] ) && ! defined( 'WP_AI_SUPPORT' ) ) {
		add_filter( Controls::AI_FILTER, '__return_false', 20 );
	}
	if ( ! empty( $settings['hide_connectors'] ) && is_admin() ) {
		add_action( 'admin_menu', array( Controls::class, 'menu' ), 999 );
		add_action( Controls::CONNECTORS_HOOK, array( Controls::class, 'guard' ), 1 );
	}
};
