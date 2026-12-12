<?php
declare(strict_types=1);

namespace Tuonetti\WPEdits\Tests\Modules;

use Tuonetti\WPEdits\Access;
use Tuonetti\WPEdits\Admin\Menu;
use Tuonetti\WPEdits\Modules\ClientMode\Allowlist;
use Tuonetti\WPEdits\Modules\ClientMode\Caps;
use Tuonetti\WPEdits\Modules\ClientMode\MainWp;
use Tuonetti\WPEdits\Options;
use Tuonetti\WPEdits\Settings;
use Tuonetti\WPEdits\Tests\TestCase;

final class ClientModeTest extends TestCase {

	private const ID = 'client_mode';

	/** Capabilities a client admin loses. */
	private const LOST = array( 'install_plugins', 'activate_plugins', 'update_plugins', 'delete_plugins', 'edit_plugins', 'install_themes', 'switch_themes', 'update_themes', 'delete_themes', 'edit_themes', 'update_core' );

	private int $tuonetti;

	private int $client;

	public function set_up(): void {
		parent::set_up();
		remove_all_filters( 'user_has_cap' );
		remove_all_filters( 'map_meta_cap' );
		$this->tuonetti = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$this->client   = self::factory()->user->create( array( 'role' => 'administrator' ) );
	}

	public function tear_down(): void {
		delete_option( 'mainwp_child_connected_admin' );
		delete_option( 'mainwp_child_pubkey' );
		delete_option( MainWp::STATE );
		parent::tear_down();
	}

	/**
	 * @param list<int>    $users      Allow-list.
	 * @param list<string> $hide_menus Menus to hide.
	 */
	private function on( array $users, array $hide_menus = array() ): void {
		$this->set_modules(
			array( self::ID ),
			array(
				self::ID => array(
					'users'      => $users,
					'hide_menus' => $hide_menus,
				),
			)
		);
		$this->boot( self::ID );
	}

	private function connect_mainwp( string $login, string $key ): void {
		update_option( 'mainwp_child_connected_admin', $login );
		update_option( 'mainwp_child_pubkey', base64_encode( $key ) );
	}

	public function test_client_mode_never_saved_with_empty_allowlist(): void {
		$empty = Allowlist::normalize(
			array(
				'users'      => array(),
				'hide_menus' => array(),
			),
			0,
			true
		);
		$this->assertWPError( $empty );
		$this->assertSame( 'wpe_tuo_empty_allowlist', $empty->get_error_code() );

		$this->assertTrue( Settings::save_module( self::ID, true, array(), $this->tuonetti ) );
		$this->assertSame( array( $this->tuonetti ), Access::allowlist() );
		$cleared = Settings::save_module( self::ID, true, array( 'users' => array() ), $this->tuonetti );
		$this->assertWPError( $cleared );
		$this->assertSame( 'wpe_tuo_empty_allowlist', $cleared->get_error_code() );
		$this->assertSame( array( $this->tuonetti ), Access::allowlist(), 'Nothing was saved' );
	}

	public function test_actor_and_mainwp_admin_added_on_turn_on(): void {
		$mainwp = self::factory()->user->create(
			array(
				'role'       => 'administrator',
				'user_login' => 'mainwp-connect',
			)
		);
		$this->connect_mainwp( 'mainwp-connect', 'key-one' );
		$this->assertSame( $mainwp, MainWp::connected_admin_id() );

		$this->assertTrue( Settings::save_module( self::ID, true, array(), $this->tuonetti ) );
		$list = Access::allowlist();
		sort( $list );
		$expected = array( $this->tuonetti, $mainwp );
		sort( $expected );
		$this->assertSame( $expected, $list );
		$this->assertFalse( Access::is_allowlisted( $this->client ) );
	}

	public function test_connected_admin_must_exist_and_be_an_administrator(): void {
		$this->assertNull( MainWp::connected_admin_id(), 'No MainWP connection' );
		update_option( 'mainwp_child_connected_admin', 'no-such-user' );
		$this->assertNull( MainWp::connected_admin_id() );
		self::factory()->user->create(
			array(
				'role'       => 'editor',
				'user_login' => 'mainwp-editor',
			)
		);
		update_option( 'mainwp_child_connected_admin', 'mainwp-editor' );
		$this->assertNull( MainWp::connected_admin_id() );
	}

	public function test_non_listed_admin_loses_plugin_theme_core_caps(): void {
		$this->on( array( $this->tuonetti ) );
		foreach ( self::LOST as $cap ) {
			$this->assertFalse( user_can( $this->client, $cap ), $cap );
		}
		$this->assertFalse( user_can( $this->client, 'deactivate_plugin', 'hello.php' ) );
		$this->assertTrue( user_can( $this->client, 'manage_options' ), 'Clients keep their own settings' );
		$this->assertTrue( user_can( $this->client, 'edit_others_posts' ) );
	}

	public function test_listed_admin_keeps_everything(): void {
		$this->on( array( $this->tuonetti ) );
		foreach ( self::LOST as $cap ) {
			$this->assertTrue( user_can( $this->tuonetti, $cap ), $cap );
		}
		$this->assertTrue( user_can( $this->tuonetti, 'edit_user', $this->client ) );
		$this->assertTrue( user_can( $this->tuonetti, 'delete_user', $this->client ) );
	}

