<?php
declare(strict_types=1);

namespace Tuonetti\WPEdits\Tests\Modules;

use Tuonetti\WPEdits\Loader;
use Tuonetti\WPEdits\ModuleIndex;
use Tuonetti\WPEdits\Tests\TestCase;

final class SpeculativeLoadingTest extends TestCase {

	private const ID = 'speculative_loading';

	public function set_up(): void {
		parent::set_up();
		update_option( 'permalink_structure', '/%postname%/' );
	}

	/**
	 * @param array<string, mixed> $settings Settings.
	 */
	private function boot_with( array $settings ): void {
		$this->_restore_hooks();
		$this->_backup_hooks();
		$this->set_modules( array( self::ID ), array( self::ID => $settings ) );
		$this->boot( self::ID );
	}

	public function test_speculation_modes_and_excludes(): void {
		if ( version_compare( $GLOBALS['wp_version'], (string) ModuleIndex::get( self::ID )['min_wp'], '<' ) ) {
			$this->markTestSkipped( 'Speculative loading needs WordPress ' . ModuleIndex::get( self::ID )['min_wp'] . '.' );
		}
		$core = wp_get_speculation_rules_configuration();
		$this->assertIsArray( $core, 'Logged out with pretty permalinks: on' );

		$this->boot_with( array( 'mode' => 'default' ) );
		$this->assertSame( $core, wp_get_speculation_rules_configuration() );

		$this->boot_with( array( 'mode' => 'off' ) );
		$this->assertNull( wp_get_speculation_rules_configuration() );

		$this->boot_with(
			array(
				'mode'    => 'prerender_moderate',
				'exclude' => array( '/shop/*', '/cart/' ),
			)
		);
		$this->assertSame(
			array(
				'mode'      => 'prerender',
				'eagerness' => 'moderate',
			),
			wp_get_speculation_rules_configuration()
		);
		$this->assertSame( array( '/x/*', '/shop/*', '/cart/' ), apply_filters( 'wp_speculation_rules_href_exclude_paths', array( '/x/*' ), 'prerender' ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertNull( wp_get_speculation_rules_configuration(), 'Never for logged-in users' );
	}

	public function test_module_unavailable_below_6_8(): void {
		$this->assertSame( '6.8', ModuleIndex::get( self::ID )['min_wp'] );
		$options = array(
			'modules'  => array( self::ID => true ),
			'settings' => array(),
		);
		$this->assertSame( array(), ( new Loader( $options, '6.7.2', ModuleIndex::all() ) )->load() );
	}
}
