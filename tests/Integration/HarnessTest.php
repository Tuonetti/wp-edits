<?php
declare(strict_types=1);

namespace Tuonetti\WPEdits\Tests;

final class HarnessTest extends TestCase {

	public function test_wordpress_loads_with_plugin_active(): void {
		$this->assertTrue( is_plugin_active( 'wp-edits-by-tuonetti/wp-edits-by-tuonetti.php' ) );
		$this->assertTrue( defined( 'WPE_TUO_VERSION' ), 'the plugin file was loaded by WordPress' );
		$this->assertTrue( version_compare( get_bloginfo( 'version' ), '6.6', '>=' ) );
	}
}
