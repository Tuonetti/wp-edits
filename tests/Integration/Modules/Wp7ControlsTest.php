<?php
declare(strict_types=1);

namespace Tuonetti\WPEdits\Tests\Modules;

use Tuonetti\WPEdits\Modules\Wp7Controls\Controls;
use Tuonetti\WPEdits\Tests\TestCase;

final class Wp7ControlsTest extends TestCase {

	private const ID = 'wp7_controls';

	private int $listed;

	private int $other;

	public function set_up(): void {
		parent::set_up();
		if ( version_compare( $GLOBALS['wp_version'], '7.0', '<' ) ) {
			$this->markTestSkipped( 'WordPress 7.0 or newer only.' );
		}
		require_once ABSPATH . 'wp-admin/includes/admin.php';
		$this->listed = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$this->other  = self::factory()->user->create( array( 'role' => 'administrator' ) );
	}

	public function tear_down(): void {
		unset( $GLOBALS['submenu'] );
		parent::tear_down();
	}

	/**
	 * @param array<string, mixed> $settings Settings.
	 */
	private function on( array $settings = array() ): void {
		// A fresh boot in the same test replaces the last one, as a new request would.
		remove_all_filters( Controls::AI_FILTER );
		remove_all_actions( 'admin_menu' );
		remove_all_actions( Controls::CONNECTORS_HOOK );
		$this->set_modules(
			array( self::ID, 'client_mode' ),
			array(
				self::ID      => $settings,
				'client_mode' => array( 'users' => array( $this->listed ) ),
			)
		);
		set_current_screen( 'options-general' );
		$this->boot( self::ID );
	}

	/** Build the Settings submenu as core does, then let the module run. */
	private function menu(): array {
		$GLOBALS['submenu'] = array(
			'options-general.php' => array(
				10 => array( 'General', 'manage_options', 'options-general.php' ),
				12 => array( 'Connectors', 'manage_options', Controls::CONNECTORS_SLUG ),
			),
		);
		do_action( 'admin_menu', '' );
		return array_column( $GLOBALS['submenu']['options-general.php'], 2 );
	}

	public function test_ai_switch_off_unless_constant_defined(): void {
		$this->assertTrue( wp_supports_ai(), 'WordPress default' );
		$this->on( array( 'ai_off' => false ) );
		$this->assertTrue( wp_supports_ai() );
		$this->on( array( 'ai_off' => true ) );
		$this->assertFalse( wp_supports_ai() );
		$this->assertFalse( defined( 'WP_AI_SUPPORT' ), 'The constant case runs in the HTTP suite (Wp7ControlsHttpTest)' );
	}

	public function test_connectors_hidden_and_direct_load_refused_for_non_allowlisted(): void {
		wp_set_current_user( $this->other );
		$this->on( array( 'hide_connectors' => true ) );
		$this->assertSame( array( 'options-general.php' ), $this->menu() );
		try {
			do_action( Controls::CONNECTORS_HOOK );
			$this->fail( 'A direct load was not refused' );
		} catch ( \WPDieException $e ) {
			$this->assertSame( 403, $e->getCode() );
		}
	}

	public function test_allowlisted_admin_keeps_connectors(): void {
		wp_set_current_user( $this->listed );
		$this->on( array( 'hide_connectors' => true ) );
		$this->assertContains( Controls::CONNECTORS_SLUG, $this->menu() );
		do_action( Controls::CONNECTORS_HOOK );
		$this->assertTrue( true, 'No wp_die for the allow-list' );

		wp_set_current_user( $this->other );
		$this->on( array( 'hide_connectors' => false ) );
		$this->assertContains( Controls::CONNECTORS_SLUG, $this->menu(), 'Setting off: nothing hidden' );
	}
}
