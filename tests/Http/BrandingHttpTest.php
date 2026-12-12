<?php
declare(strict_types=1);

namespace Tuonetti\WPEdits\Tests\Http;

/**
 * The branded login page and the admin branding on a real site.
 */
final class BrandingHttpTest extends HttpTestCase {

	protected function tearDown(): void {
		$this->set_modules( array() );
		parent::tearDown();
	}

	public function test_login_page_is_branded(): void {
		$this->set_modules( array( 'login_branding' ) );
		$page = $this->get( '/wp-login.php' );
		$this->assertSame( 200, $page->status );
		$this->assertStringContainsString( 'assets/login.css', $page->body );
		$this->assertStringContainsString( 'Site maintained by Tuonetti', $page->body );
		$this->assertStringContainsString( 'mailto:asiakaspalvelu@tuonetti.fi', $page->body );
		$this->assertStringNotContainsString( 'href="https://wordpress.org/"', $page->body );
	}

	public function test_admin_has_tuonetti_menu_dashboard_box_and_footer(): void {
		$this->set_modules( array( 'admin_branding' ) );
		$page = $this->get( '/wp-admin/index.php', array(), $this->login_cookies( 'admin' ) );
		$this->assertSame( 200, $page->status );
		// Core prints admin bar ids in single quotes.
		$this->assertMatchesRegularExpression( '/id=[\'"]wp-admin-bar-wpe-tuo[\'"]/', $page->body );
		$this->assertDoesNotMatchRegularExpression( '/id=[\'"]wp-admin-bar-wp-logo[\'"]/', $page->body );
		$this->assertMatchesRegularExpression( '/id=[\'"]wp-admin-bar-wpe-tuo-status[\'"]/', $page->body );
		$this->assertStringContainsString( 'id="wpe_tuo_dashboard"', $page->body );
		$this->assertStringContainsString( 'Site maintained by Tuonetti', $page->body );
		$this->assertStringContainsString( 'assets/admin/branding.css', $page->body );
	}
}
