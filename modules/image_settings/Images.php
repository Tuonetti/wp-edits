<?php
/**
 * Image settings: what each filter returns, and the checks behind the card.
 *
 * @package WP_Edits_By_Tuonetti
 */

declare(strict_types=1);

namespace Tuonetti\WPEdits\Modules\ImageSettings;

use Tuonetti\WPEdits\Options;

/**
 * Pure helpers for boot.php's filters.
 */
final class Images {

	/** Formats WordPress may write instead of JPEG and PNG. */
	private const OUTPUTS = array(
		'webp' => 'image/webp',
		'avif' => 'image/avif',
	);

	/** Uploaded formats converted when an output format is chosen. GIF may be animated, so it is not. */
	private const CONVERTED = array( 'image/jpeg', 'image/png' );

	/**
	 * The big-image limit, false for never, or null to leave WordPress alone.
	 *
	 * @param array<string, mixed> $s Settings.
	 */
	public static function threshold( array $s ): int|false|null {
		switch ( $s['big_image'] ?? 'default' ) {
			case 'off':
				return false;
			case '1920':
				return 1920;
			case '2560':
				return 2560;
			case 'custom':
				return max( 800, min( 10000, (int) ( $s['big_image_px'] ?? 2560 ) ) );
			default:
				return null;
		}
	}

	/**
	 * Quality for one format; 0 in the settings keeps what WordPress chose.
	 *
	 * @param mixed                $quality   Quality so far.
	 * @param string               $mime_type Format being saved.
	 * @param array<string, mixed> $s         Settings.
	 * @return mixed
	 */
	public static function quality( $quality, string $mime_type, array $s ) {
		$key = array(
			'image/jpeg' => 'jpeg_quality',
			'image/webp' => 'webp_quality',
		)[ $mime_type ] ?? null;
		if ( null === $key ) {
			return $quality;
		}
		$chosen = (int) ( $s[ $key ] ?? 0 );
		return $chosen >= 1 && $chosen <= 100 ? $chosen : $quality;
	}

	/**
	 * Map JPEG and PNG to the chosen format, when this server can write it.
	 *
	 * @param mixed  $formats Uploaded format => output format.
	 * @param string $output  webp or avif.
	 * @return mixed
	 */
	public static function output( $formats, string $output ) {
		if ( ! is_array( $formats ) || ! isset( self::OUTPUTS[ $output ] ) || ! self::supports( $output ) ) {
			return $formats;
		}
		foreach ( self::CONVERTED as $mime_type ) {
			$formats[ $mime_type ] = self::OUTPUTS[ $output ];
		}
		return $formats;
	}

	/**
	 * Drop the unticked sizes from the ones WordPress is about to make.
	 *
	 * @param mixed        $sizes    Size name => size data.
	 * @param array<mixed> $disabled Size names not to make.
	 * @return mixed
	 */
	public static function sizes( $sizes, array $disabled ) {
		if ( ! is_array( $sizes ) ) {
			return $sizes;
		}
		foreach ( $disabled as $name ) {
			if ( is_string( $name ) ) {
				unset( $sizes[ $name ] );
			}
		}
		return $sizes;
	}

	/**
	 * Whether the server's image library can write a format.
	 *
	 * @param string $output webp or avif.
	 */
	public static function supports( string $output ): bool {
		return isset( self::OUTPUTS[ $output ] ) && wp_image_editor_supports( array( 'mime_type' => self::OUTPUTS[ $output ] ) );
	}

	/**
	 * Refuse an output format the server cannot write.
	 *
	 * @param array<string, mixed> $settings Settings about to be stored.
	 * @param int                  $actor    Who saves.
	 * @param bool                 $on       Whether the module is on.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function normalize( array $settings, int $actor = 0, bool $on = true ): array|\WP_Error {
		unset( $actor );
		$output = is_string( $settings['output'] ?? null ) ? $settings['output'] : 'none';
		if ( $on && isset( self::OUTPUTS[ $output ] ) && ! self::supports( $output ) ) {
			return new \WP_Error(
				'wpe_tuo_image_output',
				/* translators: %s: image format, WebP or AVIF. */
				sprintf( __( 'This server\'s image library cannot write %s. Keep the uploaded format, or ask the host to add support.', 'wpe-tuo' ), 'avif' === $output ? 'AVIF' : 'WebP' )
			);
		}
		return $settings;
	}

	/**
	 * Lines for the module card: what the server can write, and the image sizes on this site.
	 *
	 * @return list<string>
	 */
	public static function info(): array {
		$settings = Options::settings( 'image_settings' );
		$disabled = array_filter( (array) ( $settings['disabled_sizes'] ?? array() ), 'is_string' );
		$lines    = array(
			self::supports( 'webp' ) ? __( 'This server can save WebP images.', 'wpe-tuo' ) : __( 'This server cannot save WebP images.', 'wpe-tuo' ),
			self::supports( 'avif' ) ? __( 'This server can save AVIF images.', 'wpe-tuo' ) : __( 'This server cannot save AVIF images.', 'wpe-tuo' ),
		);
		$sizes    = array();
		foreach ( wp_get_registered_image_subsizes() as $name => $size ) {
			$text = sprintf( '%1$s (%2$d × %3$d)', $name, $size['width'], $size['height'] );
			/* translators: %s: image size name and dimensions. */
			$sizes[] = in_array( $name, $disabled, true ) ? sprintf( __( '%s, not made', 'wpe-tuo' ), $text ) : $text;
		}
		if ( array() !== $sizes ) {
			/* translators: %s: list of image sizes. */
			$lines[] = sprintf( __( 'Image sizes on this site: %s.', 'wpe-tuo' ), implode( ', ', $sizes ) );
		}
		$unknown = array_diff( $disabled, array_keys( wp_get_registered_image_subsizes() ) );
		if ( array() !== $unknown ) {
			/* translators: %s: list of image size names. */
			$lines[] = sprintf( __( 'Not registered on this site now, so nothing to skip: %s.', 'wpe-tuo' ), implode( ', ', $unknown ) );
		}
		return $lines;
	}
}
