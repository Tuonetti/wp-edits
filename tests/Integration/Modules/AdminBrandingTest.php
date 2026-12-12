<?php
declare(strict_types=1);

namespace Tuonetti\WPEdits\Tests\Modules;

use Tuonetti\WPEdits\Brand;
use Tuonetti\WPEdits\Modules\AdminBranding\Branding;
use Tuonetti\WPEdits\Modules\AdminBranding\Dashboard;
use Tuonetti\WPEdits\Tests\TestCase;

final class AdminBrandingTest extends TestCase {

	private const ID = 'admin_branding';

	private function on(): void {
		remove_all_actions( 'admin_bar_menu' );
		remove_all_actions( 'wp_dashboard_setup' );
		remove_all_filters( 'admin_footer_text' );
		$this->set_modules( array( self::ID ) );
		$this->boot( self::ID );
	}

	private function bar(): \WP_Admin_Bar {
		require_once ABSPATH . WPINC . '/class-wp-admin-bar.php';
		$bar = new \WP_Admin_Bar();
		wp_admin_bar_wp_menu( $bar );
		return $bar;
	}

	public function test_wordpress_logo_replaced_with_tuonetti_menu(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->on();
		$this->assertGreaterThan( 10, has_action( 'admin_bar_menu', array( Branding::class, 'admin_bar' ) ), 'Runs after core adds its logo' );

		$bar = $this->bar();
		$this->assertNotNull( $bar->get_node( 'wp-logo' ) );
		Branding::admin_bar( $bar );

		$this->assertNull( $bar->get_node( 'wp-logo' ) );
		$node = $bar->get_node( 'wpe-tuo' );
		$this->assertNotNull( $node );
		$this->assertStringContainsString( '<svg', (string) $node->title );
		$this->assertStringContainsString( 'Tuonetti', (string) $node->title, 'Screen readers get a name' );
		$this->assertSame( admin_url( 'index.php#wpe_tuo_dashboard' ), $node->href, 'A link, so the menu is reachable by keyboard' );

		$support = $bar->get_node( 'wpe-tuo-support' );
		$this->assertNotNull( $support );
		$this->assertSame( 'wpe-tuo', $support->parent );
		$this->assertSame( 'mailto:' . Brand::SUPPORT_EMAIL, $support->href );

		$portal = $bar->get_node( 'wpe-tuo-portal' );
		$this->assertNotNull( $portal );
		$this->assertSame( 'wpe-tuo', $portal->parent );
		$this->assertSame( Brand::PORTAL_URL, $portal->href );
	}

	public function test_site_status_link_only_for_managers(): void {
		$this->on();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$bar = $this->bar();
		Branding::admin_bar( $bar );
		$status = $bar->get_node( 'wpe-tuo-status' );
		$this->assertNotNull( $status );
		$this->assertSame( admin_url( 'index.php#wpe_tuo_dashboard' ), $status->href );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$bar = $this->bar();
		Branding::admin_bar( $bar );
		$this->assertNull( $bar->get_node( 'wpe-tuo-status' ) );
		$this->assertNotNull( $bar->get_node( 'wpe-tuo-support' ) );
	}

	public function test_footer_text(): void {
		$this->on();
		$text = (string) apply_filters( 'admin_footer_text', 'Thank you for creating with WordPress.' );
		$this->assertStringContainsString( 'Site maintained by Tuonetti', $text );
		$this->assertStringContainsString( 'href="mailto:' . Brand::SUPPORT_EMAIL . '"', $text );
		$this->assertStringNotContainsString( 'WordPress', $text );
	}

	public function test_dashboard_box_first_with_contacts(): void {
		require_once ABSPATH . 'wp-admin/includes/admin.php';
		require_once ABSPATH . 'wp-admin/includes/dashboard.php';
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		set_current_screen( 'dashboard' );
		$this->on();
		$GLOBALS['wp_meta_boxes'] = array();
		wp_dashboard_setup();

		$first = null;
		foreach ( array( 'high', 'sorted', 'core', 'default', 'low' ) as $priority ) {
			$boxes = $GLOBALS['wp_meta_boxes']['dashboard']['normal'][ $priority ] ?? array();
			if ( array() !== $boxes ) {
				$first = array_key_first( $boxes );
				break;
			}
		}
		$this->assertSame( 'wpe_tuo_dashboard', $first );

		add_filter( 'wpe_tuo_dashboard_health', static fn() => '<p class="slot">Hosting: good</p><script>x</script>' );
		ob_start();
		Dashboard::render();
		$html = (string) ob_get_clean();
		$this->assertStringContainsString( 'This site is maintained by Tuonetti', $html );
		$this->assertStringContainsString( 'mailto:asiakaspalvelu@tuonetti.fi', $html );
		$this->assertStringContainsString( 'https://oma.tuonetti.fi', $html );
		$this->assertStringContainsString( '<svg', $html );
		$this->assertStringContainsString( '<p class="slot">Hosting: good</p>', $html );
		$this->assertStringNotContainsString( '<script', $html );
	}

	public function test_health_slot_empty_by_default(): void {
		ob_start();
		Dashboard::health_slot();
		$this->assertSame( '', (string) ob_get_clean() );
	}

	public function test_no_external_assets(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->on();
		require_once ABSPATH . 'wp-admin/includes/admin.php';
		set_current_screen( 'dashboard' );
		$this->assertNotFalse( has_action( 'admin_enqueue_scripts', array( Branding::class, 'assets' ) ) );
		Branding::assets();
		$this->assertTrue( wp_style_is( Branding::HANDLE, 'enqueued' ) );
		$this->assertStringStartsWith( WPE_TUO_URL, (string) wp_styles()->registered[ Branding::HANDLE ]->src );
		$css = (string) file_get_contents( WPE_TUO_DIR . 'assets/admin/branding.css' );
		$this->assertDoesNotMatchRegularExpression( '#(https?:)?//#', $css );
	}
}
