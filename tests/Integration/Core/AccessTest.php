<?php
declare(strict_types=1);

namespace Tuonetti\WPEdits\Tests\Core;

use Tuonetti\WPEdits\Access;
use Tuonetti\WPEdits\Tests\TestCase;

final class AccessTest extends TestCase {

	public function test_client_mode_off_admins_can_manage(): void {
		$admin  = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$editor = self::factory()->user->create( array( 'role' => 'editor' ) );
		$this->assertFalse( Access::client_mode_on() );
		$this->assertTrue( Access::can_manage( $admin ) );
		$this->assertFalse( Access::can_manage( $editor ) );
	}

	public function test_logged_out_visitor_cannot_manage(): void {
		wp_set_current_user( 0 );
		$this->assertFalse( Access::can_manage() );
	}

	public function test_current_user_is_the_default(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertTrue( Access::can_manage() );
	}

	public function test_client_mode_on_only_allowlisted_admins(): void {
		$listed = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$other  = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$editor = self::factory()->user->create( array( 'role' => 'editor' ) );
		$this->set_modules( array( 'client_mode' ), array( 'client_mode' => array( 'users' => array( $listed, $editor ) ) ) );
		$this->assertTrue( Access::client_mode_on() );
		$this->assertSame( array( $listed, $editor ), Access::allowlist() );
		$this->assertTrue( Access::is_allowlisted( $listed ) );
		$this->assertTrue( Access::can_manage( $listed ) );
		$this->assertFalse( Access::can_manage( $other ) );
		$this->assertFalse( Access::can_manage( $editor ), 'The allow-list never adds rights a user lacks' );
	}

	public function test_odd_allowlist_values_are_ignored(): void {
		$listed = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$this->set_modules( array( 'client_mode' ), array( 'client_mode' => array( 'users' => array( 'x', -3, $listed, array() ) ) ) );
		$this->assertSame( array( $listed ), Access::allowlist() );
		$this->set_modules( array( 'client_mode' ), array( 'client_mode' => array( 'users' => 'everyone' ) ) );
		$this->assertSame( array(), Access::allowlist() );
	}
}
