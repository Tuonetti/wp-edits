<?php
/**
 * SVG uploads: who may upload, cleaning on the way in, and sizes in the media library.
 *
 * @package WP_Edits_By_Tuonetti
 */

declare(strict_types=1);

namespace Tuonetti\WPEdits\Modules\SvgUploads;

use Tuonetti\WPEdits\Lib\enshrined\svgSanitize\Sanitizer;

/**
 * Cleans every SVG before WordPress stores it, and gives SVGs a width and height.
 */
final class Svg {

	private const MIME = 'image/svg+xml';

	/** Largest real width or height taken from a file, in pixels. */
	private const MAX_SIDE = 100000;

	/** @var array<string, mixed> Module settings. */
	private static array $settings = array();

	/** @var list<string> Temporary files cleaned in this request; only these pass the content check as SVG. */
	private static array $cleaned = array();

	/**
	 * @param array<string, mixed> $settings Module settings.
	 */
	public static function setup( array $settings ): void {
		self::$settings = $settings;
		self::$cleaned  = array();
	}

	/**
	 * Whether a user (default: the current one) has a listed role and may upload files.
	 *
	 * @param \WP_User|int|null $user User.
	 */
	public static function allowed( $user = null ): bool {
		if ( null === $user || 0 === $user ) {
			$user = wp_get_current_user();
		} elseif ( is_int( $user ) ) {
			$user = get_userdata( $user );
		}
		if ( ! $user instanceof \WP_User || ! $user->exists() || ! user_can( $user, 'upload_files' ) ) {
			return false;
		}
		$roles = array_map( 'strval', (array) ( self::$settings['roles'] ?? array() ) );
		if ( is_multisite() && is_super_admin( $user->ID ) && in_array( 'administrator', $roles, true ) ) {
			return true;
		}
		return array() !== array_intersect( $roles, (array) $user->roles );
	}

	/**
	 * upload_mimes: SVG for allowed users; compressed SVG for nobody.
	 *
	 * @param mixed $mimes Extension pattern => MIME type.
	 * @param mixed $user  User the list is for, or null for the current one.
	 * @return mixed
	 */
	public static function mimes( $mimes, $user = null ) {
		if ( ! is_array( $mimes ) ) {
			return $mimes;
		}
		foreach ( $mimes as $ext => $type ) {
			if ( 'image/svg+xml-compressed' === $type || str_contains( (string) $ext, 'svgz' ) ) {
				unset( $mimes[ $ext ] );
			}
		}
		if ( self::allowed( $user instanceof \WP_User || is_int( $user ) ? $user : null ) ) {
			$mimes['svg'] = self::MIME;
		}
		return $mimes;
	}

