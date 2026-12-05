<?php
/**
 * SVG uploads, cleaned before they are saved.
 *
 * @package WP_Edits_By_Tuonetti
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use enshrined\svgSanitize\Sanitizer;

/**
 * Whether the current user may upload SVG files.
 *
 * Administrators who may also post unfiltered HTML: on a single site that
 * is every administrator; on a multisite network only super admins.
 *
 * @return bool
 */
function wpe_tuo_svg_user_allowed() {
	return current_user_can( 'manage_options' ) && current_user_can( 'unfiltered_html' );
}

/**
 * Clean an uploaded SVG in place, or refuse it.
 *
 * Scripts, event handlers, external references and anything else outside an
 * allow-list are removed. A file that cannot be read as SVG is refused.
 *
 * @param array $file Upload, as passed to the prefilter.
 * @return array
 */
function wpe_tuo_sanitize_svg_upload( $file ) {
	$name = isset( $file['name'] ) ? (string) $file['name'] : '';
	$type = isset( $file['type'] ) ? (string) $file['type'] : '';
	$ext  = strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );

	if ( 'svg' !== $ext && 'svgz' !== $ext && 'image/svg+xml' !== $type ) {
		return $file;
	}

	if ( 'svgz' === $ext ) {
		$file['error'] = __( 'Compressed SVG (.svgz) files are not accepted. Upload a plain .svg file.', 'wpe-tuo' );
		return $file;
	}

	if ( ! wpe_tuo_svg_user_allowed() ) {
		$file['error'] = __( 'You are not allowed to upload SVG files.', 'wpe-tuo' );
		return $file;
	}

	if ( ! class_exists( Sanitizer::class ) || empty( $file['tmp_name'] ) || ! is_readable( $file['tmp_name'] ) ) {
		$file['error'] = __( 'This SVG file could not be checked, so it was not uploaded.', 'wpe-tuo' );
		return $file;
	}

	$dirty = file_get_contents( $file['tmp_name'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- local upload.
	$clean = false;
	try {
		$sanitizer = new Sanitizer();
		$sanitizer->removeRemoteReferences( true );
		$clean = $sanitizer->sanitize( (string) $dirty );
	} catch ( \Throwable $e ) {
		$clean = false;
	}

	if ( ! is_string( $clean ) || '' === trim( $clean ) ) {
		$file['error'] = __( 'This SVG file could not be cleaned safely, so it was not uploaded.', 'wpe-tuo' );
		return $file;
	}

	if ( false === file_put_contents( $file['tmp_name'], $clean ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions -- local upload.
		$file['error'] = __( 'This SVG file could not be saved.', 'wpe-tuo' );
		return $file;
	}
	$file['size'] = strlen( $clean );

	return $file;
}

wpe_register_feature([
	'id'          => 'svg_support',
	'title'       => 'SVG Upload Support',
	'description' => 'Allows administrators to upload SVG files. Each file is cleaned of scripts and external references before it is saved; files that cannot be cleaned are refused.',
	'default'     => false,
	'callback'    => function( $settings ) {

		// Allow the SVG type only for allowed users, and only when the cleaner is present.
		add_filter( 'upload_mimes', function( $mimes ) {
			if ( wpe_tuo_svg_user_allowed() && class_exists( Sanitizer::class ) ) {
				$mimes['svg'] = 'image/svg+xml';
			}
			return $mimes;
		} );

		// Every way into the media library: uploads and sideloads (REST, media from URL).
		add_filter( 'wp_handle_upload_prefilter', 'wpe_tuo_sanitize_svg_upload' );
		add_filter( 'wp_handle_sideload_prefilter', 'wpe_tuo_sanitize_svg_upload' );

		// Fix admin thumbnail display for SVGs
		add_action( 'admin_enqueue_scripts', function() {
			wp_add_inline_style(
				'wpe-tuo-admin',
				'.attachment-266x266,.thumbnail img{width:100%!important;height:auto!important;}'
			);
		}, 20 );

	},
]);
