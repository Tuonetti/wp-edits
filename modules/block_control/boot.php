<?php
/**
 * Block control: only the hooks for the settings that change something.
 *
 * @package WP_Edits_By_Tuonetti
 */

use Tuonetti\WPEdits\Modules\BlockControl\Blocks;

return static function ( array $settings ): void {
	$hidden = array_values( array_filter( (array) ( $settings['hidden_blocks'] ?? array() ), 'is_string' ) );
	if ( array() !== $hidden ) {
		add_filter(
			'allowed_block_types_all',
			static function ( $allowed ) use ( $hidden ) {
				return Blocks::allowed( $allowed, $hidden );
			},
			20
		);
		add_action(
			'enqueue_block_editor_assets',
			static function () use ( $hidden ) {
				Blocks::assets( $hidden );
			}
		);
	}
	$classic = array_values( array_filter( (array) ( $settings['classic_editor'] ?? array() ), 'is_string' ) );
	if ( array() !== $classic ) {
		add_filter(
			'use_block_editor_for_post_type',
			static function ( $block_editor, $post_type ) use ( $classic ) {
				return in_array( $post_type, $classic, true ) ? false : $block_editor;
			},
			20,
			2
		);
	}
	if ( ! empty( $settings['classic_widgets'] ) ) {
		add_filter( 'use_widgets_block_editor', '__return_false', 20 );
	}
};
