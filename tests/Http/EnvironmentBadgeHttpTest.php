<?php
declare(strict_types=1);

namespace Tuonetti\WPEdits\Tests\Http;

/**
 * The environment badge on the (production) test site, and the copy warning.
 */
final class EnvironmentBadgeHttpTest extends HttpTestCase {

	protected function tearDown(): void {
		$this->set_modules( array() );
		parent::tearDown();
	}

	public function test_badge_and_copy_warning_on_production(): void {
		$this->set_modules( array( 'environment_badge' ), array( 'environment_badge' => array( 'production_url' => 'https://www.example-production.fi' ) ) );
		$page = $this->get( '/wp-admin/index.php', array(), $this->login_cookies( 'admin' ) );
		$this->assertSame( 200, $page->status );
		$this->assertMatchesRegularExpression( '/id=[\'"]wp-admin-bar-wpe-tuo-env[\'"]/', $page->body );
		$this->assertStringContainsString( '#008a20', $page->body );
		$this->assertStringContainsString( 'example-production.fi', $page->body );
		$this->assertStringContainsString( 'WP_ENVIRONMENT_TYPE', $page->body );
		$this->assertStringNotContainsString( 'noindex', $this->get( '/robots.txt' )->body . implode( ',', $this->get( '/' )->headers['x-robots-tag'] ?? array() ) );
	}

	public function test_no_warning_when_address_matches(): void {
		$this->set_modules( array( 'environment_badge' ), array( 'environment_badge' => array( 'production_url' => 'http://127.0.0.1:' . self::$env['port'] ) ) );
		$page = $this->get( '/wp-admin/index.php', array(), $this->login_cookies( 'admin' ) );
		$this->assertStringNotContainsString( 'WP_ENVIRONMENT_TYPE', $page->body );
	}
}