	public function test_unfiltered_html_kept(): void {
		$this->on( array( $this->tuonetti ) );
		$this->assertSame( user_can( $this->tuonetti, 'unfiltered_html' ), user_can( $this->client, 'unfiltered_html' ) );
		if ( ! is_multisite() ) {
			$this->assertTrue( user_can( $this->client, 'unfiltered_html' ) );
		}
	}

	public function test_non_listed_cannot_edit_delete_demote_or_reset_listed_user(): void {
		$this->on( array( $this->tuonetti ) );
		foreach ( array( 'edit_user', 'delete_user', 'promote_user', 'remove_user', 'edit_user_meta', 'create_app_password', 'delete_app_passwords' ) as $cap ) {
			$this->assertFalse( user_can( $this->client, $cap, $this->tuonetti ), $cap );
		}
		$other = self::factory()->user->create( array( 'role' => 'editor' ) );
		$this->assertTrue( user_can( $this->client, 'edit_user', $other ), 'Other users stay manageable' );
		$this->assertTrue( user_can( $this->client, 'edit_user', $this->client ), 'Clients edit their own profile' );
	}

	public function test_cron_unrestricted(): void {
		$this->on( array( $this->tuonetti ) );
		add_filter( 'wp_doing_cron', '__return_true' );
		$this->assertTrue( user_can( $this->client, 'update_plugins' ) );
	}

	public function test_off_restricts_nothing(): void {
		$this->set_modules( array(), array( self::ID => array( 'users' => array( $this->tuonetti ) ) ) );
		$this->boot_anyway();
		$this->assertTrue( user_can( $this->client, 'install_plugins' ) );
		$this->assertTrue( user_can( $this->client, 'edit_user', $this->tuonetti ) );
	}

	/** Hook Caps as boot would, while the module is stored as off. */
	private function boot_anyway(): void {
		add_filter( 'user_has_cap', array( Caps::class, 'user_has_cap' ), 10, 4 );
		add_filter( 'map_meta_cap', array( Caps::class, 'map_meta_cap' ), 10, 4 );
	}

	public function test_wp_edits_settings_hidden_from_non_listed(): void {
		$this->on( array( $this->tuonetti ) );
		$this->assertFalse( Access::can_manage( $this->client ) );
		$this->assertTrue( Access::can_manage( $this->tuonetti ) );

		wp_set_current_user( $this->client );
		foreach ( array( 'menu', 'admin_page_hooks', '_registered_pages', '_parent_pages' ) as $global ) {
			$GLOBALS[ $global ] = array();
		}
		Menu::add_menu();
		$this->assertSame( '', menu_page_url( Menu::SLUG, false ) );

		$turn_off = Settings::save_module( self::ID, false, array(), $this->client );
		$this->assertWPError( $turn_off );
		$this->assertTrue( Options::is_on( self::ID ) );

		$direct = Allowlist::normalize( Options::settings( self::ID ), $this->client, false );
		$this->assertWPError( $direct );
		$this->assertSame( 'wpe_tuo_not_allowlisted', $direct->get_error_code() );
	}

	public function test_hide_menus_for_non_listed_only(): void {
		$this->on( array( $this->tuonetti ), array( 'tools.php' ) );
		foreach ( array( $this->client => false, $this->tuonetti => true ) as $user => $kept ) {
			wp_set_current_user( $user );
			$GLOBALS['menu'] = array(
				75 => array( 'Tools', 'edit_posts', 'tools.php' ),
				80 => array( 'Settings', 'manage_options', 'options-general.php' ),
			);
			Caps::hide_menus();
			$slugs = array_column( $GLOBALS['menu'], 2 );
			$this->assertSame( $kept, in_array( 'tools.php', $slugs, true ), (string) $user );
			$this->assertContains( 'options-general.php', $slugs );
		}
	}

	public function test_daily_check_adds_reconnected_mainwp_admin(): void {
		$this->connect_mainwp( 'nobody-yet', 'key-one' );
		$this->assertTrue( Settings::save_module( self::ID, true, array(), $this->tuonetti ) );
		$this->assertSame( array( $this->tuonetti ), Access::allowlist() );

		$new = self::factory()->user->create(
			array(
				'role'       => 'administrator',
				'user_login' => 'mainwp-new',
			)
		);
		$this->connect_mainwp( 'mainwp-new', 'key-two' );
		MainWp::sync();
		$this->assertTrue( Access::is_allowlisted( $new ) );
	}

	public function test_daily_check_ignores_connected_admin_change_without_reconnect(): void {
		$this->connect_mainwp( 'nobody-yet', 'key-one' );
		$this->assertTrue( Settings::save_module( self::ID, true, array(), $this->tuonetti ) );
		$client_login = get_userdata( $this->client )->user_login;
		// A client admin can edit any option on wp-admin/options.php; the key stays the same.
		update_option( 'mainwp_child_connected_admin', $client_login );
		MainWp::sync();
		$this->assertFalse( Access::is_allowlisted( $this->client ) );
	}

	public function test_daily_check_scheduled_on_turn_on_and_cleared_on_turn_off(): void {
		$this->assertTrue( Settings::save_module( self::ID, true, array(), $this->tuonetti ) );
		$this->assertNotFalse( wp_next_scheduled( MainWp::EVENT ) );
		$this->assertTrue( Settings::save_module( self::ID, false, array(), $this->tuonetti ) );
		$this->assertFalse( wp_next_scheduled( MainWp::EVENT ) );
	}
}
