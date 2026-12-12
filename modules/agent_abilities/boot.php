<?php
/**
 * Agent abilities.
 *
 * @package WP_Edits_By_Tuonetti
 */

use Tuonetti\WPEdits\Modules\AgentAbilities\Registry;

return static function ( array $settings ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- every boot closure takes settings.
	if ( ! function_exists( 'wp_register_ability' ) ) {
		return;
	}
	// The registry fires these the first time something asks for abilities, so nothing loads on a normal page view.
	add_action( 'wp_abilities_api_categories_init', array( Registry::class, 'categories' ) );
	add_action( 'wp_abilities_api_init', array( Registry::class, 'abilities' ) );
};
