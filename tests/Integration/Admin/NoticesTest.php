<?php
declare(strict_types=1);

namespace Tuonetti\WPEdits\Tests\Admin;

use Tuonetti\WPEdits\Admin\Notices;
use Tuonetti\WPEdits\Tests\TestCase;

final class NoticesTest extends TestCase {

	private function shown(): string {
		ob_start();
		Notices::render();
		return (string) ob_get_clean();
	}

	public function test_notice_shows_to_users_with_the_capability_until_dismissed(): void {
		Notices::add( 'rest_new', 'A new REST namespace <b>appeared</b>.', 'warning' );
		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertSame( '', $this->shown() );
		wp_set_current_user( $admin );
		$html = $this->shown();
		$this->assertStringContainsString( 'notice-warning', $html );
		$this->assertStringContainsString( 'A new REST namespace &lt;b&gt;appeared&lt;/b&gt;.', $html );
		Notices::dismiss( 'rest_new', $admin );
		$this->assertSame( '', $this->shown() );
	}

	public function test_remove_and_bad_input(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		Notices::add( 'one', 'One', 'info' );
		Notices::add( 'two', 'Two', 'nonsense' );
		$this->assertStringContainsString( 'notice-info', $this->shown() );
		Notices::remove( 'one' );
		$this->assertStringNotContainsString( '>One<', $this->shown() );
		$this->assertFalse( get_option( 'wpe_tuo_notices' )['two']['type'] === 'nonsense' );
	}

	public function test_store_is_not_autoloaded(): void {
		Notices::add( 'one', 'One', 'info' );
		wp_cache_delete( 'alloptions', 'options' );
		$this->assertArrayNotHasKey( 'wpe_tuo_notices', wp_load_alloptions() );
	}
}
