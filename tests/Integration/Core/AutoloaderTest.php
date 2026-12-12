<?php
declare(strict_types=1);

namespace Tuonetti\WPEdits\Tests\Core;

use Tuonetti\WPEdits\Autoloader;
use Tuonetti\WPEdits\Tests\TestCase;

final class AutoloaderTest extends TestCase {

	/** @return list<string> Included files of the plugin's own code. */
	private static function plugin_files(): array {
		return array_values( array_filter( get_included_files(), static fn( $f ) => str_starts_with( $f, WPE_TUO_DIR . 'src/' ) || str_starts_with( $f, WPE_TUO_DIR . 'modules/' ) ) );
	}

	public function test_maps_core_and_module_classes(): void {
		$this->assertSame( WPE_TUO_DIR . 'src/Loader.php', Autoloader::path_for( 'Tuonetti\\WPEdits\\Loader', WPE_TUO_DIR ) );
		$this->assertSame( WPE_TUO_DIR . 'src/Admin/Page.php', Autoloader::path_for( 'Tuonetti\\WPEdits\\Admin\\Page', WPE_TUO_DIR ) );
		$this->assertSame( WPE_TUO_DIR . 'modules/login_protection/Store.php', Autoloader::path_for( 'Tuonetti\\WPEdits\\Modules\\LoginProtection\\Store', WPE_TUO_DIR ) );
		$this->assertSame( WPE_TUO_DIR . 'modules/wp7_controls/Module.php', Autoloader::path_for( 'Tuonetti\\WPEdits\\Modules\\Wp7Controls\\Module', WPE_TUO_DIR ) );
		$this->assertTrue( class_exists( 'Tuonetti\\WPEdits\\Loader' ) );
	}

	public function test_ignores_foreign_namespaces(): void {
		$before = self::plugin_files();
		$this->assertNull( Autoloader::path_for( 'Other\\Thing', WPE_TUO_DIR ) );
		$this->assertNull( Autoloader::path_for( 'Tuonetti\\WPEdits\\Modules\\OnlyModule', WPE_TUO_DIR ) );
		$this->assertFalse( class_exists( 'Other\\Thing' ) );
		$this->assertSame( $before, self::plugin_files() );
	}

	public function test_maps_prefixed_svg_sanitize_only(): void {
		$dir = '/x/';
		$this->assertSame( '/x/lib/svg-sanitize/Sanitizer.php', Autoloader::path_for( 'Tuonetti\\WPEdits\\Lib\\enshrined\\svgSanitize\\Sanitizer', $dir ) );
		$this->assertSame( '/x/lib/svg-sanitize/data/AllowedTags.php', Autoloader::path_for( 'Tuonetti\\WPEdits\\Lib\\enshrined\\svgSanitize\\data\\AllowedTags', $dir ) );
		$this->assertNull( Autoloader::path_for( 'Tuonetti\\WPEdits\\Lib\\Other\\Thing', $dir ) );
		$this->assertNull( Autoloader::path_for( 'Tuonetti\\WPEdits\\Lib\\enshrined\\svgSanitize', $dir ) );
	}
}
