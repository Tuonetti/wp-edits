<?php
/**
 * Version strings.
 *
 * @package WP_Edits_By_Tuonetti
 */

use Tuonetti\WPEdits\Modules\VersionStrings\Hasher;

return static function ( array $settings ): void {
	unset( $settings );
	add_filter( 'style_loader_src', array( Hasher::class, 'src' ), 20 );
	add_filter( 'script_loader_src', array( Hasher::class, 'src' ), 20 );
};
