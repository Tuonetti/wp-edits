<?php
/**
 * SVG uploads.
 *
 * @package WP_Edits_By_Tuonetti
 */

use Tuonetti\WPEdits\Modules\SvgUploads\Svg;

return static function ( array $settings ): void {
	Svg::setup( $settings );
	add_filter( 'upload_mimes', array( Svg::class, 'mimes' ), 10, 2 );
	// Every way into the media library: uploads, and sideloads (REST, media from a URL).
	add_filter( 'wp_handle_upload_prefilter', array( Svg::class, 'prefilter' ) );
	add_filter( 'wp_handle_sideload_prefilter', array( Svg::class, 'prefilter' ) );
	// Files that skip those handlers (XML-RPC, importers, plugins copying files in) are cleaned when attached.
	add_action( 'add_attachment', array( Svg::class, 'attached' ) );
	add_filter( 'wp_check_filetype_and_ext', array( Svg::class, 'filetype' ), 10, 3 );
	add_filter( 'wp_generate_attachment_metadata', array( Svg::class, 'metadata' ), 10, 2 );
	add_filter( 'image_downsize', array( Svg::class, 'downsize' ), 10, 3 );
	add_filter( 'wp_prepare_attachment_for_js', array( Svg::class, 'for_js' ), 10, 2 );
};
