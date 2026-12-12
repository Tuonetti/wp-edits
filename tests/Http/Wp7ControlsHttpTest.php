<?php
declare(strict_types=1);

namespace Tuonetti\WPEdits\Tests\Http;

/**
 * WordPress 7 controls on a real site: the WP_AI_SUPPORT constant wins over the setting, and a
 * direct load of the Connectors screen is refused outside the allow-list.
 */
final class Wp7ControlsHttpTest extends HttpTestCase {

	protected function setUp(): void {
		parent::setUp();
		if ( version_compare( self::$env['version'], '7.0', '<' ) ) {
			$this->markTestSkipped( 'WordPress 7.0 or newer only.' );
		}
	}

	protected function tearDown(): void {
		$this->set_modules( array() );
		$this->wp_result( 'user', 'delete', 'wpe-other-admin', '--yes' );
		parent::tearDown();
	}

	public function test_constant_wins_over_the_setting(): void {
		$this->set_modules( array( 'wp7_controls' ), array( 'wp7_controls' => array( 'ai_off' => true ) ) );
		$this->assertSame( 'false', $this->wp( 'eval', 'var_export( wp_supports_ai() );' ) );
		$this->assertSame( 'true', $this->wp( '--exec=define( "WP_AI_SUPPORT", true );', 'eval', 'var_export( wp_supports_ai() );' ) );
	}

	public function test_connectors_refused_outside_the_allow_list(): void {
		$admin = (int) $this->wp( 'user', 'get', 'admin', '--field=ID' );
		$this->wp( 'user', 'create', 'wpe-other-admin', 'other-admin@example.com', '--role=administrator', '--porcelain' );
		$this->set_modules(
			array( 'wp7_controls', 'client_mode' ),
			array(
				'wp7_controls' => array( 'hide_connectors' => true ),
				'client_mode'  => array( 'users' => array( $admin ) ),
			)
		);
		$refused = $this->get( '/wp-admin/options-connectors.php', array(), $this->login_cookies( 'wpe-other-admin' ) );
		$this->assertSame( 403, $refused->status );
		$kept = $this->get( '/wp-admin/options-connectors.php', array(), $this->login_cookies( 'admin' ) );
		$this->assertNotSame( 403, $kept->status );
	}
}
