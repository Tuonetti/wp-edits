<?php
/**
 * Force uploaded filenames to lowercase.
 *
 * @package WP_Edits_By_Tuonetti
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Lowercase a file name; works without the mbstring extension too.
 *
 * @param string $filename File name.
 * @return string
 */
function wpe_tuo_lowercase_filename( $filename ) {
	return function_exists( 'mb_strtolower' ) ? mb_strtolower( (string) $filename, 'UTF-8' ) : strtolower( (string) $filename );
}

wpe_register_feature([
	'id'          => 'force_lowercase_uploads',
	'title'       => 'Force Lowercase Upload Filenames',
	'description' => 'Converts uploaded filenames to lowercase. Prevents broken image URLs caused by case-sensitivity differences between local (macOS/Windows) and production (Linux) servers.',
	'default'     => false,
	'callback'    => function( $settings ) {
		add_filter( 'sanitize_file_name', 'wpe_tuo_lowercase_filename', 10 );
	},
]);
