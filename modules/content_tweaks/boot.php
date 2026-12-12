<?php
/**
 * Content tweaks: only the hooks for the settings that change something.
 *
 * @package WP_Edits_By_Tuonetti
 */

use Tuonetti\WPEdits\Modules\ContentTweaks\Tweaks;

return static function ( array $settings ): void {
	$length = (int) ( $settings['excerpt_length'] ?? 0 );
	if ( $length > 0 ) {
		add_filter(
			'excerpt_length',
			static function () use ( $length ) {
				return $length;
			},
			999
		);
	}
	$more = is_string( $settings['read_more'] ?? null ) ? trim( $settings['read_more'] ) : '';
	if ( '' !== $more ) {
		add_filter(
			'excerpt_more',
			static function () use ( $more ) {
				return Tweaks::more_link( $more );
			},
			999
		);
	}
	if ( ! empty( $settings['shortcodes'] ) ) {
		Tweaks::shortcodes( (int) ( $settings['copyright_from'] ?? 0 ) );
	}
	if ( ! empty( $settings['no_attachment_pages'] ) && ! Tweaks::seopress_redirects() ) {
		add_filter(
			'pre_option_wp_attachment_pages_enabled',
			static function () {
				return '0';
			}
		);
	}
	if ( ! empty( $settings['no_editor_extras'] ) ) {
		add_filter( 'block_editor_settings_all', array( Tweaks::class, 'no_openverse' ) );
		add_filter( 'should_load_remote_block_patterns', '__return_false' );
		remove_action( 'enqueue_block_editor_assets', 'wp_enqueue_editor_block_directory_assets' );
	}
};
