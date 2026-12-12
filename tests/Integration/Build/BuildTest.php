<?php
declare(strict_types=1);

namespace Tuonetti\WPEdits\Tests\Build;

use Tuonetti\WPEdits\Tests\TestCase;

final class BuildTest extends TestCase {

	private static string $out = '';

	/** @var list<string> */
	private static array $entries = array();

	private static function run_php( string $script, string $args ): array {
		exec( 'cd ' . escapeshellarg( WPE_TUO_DIR ) . ' && ' . escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( $script ) . ' ' . $args . ' 2>&1', $lines, $code );
		return array( $code, implode( "\n", $lines ) );
	}

	public static function set_up_before_class(): void {
		parent::set_up_before_class();
		[ $code, $text ] = self::run_php( 'scripts/build-lib.php', '' );
		if ( 0 !== $code ) {
			throw new \RuntimeException( $text );
		}
		self::$out       = sys_get_temp_dir() . '/wpe-build-' . getmypid();
		[ $code, $text ] = self::run_php( 'scripts/build-release.php', escapeshellarg( 'v' . WPE_TUO_VERSION ) . ' --out=' . escapeshellarg( self::$out ) );
		if ( 0 !== $code ) {
			throw new \RuntimeException( $text );
		}
		$zip = new \ZipArchive();
		$zip->open( self::$out . '/wp-edits-by-tuonetti.zip' );
		for ( $i = 0; $i < $zip->numFiles; $i++ ) {
			self::$entries[] = (string) $zip->getNameIndex( $i );
		}
		$zip->close();
	}

	public static function tear_down_after_class(): void {
		foreach ( glob( self::$out . '/*' ) ? glob( self::$out . '/*' ) : array() as $file ) {
			unlink( $file );
		}
		@rmdir( self::$out );
		parent::tear_down_after_class();
	}

	public function test_zip_holds_only_shipped_paths(): void {
		foreach ( self::$entries as $entry ) {
			$this->assertStringStartsWith( 'wp-edits-by-tuonetti/', $entry );
			$this->assertDoesNotMatchRegularExpression( '#^wp-edits-by-tuonetti/(dev|tests|scripts|vendor|\.github|build)/#', $entry );
			$this->assertDoesNotMatchRegularExpression( '#^wp-edits-by-tuonetti/(composer\.|phpunit|phpcs|phpstan|\.git)#', $entry );
		}
		foreach ( array( 'wp-edits-by-tuonetti.php', 'uninstall.php', 'src/Plugin.php', 'src/ModuleIndex.php', 'src/data/cloudflare-ips.php', 'assets/brand/mark.svg', 'lib/plugin-update-checker/plugin-update-checker.php', 'lib/svg-sanitize/Sanitizer.php', 'LICENSE' ) as $needed ) {
			$this->assertContains( 'wp-edits-by-tuonetti/' . $needed, self::$entries );
		}
		foreach ( array( 'wp-edits-by-tuonetti.json', 'SHA256SUMS', 'release-notes.md' ) as $file ) {
			$this->assertFileExists( self::$out . '/' . $file );
		}
	}

	public function test_svg_sanitize_is_prefixed(): void {
		$zip = new \ZipArchive();
		$zip->open( self::$out . '/wp-edits-by-tuonetti.zip' );
		foreach ( self::$entries as $entry ) {
			if ( str_ends_with( $entry, '.php' ) ) {
				$this->assertDoesNotMatchRegularExpression( '/^\s*(namespace|use)\s+\\\\?enshrined\\\\/m', (string) $zip->getFromName( $entry ), $entry );
			}
		}
		$this->assertStringContainsString( 'namespace Tuonetti\WPEdits\Lib\enshrined\svgSanitize;', (string) $zip->getFromName( 'wp-edits-by-tuonetti/lib/svg-sanitize/Sanitizer.php' ) );
		$this->assertFalse( $zip->getFromName( 'wp-edits-by-tuonetti/lib/svg-sanitize/svg-scanner.php' ) );
		$zip->close();
	}

	public function test_prefixed_sanitizer_works(): void {
		$class     = 'Tuonetti\\WPEdits\\Lib\\enshrined\\svgSanitize\\Sanitizer';
		$sanitizer = new $class();
		$clean     = (string) $sanitizer->sanitize( '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script><path d="M0 0" onload="x()"/></svg>' );
		$this->assertStringNotContainsString( 'script', $clean );
		$this->assertStringNotContainsString( 'onload', $clean );
		$this->assertStringContainsString( '<path', $clean );
	}

	public function test_scan_fails_on_planted_string(): void {
		$dir = sys_get_temp_dir() . '/wpe-scan-' . getmypid();
		mkdir( $dir );
		foreach ( array( 'Co-' . 'Authored-By: someone', 'token gh' . 'p_' . str_repeat( 'a', 36 ), '-----BEGIN ' . 'RSA PRIVATE KEY-----' ) as $i => $planted ) {
			file_put_contents( "{$dir}/f.txt", "line one\n{$planted}\n" );
			[ $code, $text ] = self::run_php( 'scripts/scan-banned.php', escapeshellarg( $dir ) );
			$this->assertSame( 1, $code, "Missed planted string {$i}" );
			$this->assertStringContainsString( 'f.txt:2', $text );
			$this->assertStringNotContainsString( str_repeat( 'a', 36 ), $text, 'Never prints what it found' );
		}
		file_put_contents( "{$dir}/f.txt", "nothing to see\n" );
		$this->assertSame( 0, self::run_php( 'scripts/scan-banned.php', escapeshellarg( $dir ) )[0] );
		file_put_contents( "{$dir}/extra.txt", "# private names\nsecret-host\\.example\n" );
		file_put_contents( "{$dir}/f.txt", "see secret-host.example\n" );
		$this->assertSame( 1, self::run_php( 'scripts/scan-banned.php', escapeshellarg( $dir ) . ' --extra=' . escapeshellarg( "{$dir}/extra.txt" ) . ' --skip=extra.txt' )[0] );
		array_map( 'unlink', glob( "{$dir}/*" ) );
		rmdir( $dir );
	}

	public function test_published_tree_passes_scan(): void {
		[ $code, $text ] = self::run_php( 'scripts/scan-banned.php', '. --extra=dev/banned-extra.txt --skip=dev --skip=vendor --skip=lib --skip=build --skip=tests/tmp' );
		$this->assertSame( 0, $code, $text );
	}
}
