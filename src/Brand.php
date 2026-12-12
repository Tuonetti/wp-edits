<?php
/**
 * Tuonetti's brand values and logos, defined once.
 *
 * @package WP_Edits_By_Tuonetti
 */

declare(strict_types=1);

namespace Tuonetti\WPEdits;

/**
 * Contact details, colours and the cleaned logos in assets/brand/.
 */
final class Brand {

	public const SUPPORT_EMAIL = 'asiakaspalvelu@tuonetti.fi';
	public const PORTAL_URL    = 'https://oma.tuonetti.fi';
	public const SITE_URL      = 'https://tuonetti.fi';
	public const BLUE          = '#365CF6';
	public const INK           = '#181818';

	/** Logo file names in assets/brand/, without .svg. */
	public const LOGOS = array( 'horizontal', 'horizontal-white', 'horizontal-black', 'horizontal-inverted', 'mark', 'mark-white', 'mark-black' );

	/** @var array<string, string> */
	private static array $cache = array();

	/**
	 * A logo's SVG markup, safe to print inline (through svg_kses()). Unknown names give ''.
	 *
	 * @param string $name One of LOGOS.
	 */
	public static function svg( string $name ): string {
		if ( ! in_array( $name, self::LOGOS, true ) ) {
			return '';
		}
		if ( ! isset( self::$cache[ $name ] ) ) {
			$svg                  = file_get_contents( WPE_TUO_DIR . "assets/brand/{$name}.svg" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local plugin file.
			self::$cache[ $name ] = false === $svg ? '' : $svg;
		}
		return self::$cache[ $name ];
	}

	/**
	 * The white mark as a data URI for the admin menu, which WordPress recolours.
	 */
	public static function menu_icon(): string {
		return 'data:image/svg+xml;base64,' . base64_encode( self::svg( 'mark-white' ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- data URI for the menu icon.
	}

	/**
	 * Tags and attributes the logos use, for wp_kses().
	 *
	 * @return array<string, array<string, bool>>
	 */
	public static function svg_kses(): array {
		$shape = array(
			'fill'      => true,
			'd'         => true,
			'points'    => true,
			'transform' => true,
			'x'         => true,
			'y'         => true,
			'width'     => true,
			'height'    => true,
			'cx'        => true,
			'cy'        => true,
			'r'         => true,
			'rx'        => true,
			'ry'        => true,
		);
		return array(
			'svg'      => array(
				'xmlns'       => true,
				'viewbox'     => true,
				'width'       => true,
				'height'      => true,
				'class'       => true,
				'role'        => true,
				'aria-hidden' => true,
				'focusable'   => true,
			),
			'g'        => $shape,
			'path'     => $shape,
			'polygon'  => $shape,
			'polyline' => $shape,
			'rect'     => $shape,
			'circle'   => $shape,
			'ellipse'  => $shape,
			'line'     => $shape,
		);
	}
}
