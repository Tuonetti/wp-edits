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
			$this->assertSame( $this->view_box( (string) file_get_contents( WPE_TUO_DIR . "dev/brand-src/{$name}.svg" ) ), $this->view_box( $svg ), $name );
			$this->assertSame( $svg, Brand::svg( $name ) );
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

	public function test_inline_logo_passes_kses_unchanged(): void {
		// kses lower-cases attribute names (viewBox → viewbox); HTML parsers restore the case inside <svg>.
		foreach ( Brand::LOGOS as $name ) {
			$svg = Brand::svg( $name );
			$this->assertSame( strtolower( $svg ), strtolower( wp_kses( $svg, Brand::svg_kses() ) ), $name );
		}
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
