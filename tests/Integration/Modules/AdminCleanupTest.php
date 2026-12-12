<?php
declare(strict_types=1);

namespace Tuonetti\WPEdits\Tests\Modules;

use Tuonetti\WPEdits\Modules\AdminCleanup\Cleanup;
use Tuonetti\WPEdits\Tests\TestCase;

final class AdminCleanupTest extends TestCase {

	private const ID = 'admin_cleanup';

	private int $admin;

	private int $editor;

	public function set_up(): void {
		parent::set_up();
		$this->admin  = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$this->editor = self::factory()->user->create( array( 'role' => 'editor' ) );
	}

	/**
	 * @param array<string, mixed> $settings Settings.
	 */
	private function on( array $settings ): void {
		$this->set_modules( array( self::ID ), array( self::ID => $settings ) );
		$this->boot( self::ID );
	}

	/** Whether a dashboard widget is still registered. */
	private function widget( string $id ): bool {
		global $wp_meta_boxes;
		foreach ( (array) ( $wp_meta_boxes['dashboard'] ?? array() ) as $priorities ) {
			foreach ( (array) $priorities as $boxes ) {
				if ( ! empty( $boxes[ $id ] ) ) {
					return true;
				}
			}
		}
		return false;
	}

	public function test_listed_widgets_removed_others_kept(): void {
		require_once ABSPATH . 'wp-admin/includes/admin.php';
		require_once ABSPATH . 'wp-admin/includes/dashboard.php';
		wp_set_current_user( $this->admin );
		set_current_screen( 'dashboard' );
		$this->on( array( 'widgets' => array( 'dashboard_quick_press', 'dashboard_primary', 'welcome_panel' ) ) );
		$GLOBALS['wp_meta_boxes'] = array();
		wp_dashboard_setup();

		$this->assertFalse( $this->widget( 'dashboard_quick_press' ) );
		$this->assertFalse( $this->widget( 'dashboard_primary' ) );
		$this->assertTrue( $this->widget( 'dashboard_right_now' ) );
		$this->assertTrue( $this->widget( 'dashboard_activity' ) );
		$this->assertFalse( has_action( 'welcome_panel', 'wp_welcome_panel' ) );
	}

	/** The account items as core builds them, after the module has run. */
	private function account_bar(): \WP_Admin_Bar {
		require_once ABSPATH . WPINC . '/class-wp-admin-bar.php';
		wp_update_user(
			array(
				'ID'           => $this->admin,
				'display_name' => 'Ella & Admin',
			)
		);
		wp_set_current_user( $this->admin );
		$this->on( array( 'no_howdy' => true ) );
		$bar = new \WP_Admin_Bar();
		wp_admin_bar_my_account_item( $bar );
		wp_admin_bar_my_account_menu( $bar );
		Cleanup::howdy( $bar );
		return $bar;
	}

	public function test_howdy_removed(): void {
		$bar = $this->account_bar();
		$this->assertGreaterThan( 9991, has_action( 'admin_bar_menu', array( Cleanup::class, 'howdy' ) ), 'Runs after core adds the item' );
		$node = $bar->get_node( 'my-account' );
		$this->assertNotNull( $node );
		$this->assertStringNotContainsString( 'Howdy', (string) $node->title );
		// WordPress up to 7.1 writes class="display-name", 7.2 class="display-name user-display-name".
		$this->assertMatchesRegularExpression( '#<span class="display-name[^"]*">Ella &amp; Admin</span>#', (string) $node->title );
		$this->assertStringNotContainsString( 'Howdy', (string) ( $node->meta['menu_title'] ?? '' ) );
		$this->assertStringContainsString( 'Ella', (string) ( $node->meta['menu_title'] ?? '' ) );
	}

	public function test_howdy_removed_from_account_menu(): void {
		// WordPress 7.2 moved the greeting from the bar into the account menu.
		$node = $this->account_bar()->get_node( 'user-info' );
		$this->assertNotNull( $node );
		$this->assertStringNotContainsString( 'Howdy', (string) $node->title );
		$this->assertStringContainsString( 'Ella &amp; Admin', (string) $node->title );
	}

	public function test_howdy_left_alone_when_off(): void {
		require_once ABSPATH . WPINC . '/class-wp-admin-bar.php';
		wp_set_current_user( $this->admin );
		$this->on( array( 'no_howdy' => false ) );
		$this->assertFalse( has_action( 'admin_bar_menu', array( Cleanup::class, 'howdy' ) ) );
	}

	public function test_front_admin_bar_admins_only(): void {
		$this->on( array( 'admin_bar_admins_only' => true ) );
		wp_set_current_user( $this->editor );
		$this->assertFalse( apply_filters( 'show_admin_bar', true ) );
		wp_set_current_user( $this->admin );
		$this->assertTrue( apply_filters( 'show_admin_bar', true ) );
	}

	public function test_notices_hidden_below_admin(): void {
		$this->on( array( 'notices_admins_only' => true ) );
		$notice = static function () {
			echo 'notice';
		};
		foreach ( array( 'admin_notices', 'all_admin_notices', 'user_admin_notices' ) as $hook ) {
			add_action( $hook, $notice );
		}
		wp_set_current_user( $this->admin );
		do_action( 'in_admin_header' );
		$this->assertNotFalse( has_action( 'admin_notices', $notice ), 'Administrators keep them' );

		wp_set_current_user( $this->editor );
		do_action( 'in_admin_header' );
		foreach ( array( 'admin_notices', 'all_admin_notices', 'user_admin_notices' ) as $hook ) {
			$this->assertFalse( has_action( $hook ), $hook );
		}
	}
}
