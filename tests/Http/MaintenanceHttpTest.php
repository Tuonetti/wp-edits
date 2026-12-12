<?php
declare(strict_types=1);

namespace Tuonetti\WPEdits\Tests\Http;

/**
 * Maintenance and coming soon on a real site.
 */
final class MaintenanceHttpTest extends HttpTestCase {

	private const KEY = 'preview-key-123';

	protected function tearDown(): void {
		$this->set_modules( array() );
		parent::tearDown();
	}

	/** @param array<string, mixed> $settings Settings. */
	private function on( array $settings = array() ): void {
		$this->set_modules( array( 'maintenance' ), array( 'maintenance' => $settings + array( 'access_key' => self::KEY ) ) );
	}

	public function test_visitor_gets_503_with_retry_after_per_mode(): void {
		$this->on();
		$r = $this->get( '/' );
		$this->assertSame( 503, $r->status );
		$this->assertSame( '3600', $r->header( 'retry-after' ) );
		$this->assertStringContainsString( 'no-store', (string) $r->header( 'cache-control' ) );
		$this->assertSame( 'noindex, nofollow', $r->header( 'x-robots-tag' ) );
		$this->assertStringContainsString( 'back soon', $r->body );
		$this->assertStringContainsString( 'lang="en-US"', $r->body );

		$this->on( array( 'mode' => 'coming_soon' ) );
		$r = $this->get( '/' );
		$this->assertSame( 503, $r->status );
		$this->assertSame( '86400', $r->header( 'retry-after' ) );
		$this->assertStringContainsString( 'Opening soon', $r->body );

		$this->assertSame( 200, $this->get( '/wp-login.php' )->status, 'The login page stays open' );
		$admin = $this->get( '/', array(), $this->login_cookies( 'admin' ) );
		$this->assertSame( 200, $admin->status, 'Administrators see the site' );
	}

	public function test_visitor_rest_and_mainwp_parameter_get_503(): void {
		$this->on();
		$rest = $this->get( '/wp-json/wp/v2/posts' );
		$this->assertSame( 503, $rest->status );
		$this->assertSame( 'wpe_tuo_maintenance', json_decode( $rest->body, true )['code'] ?? null );

		$mainwp = $this->post( '/', array( 'mainwpsignature' => 'x', 'function' => 'stats' ) );
		$this->assertSame( 503, $mainwp->status, 'A MainWP parameter alone opens nothing' );
	}

	public function test_access_link_sets_cookie_then_site_opens_uncached(): void {
		$this->on( array( 'cookie_days' => 7 ) );
		$unlock = $this->get( '/?access=' . self::KEY . '&p=1' );
		$this->assertSame( 302, $unlock->status );
		$this->assertStringNotContainsString( 'access=', (string) $unlock->header( 'location' ) );
		$this->assertStringContainsString( 'p=1', (string) $unlock->header( 'location' ) );
		$cookie = '';
		foreach ( $unlock->headers['set-cookie'] ?? array() as $line ) {
			if ( str_starts_with( $line, 'wordpress_no_cache_wpe_tuo_access=' ) ) {
				$cookie = $line;
			}
		}
		$this->assertNotSame( '', $cookie );
		$this->assertStringContainsString( 'HttpOnly', $cookie );
		$this->assertStringContainsStringIgnoringCase( 'SameSite=Lax', $cookie );
		$value = rawurldecode( (string) strtok( substr( $cookie, strlen( 'wordpress_no_cache_wpe_tuo_access=' ) ), ';' ) );

		$open = $this->get( '/', array(), array( 'wordpress_no_cache_wpe_tuo_access' => $value ) );
		$this->assertSame( 200, $open->status );
		$this->assertStringContainsString( 'no-store', (string) $open->header( 'cache-control' ) );
		$this->assertStringContainsString( 'private', (string) $open->header( 'cache-control' ) );

		$this->assertSame( 503, $this->get( '/?access=wrong' )->status );
		$this->assertSame( 503, $this->get( '/', array(), array( 'wordpress_no_cache_wpe_tuo_access' => $value . 'x' ) )->status );
	}
}
