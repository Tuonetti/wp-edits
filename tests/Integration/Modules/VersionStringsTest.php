<?php
declare(strict_types=1);

namespace Tuonetti\WPEdits\Tests\Modules;

use Tuonetti\WPEdits\Tests\TestCase;

final class VersionStringsTest extends TestCase {

	private function src( string $url, string $filter = 'style_loader_src' ): string {
		return (string) apply_filters( $filter, $url, 'handle' );
	}

	public function test_version_hash_changes_with_version_and_hides_it(): void {
		$this->set_modules( array( 'version_strings' ) );
		$this->boot( 'version_strings' );
		$base = home_url( '/wp-includes/css/dashicons.min.css' );
		$one  = $this->src( $base . '?ver=6.9.1' );
		$two  = $this->src( $base . '?ver=6.9.2' );
		$this->assertStringNotContainsString( '6.9.1', $one );
		$this->assertMatchesRegularExpression( '/[?&]ver=[0-9a-f]{10}$/', $one );
		$this->assertNotSame( $one, $two, 'A new version busts the cache' );
		$this->assertSame( $one, $this->src( $base . '?ver=6.9.1' ), 'The same version keeps its URL' );
		$this->assertNotSame( $one, $this->src( home_url( '/wp-content/plugins/x/a.css' ) . '?ver=6.9.1' ), 'Same version, other file: other hash' );

		$script = $this->src( home_url( '/wp-content/plugins/x/a.js' ) . '?ver=3.2.1&b=1', 'script_loader_src' );
		$this->assertStringNotContainsString( '3.2.1', $script );
		$this->assertStringContainsString( 'b=1', $script );

		$cdn = 'https://cdn.example.net/lib.js?ver=6.9.1';
		$this->assertSame( $cdn, $this->src( $cdn, 'script_loader_src' ), 'Other hosts untouched' );
		$plain = home_url( '/wp-includes/js/x.js' );
		$this->assertSame( $plain, $this->src( $plain, 'script_loader_src' ), 'No version, nothing to do' );
	}

	public function test_off_leaves_versions(): void {
		$url = home_url( '/wp-includes/css/dashicons.min.css?ver=6.9.1' );
		$this->assertSame( $url, $this->src( $url ) );
	}
}
