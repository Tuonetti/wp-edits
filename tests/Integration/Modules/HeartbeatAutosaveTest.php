<?php
declare(strict_types=1);

namespace Tuonetti\WPEdits\Tests\Modules;

use Tuonetti\WPEdits\Modules\HeartbeatAutosave\Heartbeat;
use Tuonetti\WPEdits\Settings;
use Tuonetti\WPEdits\Tests\TestCase;

final class HeartbeatAutosaveTest extends TestCase {

	private const ID = 'heartbeat_autosave';

	private string $pagenow = '';

	public function set_up(): void {
		parent::set_up();
		$this->pagenow = (string) ( $GLOBALS['pagenow'] ?? '' );
	}

	public function tear_down(): void {
		$GLOBALS['pagenow']    = $this->pagenow;
		$GLOBALS['wp_scripts'] = null;
		set_current_screen( 'front' );
		parent::tear_down();
	}

	/**
	 * @param array<string, mixed> $settings Settings.
	 */
	private function boot_at( string $place, array $settings ): void {
		if ( 'front' === $place ) {
			set_current_screen( 'front' );
			$GLOBALS['pagenow'] = 'index.php';
		} else {
			set_current_screen( 'editor' === $place ? 'post' : 'dashboard' );
			$GLOBALS['pagenow'] = 'editor' === $place ? 'post.php' : 'index.php';
		}
		$this->set_modules( array( self::ID ), array( self::ID => $settings ) );
		$this->boot( self::ID );
	}

	public function test_place_detection(): void {
		$this->assertSame( 'front', Heartbeat::place( false, 'index.php' ) );
		$this->assertSame( 'editor', Heartbeat::place( true, 'post.php' ) );
		$this->assertSame( 'editor', Heartbeat::place( true, 'post-new.php' ) );
		$this->assertSame( 'editor', Heartbeat::place( true, 'site-editor.php' ) );
		$this->assertSame( 'dashboard', Heartbeat::place( true, 'index.php' ) );
		$this->assertSame( 'dashboard', Heartbeat::place( true, 'edit.php' ) );
	}

	public function test_off_deregisters_heartbeat_only_in_that_place(): void {
		$settings = array(
			'heartbeat_dashboard' => 'off',
			'heartbeat_editor'    => 'normal',
			'heartbeat_front'     => 'normal',
		);
		foreach ( array( 'dashboard' => false, 'editor' => true, 'front' => true ) as $place => $kept ) {
			$this->_restore_hooks();
			$this->_backup_hooks();
			$GLOBALS['wp_scripts'] = null;
			$this->boot_at( $place, $settings );
			$hooked = has_action( 'init', array( Heartbeat::class, 'deregister' ) );
			$this->assertSame( ! $kept, false !== $hooked, $place );
			if ( false !== $hooked ) {
				Heartbeat::deregister();
			}
			$this->assertSame( $kept, wp_script_is( 'heartbeat', 'registered' ), $place );
		}
	}

	public function test_custom_interval_applied_and_normal_untouched(): void {
		$this->boot_at(
			'dashboard',
			array(
				'heartbeat_dashboard' => 'custom',
				'interval'            => 120,
			)
		);
		$this->assertSame( 120, apply_filters( 'heartbeat_settings', array() )['interval'] );

		$this->_restore_hooks();
		$this->_backup_hooks();
		$this->boot_at(
			'front',
			array(
				'heartbeat_dashboard' => 'custom',
				'heartbeat_front'     => 'normal',
				'interval'            => 120,
			)
		);
		$this->assertFalse( has_filter( 'heartbeat_settings', array( Heartbeat::class, 'interval' ) ) );
		$this->assertArrayNotHasKey( 'interval', apply_filters( 'heartbeat_settings', array() ) );
	}

	public function test_editor_off_is_risky(): void {
		$catalog = Settings::catalogue( self::ID );
		$this->assertStringContainsString( 'post locking', (string) $catalog['risk'] );
		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin );
		$result = Settings::save_module( self::ID, true, array( 'heartbeat_editor' => 'off' ), $admin );
		$this->assertWPError( $result );
		$this->assertSame( 'wpe_tuo_needs_confirmation', $result->get_error_code() );
		$this->assertFalse( get_option( 'wpe_tuo_options' ) && isset( get_option( 'wpe_tuo_options' )['modules'][ self::ID ] ) );
	}

	public function test_autosave_interval_and_revisions(): void {
		$this->boot_at(
			'dashboard',
			array(
				'autosave'          => 120,
				'revisions'         => 3,
				'revisions_by_type' => array( 'page' => 10 ),
			)
		);
		$this->assertSame( 120, apply_filters( 'block_editor_settings_all', array( 'autosaveInterval' => 60, 'styles' => array() ), null )['autosaveInterval'] );
		$post = self::factory()->post->create_and_get();
		$page = self::factory()->post->create_and_get( array( 'post_type' => 'page' ) );
		$this->assertSame( 3, wp_revisions_to_keep( $post ) );
		$this->assertSame( 10, wp_revisions_to_keep( $page ) );
	}

	public function test_defaults_leave_wordpress_alone(): void {
		$this->boot_at( 'dashboard', array() );
		$post = self::factory()->post->create_and_get();
		$this->assertSame( -1, wp_revisions_to_keep( $post ), 'Unlimited, as WordPress' );
		$this->assertSame( 60, apply_filters( 'block_editor_settings_all', array( 'autosaveInterval' => 60, 'styles' => array() ), null )['autosaveInterval'] );
		$this->assertFalse( has_action( 'init', array( Heartbeat::class, 'deregister' ) ) );
		$this->assertFalse( has_filter( 'heartbeat_settings', array( Heartbeat::class, 'interval' ) ) );
	}

	public function test_type_without_override_uses_the_general_limit(): void {
		$this->boot_at(
			'dashboard',
			array(
				'revisions_by_type' => array( 'page' => 0 ),
			)
		);
		$this->assertSame( 0, wp_revisions_to_keep( self::factory()->post->create_and_get( array( 'post_type' => 'page' ) ) ) );
		$this->assertSame( -1, wp_revisions_to_keep( self::factory()->post->create_and_get() ) );
	}
}