	/**
	 * wp_handle_upload_prefilter and wp_handle_sideload_prefilter: clean an SVG in place, or refuse it.
	 *
	 * @param mixed $file Upload: name, type, tmp_name, error, size.
	 * @return mixed
	 */
	public static function prefilter( $file ) {
		if ( ! is_array( $file ) ) {
			return $file;
		}
		$name = (string) ( $file['name'] ?? '' );
		$type = strtolower( (string) ( $file['type'] ?? '' ) );
		$ext  = strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );
		if ( 'svgz' === $ext || 'image/svg+xml-compressed' === $type ) {
			return self::refuse( $file, __( 'Compressed SVG (.svgz) files are not accepted. Upload a plain .svg file.', 'wpe-tuo' ) );
		}
		if ( 'svg' !== $ext && self::MIME !== $type ) {
			return $file;
		}
		if ( ! empty( $file['error'] ) ) {
			return $file;
		}
		if ( ! self::allowed() ) {
			return self::refuse( $file, __( 'You are not allowed to upload SVG files.', 'wpe-tuo' ) );
		}
		$tmp = (string) ( $file['tmp_name'] ?? '' );
		if ( '' === $tmp || ! is_file( $tmp ) || ! is_readable( $tmp ) ) {
			return self::refuse( $file, __( 'This SVG file could not be read, so it was not uploaded.', 'wpe-tuo' ) );
		}
		$dirty = (string) file_get_contents( $tmp ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- the local upload.
		if ( str_starts_with( $dirty, "\x1f\x8b" ) ) {
			return self::refuse( $file, __( 'Compressed SVG (.svgz) files are not accepted. Upload a plain .svg file.', 'wpe-tuo' ) );
		}
		$clean = self::clean( $dirty );
		if ( null === $clean ) {
			return self::refuse( $file, __( 'This SVG file could not be cleaned safely, so it was not uploaded.', 'wpe-tuo' ) );
		}
		if ( false === file_put_contents( $tmp, $clean ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- the local upload.
			return self::refuse( $file, __( 'This SVG file could not be saved.', 'wpe-tuo' ) );
		}
		$file['size']    = strlen( $clean );
		self::$cleaned[] = $tmp;
		return $file;
	}

	/**
	 * add_attachment: clean an SVG that reached the media library without the upload
	 * handlers, such as through XML-RPC (wp_upload_bits) or an importer. Judged by the
	 * file name too, because those callers take the type from the client. A file that
	 * cannot be cleaned is emptied, so nothing in it can run.
	 *
	 * @param mixed $attachment_id Attachment ID.
	 */
	public static function attached( $attachment_id ): void {
		$id   = (int) $attachment_id;
		$path = get_attached_file( $id );
		if ( ! is_string( $path ) || ! is_file( $path ) || ! is_readable( $path ) ) {
			return;
		}
		if ( self::MIME !== get_post_mime_type( $id ) && 1 !== preg_match( '/\.svgz?$/i', $path ) ) {
			return;
		}
		$dirty = (string) file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a local file.
		$clean = str_starts_with( $dirty, "\x1f\x8b" ) ? null : self::clean( $dirty );
		if ( $clean !== $dirty ) {
			file_put_contents( $path, $clean ?? '' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- a local file.
		}
	}

	/**
	 * wp_check_filetype_and_ext: a file this request cleaned is SVG, whatever the server's
	 * file-type library guesses for XML (text/xml, text/plain on older systems).
	 *
	 * @param mixed $data     ext, type, proper_filename.
	 * @param mixed $file     Full path to the file.
	 * @param mixed $filename File name.
	 * @return mixed
	 */
	public static function filetype( $data, $file, $filename ) {
		if ( is_array( $data ) && in_array( (string) $file, self::$cleaned, true ) && 'svg' === strtolower( pathinfo( (string) $filename, PATHINFO_EXTENSION ) ) && self::allowed() ) {
			$data['ext']  = 'svg';
			$data['type'] = self::MIME;
		}
		return $data;
	}

	/**
	 * wp_generate_attachment_metadata: width, height and file for an SVG.
	 *
	 * @param mixed $metadata      Metadata so far.
	 * @param mixed $attachment_id Attachment ID.
	 * @return mixed
	 */
	public static function metadata( $metadata, $attachment_id ) {
		$id = (int) $attachment_id;
		if ( self::MIME !== get_post_mime_type( $id ) ) {
			return $metadata;
		}
		$path = get_attached_file( $id );
		$size = is_string( $path ) ? self::dimensions( $path ) : null;
		if ( null === $size ) {
			return $metadata;
		}
		$metadata           = is_array( $metadata ) ? $metadata : array();
		$metadata['width']  = $size[0];
		$metadata['height'] = $size[1];
		$metadata['file']   = _wp_relative_upload_path( (string) $path );
		return $metadata;
	}

	/**
	 * image_downsize: the file's own URL and size, scaled to fit a named size but never up.
	 *
	 * @param mixed $downsize      Earlier result.
	 * @param mixed $attachment_id Attachment ID.
	 * @param mixed $size          Size name or [width, height].
	 * @return mixed
	 */
	public static function downsize( $downsize, $attachment_id, $size ) {
		$id = (int) $attachment_id;
		if ( false !== $downsize || self::MIME !== get_post_mime_type( $id ) ) {
			return $downsize;
		}
		$url = wp_get_attachment_url( $id );
		if ( ! is_string( $url ) ) {
			return $downsize;
		}
		[ $width, $height ] = self::size_of( $id );
		$box                = self::box( $size );
		if ( null !== $box && $width > 0 && $height > 0 ) {
			$scale = min( 1, $box[0] > 0 ? $box[0] / $width : 1, $box[1] > 0 ? $box[1] / $height : 1 );
			if ( $scale < 1 ) {
				$width  = max( 1, (int) round( $width * $scale ) );
				$height = max( 1, (int) round( $height * $scale ) );
			}
		}
		return array( $url, $width, $height, false );
	}

	/**
	 * wp_prepare_attachment_for_js: size data so the media library shows the SVG itself.
	 *
	 * @param mixed $response   Attachment data for the media library.
	 * @param mixed $attachment Attachment post.
	 * @return mixed
	 */
	public static function for_js( $response, $attachment ) {
		if ( ! is_array( $response ) || ! $attachment instanceof \WP_Post || self::MIME !== $attachment->post_mime_type ) {
			return $response;
		}
		[ $width, $height ] = self::size_of( $attachment->ID );
		$url                = (string) ( $response['url'] ?? wp_get_attachment_url( $attachment->ID ) );
		$full               = array(
			'url'         => $url,
			'width'       => $width,
			'height'      => $height,
			'orientation' => $height > $width ? 'portrait' : 'landscape',
		);
		$response['width']  = $width;
		$response['height'] = $height;
		$response['sizes']  = array(
			'full'      => $full,
			'medium'    => $full,
			'thumbnail' => $full,
		);
		return $response;
	}

	/**
	 * Width and height from the root element's width and height (plain numbers or px), else its viewBox.
	 *
	 * @param string $path File.
	 * @return array{int, int}|null
	 */
	public static function dimensions( string $path ): ?array {
		if ( ! is_file( $path ) || ! is_readable( $path ) ) {
			return null;
		}
		$head = (string) file_get_contents( $path, false, null, 0, 8192 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a local file.
		if ( 1 !== preg_match( '/<svg\b[^>]*>/i', $head, $tag ) ) {
			return null;
		}
		$attr   = static function ( string $name ) use ( $tag ): ?float {
			if ( 1 !== preg_match( '/\s' . $name . '\s*=\s*["\']\s*([0-9]*\.?[0-9]+)\s*(px)?\s*["\']/i', $tag[0], $m ) ) {
				return null;
			}
			return (float) $m[1];
		};
		$width  = $attr( 'width' );
		$height = $attr( 'height' );
		if ( null === $width || null === $height ) {
			if ( 1 !== preg_match( '/\sviewBox\s*=\s*["\']\s*-?[0-9.]+[\s,]+-?[0-9.]+[\s,]+([0-9]*\.?[0-9]+)[\s,]+([0-9]*\.?[0-9]+)\s*["\']/i', $tag[0], $m ) ) {
				return null;
			}
			$width  = (float) $m[1];
			$height = (float) $m[2];
		}
		$width  = (int) round( $width );
		$height = (int) round( $height );
		if ( $width < 1 || $height < 1 || $width > self::MAX_SIDE || $height > self::MAX_SIDE ) {
			return null;
		}
		return array( $width, $height );
	}

	/**
	 * Clean SVG markup, or null when it can't be read as SVG.
	 *
	 * @param string $dirty Uploaded markup.
	 */
	private static function clean( string $dirty ): ?string {
		if ( '' === trim( $dirty ) || ! class_exists( Sanitizer::class ) ) {
			return null;
		}
		try {
			$sanitizer = new Sanitizer();
			$sanitizer->removeRemoteReferences( true );
			$clean = $sanitizer->sanitize( $dirty );
		} catch ( \Throwable $e ) {
			return null;
		}
		if ( ! is_string( $clean ) || 1 !== preg_match( '/<svg\b/i', $clean ) ) {
			return null;
		}
		return $clean;
	}

	/**
	 * Width and height from the metadata, or from the file when the metadata has none.
	 *
	 * @param int $id Attachment ID.
	 * @return array{int, int}
	 */
	private static function size_of( int $id ): array {
		$meta = wp_get_attachment_metadata( $id );
		if ( is_array( $meta ) && ! empty( $meta['width'] ) && ! empty( $meta['height'] ) ) {
			return array( (int) $meta['width'], (int) $meta['height'] );
		}
		$path = get_attached_file( $id );
		return ( is_string( $path ) ? self::dimensions( $path ) : null ) ?? array( 0, 0 );
	}

	/**
	 * The box a size asks for: [width, height], 0 meaning no limit; null for the full size.
	 *
	 * @param mixed $size Size name or [width, height].
	 * @return array{int, int}|null
	 */
	private static function box( $size ): ?array {
		if ( is_array( $size ) ) {
			return array( (int) ( $size[0] ?? 0 ), (int) ( $size[1] ?? 0 ) );
		}
		$sizes = wp_get_registered_image_subsizes();
		if ( ! is_string( $size ) || ! isset( $sizes[ $size ] ) ) {
			return null;
		}
		return array( (int) $sizes[ $size ]['width'], (int) $sizes[ $size ]['height'] );
	}

	/**
	 * Refuse an upload with a message.
	 *
	 * @param array<mixed> $file    Upload.
	 * @param string       $message Why.
	 * @return array<mixed>
	 */
	private static function refuse( array $file, string $message ): array {
		$file['error'] = $message;
		return $file;
	}
}
