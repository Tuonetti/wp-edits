<?php
/**
 * Image settings: only the filters for the settings that change something.
 *
 * @package WP_Edits_By_Tuonetti
 */

use Tuonetti\WPEdits\Modules\ImageSettings\Images;

return static function ( array $settings ): void {
	$threshold = Images::threshold( $settings );
	if ( null !== $threshold ) {
		add_filter(
			'big_image_size_threshold',
			static function () use ( $threshold ) {
				return $threshold;
			},
			20
		);
	}
	if ( (int) ( $settings['jpeg_quality'] ?? 0 ) > 0 || (int) ( $settings['webp_quality'] ?? 0 ) > 0 ) {
		add_filter(
			'wp_editor_set_quality',
			static function ( $quality, $mime_type ) use ( $settings ) {
				return Images::quality( $quality, is_string( $mime_type ) ? $mime_type : '', $settings );
			},
			20,
			2
		);
	}
	if ( in_array( $settings['output'] ?? 'none', array( 'webp', 'avif' ), true ) ) {
		add_filter(
			'image_editor_output_format',
			static function ( $formats ) use ( $settings ) {
				return Images::output( $formats, (string) $settings['output'] );
			},
			20
		);
	}
	if ( array() !== (array) ( $settings['disabled_sizes'] ?? array() ) ) {
		add_filter(
			'intermediate_image_sizes_advanced',
			static function ( $sizes ) use ( $settings ) {
				return Images::sizes( $sizes, (array) $settings['disabled_sizes'] );
			},
			20
		);
	}
};
