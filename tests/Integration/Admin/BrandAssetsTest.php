<?php
declare(strict_types=1);

namespace Tuonetti\WPEdits\Tests\Admin;

use Tuonetti\WPEdits\Brand;
use Tuonetti\WPEdits\Tests\TestCase;

final class BrandAssetsTest extends TestCase {

	private const NAMES = array( 'horizontal', 'horizontal-white', 'horizontal-black', 'horizontal-inverted', 'mark', 'mark-white', 'mark-black' );

	private function view_box( string $svg ): string {
		$this->assertSame( 1, preg_match( '/viewBox="([^"]+)"/', $svg, $m ) );
		return $m[1];
	}

	public function test_logos_are_inline_safe(): void {
		foreach ( self::NAMES as $name ) {
			$svg = (string) file_get_contents( WPE_TUO_DIR . "assets/brand/{$name}.svg" );
			$this->assertStringStartsWith( '<svg', $svg, $name );
			foreach ( array( '<style', '<script', 'href=', '<?xml', '<!--', 'class=', 'style=' ) as $bad ) {
				$this->assertStringNotContainsString( $bad, $svg, "{$name} contains {$bad}" );
			}
			$this->assertDoesNotMatchRegularExpression( '/\son[a-z]+\s*=/i', $svg, $name );
			$this->assertSame( $svg, Brand::svg( $name ) );
		}
	}

	public function test_logos_keep_the_source_view_box(): void {
		// The sources live in the private repository only; the published tree has no dev/ folder.
		if ( ! is_dir( WPE_TUO_DIR . 'dev/brand-src' ) ) {
			$this->markTestSkipped( 'No brand sources in this tree.' );
		}
		foreach ( self::NAMES as $name ) {
			$source = (string) file_get_contents( WPE_TUO_DIR . "dev/brand-src/{$name}.svg" );
			$this->assertSame( $this->view_box( $source ), $this->view_box( Brand::svg( $name ) ), $name );
		}
	}

	public function test_colours_survive_cleaning(): void {
		$this->assertStringContainsString( 'fill="#365CF6"', Brand::svg( 'mark' ) );
		$this->assertStringContainsString( 'fill="#181818"', Brand::svg( 'horizontal' ) );
		$this->assertStringNotContainsString( '#365CF6', Brand::svg( 'mark-white' ) );
	}

	public function test_menu_icon_is_data_uri(): void {
		$icon = Brand::menu_icon();
		$this->assertStringStartsWith( 'data:image/svg+xml;base64,', $icon );
		$this->assertSame( Brand::svg( 'mark-white' ), base64_decode( substr( $icon, 26 ), true ) );
	}

	public function test_unknown_logo_is_empty(): void {
		$this->assertSame( '', Brand::svg( '../wp-config' ) );
		$this->assertSame( '', Brand::svg( 'nope' ) );
	}

	public function test_brand_values(): void {
		$this->assertSame( 'asiakaspalvelu@tuonetti.fi', Brand::SUPPORT_EMAIL );
		$this->assertSame( 'https://oma.tuonetti.fi', Brand::PORTAL_URL );
		$this->assertSame( 'https://tuonetti.fi', Brand::SITE_URL );
		$this->assertSame( '#365CF6', Brand::BLUE );
		$this->assertSame( '#181818', Brand::INK );
	}

	/**
	 * The SVG as canonical XML: attribute names lower-cased and sorted, empty elements written out.
	 * kses may lower-case and reorder attributes and respace self-closing tags (WordPress 7.2 does);
	 * HTML parsers restore the case inside <svg>, so only a dropped element or attribute matters.
	 */
	private function canonical( string $svg ): string {
		$doc = new \DOMDocument();
		$this->assertTrue( $doc->loadXML( strtolower( $svg ) ), 'Parses as XML' );
		return (string) $doc->C14N();
	}

	public function test_inline_logo_passes_kses_unchanged(): void {
		foreach ( Brand::LOGOS as $name ) {
			$svg = Brand::svg( $name );
			$this->assertSame( $this->canonical( $svg ), $this->canonical( wp_kses( $svg, Brand::svg_kses() ) ), $name );
		}
	}

	public function test_kses_comparison_notices_a_dropped_attribute(): void {
		$rules = Brand::svg_kses();
		unset( $rules['path']['fill'] );
		$svg = Brand::svg( 'mark' );
		$this->assertNotSame( $this->canonical( $svg ), $this->canonical( wp_kses( $svg, $rules ) ) );
	}

	public function test_clean_svg_refuses_scripts(): void {
		$in  = (string) tempnam( sys_get_temp_dir(), 'wpe-svg' );
		$out = $in . '-out';
		file_put_contents( $in, '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1 1"><path onload="x()" d="M0 0"/></svg>' );
		exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( WPE_TUO_DIR . 'scripts/clean-svg.php' ) . ' ' . escapeshellarg( $in ) . ' ' . escapeshellarg( $out ) . ' 2>&1', $lines, $code );
		$this->assertSame( 1, $code );
		$this->assertFileDoesNotExist( $out );
		unlink( $in );
	}
}
