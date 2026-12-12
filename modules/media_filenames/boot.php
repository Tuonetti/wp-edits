<?php
/**
 * Media file names.
 *
 * @package WP_Edits_By_Tuonetti
 */

use Tuonetti\WPEdits\Modules\MediaFilenames\Name;

return static function ( array $settings ): void {
	add_filter(
		'sanitize_file_name',
		static function ( $name ) use ( $settings ) {
			return is_string( $name ) ? Name::clean( $name, $settings ) : $name;
		},
		20
	);
};
