<?php
declare(strict_types=1);

namespace Tuonetti\WPEdits\Tests\Admin;

use Tuonetti\WPEdits\Admin\Menu;
use Tuonetti\WPEdits\Admin\Page;
use Tuonetti\WPEdits\Options;
use Tuonetti\WPEdits\Tests\TestCase;

final class PageTest extends TestCase {

	private int $admin;

	public function set_up(): void {
		parent::set_up();
		foreach ( array( 'menu', 'submenu', 'admin_page_hooks', '_registered_pages', '_parent_pages' ) as $global ) {
			$GLOBALS[ $global ] = array();
		}
		$this->admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $this->admin );
		Menu::register();
		$_POST = array();
		$_GET  = array();
	}

	public function tear_down(): void {
		$_POST    = array();
		$_GET     = array();
		$_REQUEST = array();
		parent::tear_down();
	}

	private function menu_registered(): bool {
		foreach ( array( 'menu', 'admin_page_hooks', '_registered_pages', '_parent_pages' ) as $global ) {
			$GLOBALS[ $global ] = array();
		}
		Menu::add_menu();
		return '' !== menu_page_url( Menu::SLUG, false );
	}

	private function post( string $group, array $fields, bool $nonce = true ): void {
		$_POST = array_merge( array( 'action' => 'wpe_tuo_save', 'group' => $group ), $fields );
		if ( $nonce ) {
			$_POST['_wpnonce'] = wp_create_nonce( 'wpe_tuo_save_' . $group );
		}
		$_REQUEST = $_POST;
	}

	private function render( string $tab ): string {
		$_GET['tab'] = $tab;
		ob_start();
		Page::render();
		return (string) ob_get_clean();
	}

	public function test_menu_hidden_from_editor_and_from_non_allowlisted_admin_in_client_mode(): void {
		$this->assertTrue( $this->menu_registered() );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertFalse( $this->menu_registered() );
		wp_set_current_user( $this->admin );
		$other = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$this->set_modules( array( 'client_mode' ), array( 'client_mode' => array( 'users' => array( $other ) ) ) );
		$this->assertFalse( $this->menu_registered() );
		wp_set_current_user( $other );
		$this->assertTrue( $this->menu_registered() );
	}

	public function test_save_without_nonce_refused_and_nothing_changes(): void {
		$before = get_option( Options::KEY );
		$this->post( 'speed', array( 'modules' => array( 'alpha' => '1' ) ), false );
		try {
			Page::handle_save();
			$this->fail( 'Saved without a nonce' );
		} catch ( \WPDieException $e ) {
			$this->assertSame( $before, get_option( Options::KEY ) );
		}
	}

	public function test_save_by_non_allowlisted_admin_refused_in_client_mode(): void {
		$other = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$this->set_modules( array( 'client_mode' ), array( 'client_mode' => array( 'users' => array( $other ) ) ) );
		$before = get_option( Options::KEY );
		$this->post( 'speed', array( 'modules' => array( 'alpha' => '1' ) ) );
		try {
			Page::handle_save();
			$this->fail( 'Saved by a user off the allow-list' );
		} catch ( \WPDieException $e ) {
			$this->assertSame( $before, get_option( Options::KEY ) );
		}
	}

	public function test_good_save_turns_module_on_and_returns_to_the_tab(): void {
		$this->post( 'speed', array( 'modules' => array( 'alpha' => '1' ), 'settings' => array( 'alpha' => array( 'x' => '5', 'y' => '3' ) ) ) );
		$location = $this->redirect_of( array( Page::class, 'handle_save' ) );
		$this->assertStringContainsString( 'page=wpe-tuo-settings', $location );
		$this->assertStringContainsString( 'tab=speed', $location );
		$this->assertTrue( Options::is_on( 'alpha' ) );
		$this->assertSame( 5, Options::settings( 'alpha' )['x'] );
		$this->assertStringContainsString( 'Settings saved.', $this->render( 'speed' ) );
	}

	public function test_bad_value_shows_error_and_keeps_old_value(): void {
		$this->set_modules( array( 'gamma' ), array( 'gamma' => array( 'count' => 100 ) ) );
		$before = get_option( Options::KEY );
		$this->post( 'content', array( 'modules' => array( 'gamma' => '1' ), 'settings' => array( 'gamma' => array( 'count' => '1000' ) ) ) );
		$this->redirect_of( array( Page::class, 'handle_save' ) );
		$this->assertSame( $before, get_option( Options::KEY ) );
		$html = $this->render( 'content' );
		$this->assertStringContainsString( 'between 15 and 300', $html );
		$this->assertMatchesRegularExpression( '/name="settings\[gamma\]\[count\]"[^>]*value="100"/', $html );
	}

	public function test_risky_module_needs_the_confirm_box(): void {
		$this->post( 'content', array( 'modules' => array( 'gamma' => '1' ) ) );
		$this->redirect_of( array( Page::class, 'handle_save' ) );
		$this->assertFalse( Options::is_on( 'gamma' ) );
		$this->assertStringContainsString( 'Fixture risk text.', $this->render( 'content' ) );
		$this->post( 'content', array( 'modules' => array( 'gamma' => '1' ), 'confirm' => array( 'gamma' => '1' ) ) );
		$this->redirect_of( array( Page::class, 'handle_save' ) );
		$this->assertTrue( Options::is_on( 'gamma' ) );
	}

	public function test_unchanged_modules_are_not_saved_again(): void {
		$this->set_modules( array( 'alpha' ), array( 'alpha' => array( 'x' => 2, 'y' => 3 ) ) );
		$calls = 0;
		add_action(
			'wpe_tuo_settings_changed',
			static function () use ( &$calls ) {
				++$calls;
			}
		);
		$this->post( 'speed', array( 'modules' => array( 'alpha' => '1' ), 'settings' => array( 'alpha' => array( 'x' => '2', 'y' => '3' ) ) ) );
		$this->redirect_of( array( Page::class, 'handle_save' ) );
		$this->assertSame( 0, $calls );
	}

	public function test_a_bool_left_out_of_the_post_keeps_its_value(): void {
		$this->set_modules( array( 'beta' ), array( 'beta' => array( 'z' => true ) ) );
		$this->post( 'security', array( 'modules' => array( 'beta' => '1' ) ) );
		$this->redirect_of( array( Page::class, 'handle_save' ) );
		$this->assertTrue( Options::settings( 'beta' )['z'], 'A card whose fields were not posted keeps its values' );
		$this->post( 'security', array( 'modules' => array( 'beta' => '1' ), 'settings' => array( 'beta' => array( 'z' => '0' ) ) ) );
		$this->redirect_of( array( Page::class, 'handle_save' ) );
		$this->assertFalse( Options::settings( 'beta' )['z'], 'The hidden 0 of an unticked box turns it off' );
	}

	public function test_secret_is_never_printed_and_empty_keeps_it(): void {
		$this->set_modules( array( 'beta' ), array( 'beta' => array( 'secret_key' => 'topsecret-value', 'z' => false ) ) );
		$html = $this->render( 'security' );
		$this->assertStringNotContainsString( 'topsecret-value', $html );
		$this->assertStringContainsString( 'name="settings[beta][secret_key]"', $html );
		$this->post( 'security', array( 'modules' => array( 'beta' => '1' ), 'settings' => array( 'beta' => array( 'secret_key' => '', 'z' => '1' ) ) ) );
		$this->redirect_of( array( Page::class, 'handle_save' ) );
		$this->assertSame( 'topsecret-value', Options::stored( 'beta' )['secret_key'] );
		$this->assertTrue( Options::settings( 'beta' )['z'] );
	}

	public function test_a_list_with_choices_is_ticked_boxes(): void {
		$this->set_modules( array( 'gamma' ) );
		$html = $this->render( 'content' );
		$this->assertMatchesRegularExpression( '#<input type="checkbox" name="settings\[gamma\]\[kinds\]\[\]" value="ant" checked=\'checked\'\s*/?> ant</label>#', $html );
		$this->assertMatchesRegularExpression( '#<input type="checkbox" name="settings\[gamma\]\[kinds\]\[\]" value="bee"\s*/?> Bumble bee</label>#', $html );
		$this->post( 'content', array( 'modules' => array( 'gamma' => '1' ), 'settings' => array( 'gamma' => array( 'kinds' => array( '', 'bee' ) ) ) ) );
		$this->redirect_of( array( Page::class, 'handle_save' ) );
		$this->assertSame( array( 'bee' ), Options::settings( 'gamma' )['kinds'] );
		$this->post( 'content', array( 'modules' => array( 'gamma' => '1' ), 'settings' => array( 'gamma' => array( 'kinds' => array( '' ) ) ) ) );
		$this->redirect_of( array( Page::class, 'handle_save' ) );
		$this->assertSame( array(), Options::settings( 'gamma' )['kinds'], 'Every box unticked: an empty list' );
		$this->set_modules( array( 'gamma' ), array( 'gamma' => array( 'kinds' => array( 'bee' ) ) ) );
		$this->post( 'content', array( 'modules' => array( 'gamma' => '1' ) ) );
		$this->redirect_of( array( Page::class, 'handle_save' ) );
		$this->assertSame( array( 'bee' ), Options::settings( 'gamma' )['kinds'], 'Not on the form: kept' );
	}

	public function test_choices_show_their_labels(): void {
		$html = $this->render( 'content' );
		$this->assertMatchesRegularExpression( '#<option value="there"[^>]*>Over there</option>#', $html );
		$this->assertMatchesRegularExpression( '#<option value="here"[^>]*>here</option>#', $html, 'A choice without a label shows its value' );
	}

	public function test_module_needing_newer_wordpress_says_so(): void {
		$this->assertStringContainsString( 'Needs WordPress 99.0', $this->render( 'admin' ) );
	}

	public function test_every_tab_renders(): void {
		foreach ( array( 'speed', 'security', 'content', 'admin', 'agency', 'tools' ) as $tab ) {
			$html = $this->render( $tab );
			$this->assertStringContainsString( 'nav-tab-active', $html, $tab );
			$this->assertStringContainsString( '<svg', $html, $tab );
		}
		$this->assertStringContainsString( 'wpe_tuo_export', $this->render( 'tools' ) );
	}

	public function test_old_settings_url_redirects(): void {
		$GLOBALS['pagenow'] = 'options-general.php';
		$_GET['page']       = 'wpe-tuo-settings';
		$location           = $this->redirect_of( array( Menu::class, 'redirect_old_url' ) );
		$this->assertSame( admin_url( 'admin.php?page=wpe-tuo-settings' ), $location );
	}

	public function test_plugin_row_links(): void {
		$links = (array) apply_filters( 'plugin_row_meta', array(), plugin_basename( WPE_TUO_FILE ), array(), '' );
		$html  = implode( ' ', $links );
		$this->assertStringContainsString( 'mailto:asiakaspalvelu@tuonetti.fi', $html );
		$this->assertStringContainsString( 'https://github.com/Tuonetti/wp-edits/blob/main/CHANGELOG.md', $html );
		$this->assertSame( array(), apply_filters( 'plugin_row_meta', array(), 'akismet/akismet.php', array(), '' ) );
	}
}
