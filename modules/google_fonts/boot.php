<?php
/**
 * Google Fonts.
 *
 * @package WP_Edits_By_Tuonetti
 */

use Tuonetti\WPEdits\Modules\GoogleFonts\GoogleFonts;

return static function ( array $settings ): void {
	unset( $settings );
	add_action( 'wp_enqueue_scripts', array( GoogleFonts::class, 'dequeue' ), 9999 );
	// Styles enqueued later, while the page renders.
	add_action( 'wp_print_styles', array( GoogleFonts::class, 'dequeue' ), 0 );
	add_action( 'wp_print_footer_scripts', array( GoogleFonts::class, 'dequeue' ), 0 );
	add_filter( 'wp_resource_hints', array( GoogleFonts::class, 'hints' ), 99, 2 );
};
