<?php
declare(strict_types=1);

namespace Tuonetti\WPEdits\Tests;

/**
 * An image editor that claims to write JPEG, PNG, WebP and AVIF, for tests that need a server
 * with AVIF support. Load wp-includes/class-wp-image-editor.php before using it.
 */
final class FakeAvifEditor extends \WP_Image_Editor {

	/** @param array<string, mixed> $args Arguments. */
	public static function test( $args = array() ) {
		return true;
	}

	/** @param string $mime_type Mime type. */
	public static function supports_mime_type( $mime_type ) {
		return in_array( $mime_type, array( 'image/jpeg', 'image/png', 'image/webp', 'image/avif' ), true );
	}

	public function load() {
		return new \WP_Error( 'fake', 'Fake editor' );
	}

	public function save( $destfilename = null, $mime_type = null ) {
		return new \WP_Error( 'fake', 'Fake editor' );
	}

	public function resize( $max_w, $max_h, $crop = false ) {
		return new \WP_Error( 'fake', 'Fake editor' );
	}

	public function multi_resize( $sizes ) {
		return array();
	}

	public function crop( $src_x, $src_y, $src_w, $src_h, $dst_w = null, $dst_h = null, $src_abs = false ) {
		return new \WP_Error( 'fake', 'Fake editor' );
	}

	public function rotate( $angle ) {
		return new \WP_Error( 'fake', 'Fake editor' );
	}

	public function flip( $horz, $vert ) {
		return new \WP_Error( 'fake', 'Fake editor' );
	}

	public function stream( $mime_type = null ) {
		return new \WP_Error( 'fake', 'Fake editor' );
	}
}
