<?php
declare(strict_types=1);

namespace Tuonetti\WPEdits\Tests\Http;

/**
 * On a real site (no Composer autoloader) the bundled libraries come from lib/.
 */
final class LibrariesTest extends HttpTestCase {

	public function test_update_checker_loads_from_lib_under_wp_cli(): void {
		$file = $this->wp( 'eval', 'echo ( new ReflectionClass( "YahnisElsts\\\\PluginUpdateChecker\\\\v6\\\\PucFactory" ) )->getFileName();' );
		$this->assertStringEndsWith( '/lib/plugin-update-checker/Puc/v6/PucFactory.php', $file );
	}

	public function test_prefixed_sanitizer_loads_from_lib(): void {
		$file = $this->wp( 'eval', 'echo ( new ReflectionClass( "Tuonetti\\\\WPEdits\\\\Lib\\\\enshrined\\\\svgSanitize\\\\Sanitizer" ) )->getFileName();' );
		$this->assertStringEndsWith( '/lib/svg-sanitize/Sanitizer.php', $file );
		$this->assertSame( 'no', $this->wp( 'eval', 'echo class_exists( "enshrined\\\\svgSanitize\\\\Sanitizer" ) ? "yes" : "no";' ) );
	}
}
