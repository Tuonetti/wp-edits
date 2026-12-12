<?php
declare(strict_types=1);

namespace Tuonetti\WPEdits\Tests\Http;

/**
 * W5: every door that tells a visitor the account names.
 */
final class UserEnumerationTest extends HttpTestCase {

	private static bool $editor_made = false;

	protected function setUp(): void {
		parent::setUp();
		if ( ! self::$editor_made ) {
			$this->wp_result( 'user', 'delete', 'wpe-editor', '--yes' );
			$this->wp( 'user', 'create', 'wpe-editor', 'wpe-editor@example.com', '--role=editor' );
			self::$editor_made = true;
		}
	}

	protected function tearDown(): void {
		$this->set_modules( array() );
		parent::tearDown();
	}

	public static function tearDownAfterClass(): void {
		self::$editor_made = false;
		parent::tearDownAfterClass();
	}

	/**
	 * @param array<string, mixed> $settings User privacy settings.
	 */
	private function on( array $settings = array() ): void {
		$this->set_modules( array( 'user_privacy' ), array( 'user_privacy' => $settings ) );
	}

	public function test_author_query_is_404_before_canonical_redirect(): void {
		$this->on( array( 'authors' => 'lookup' ) );
		$r = $this->get( '/?author=1' );
		$this->assertSame( 404, $r->status );
		$this->assertNull( $r->header( 'location' ) );
		$this->assertStringNotContainsString( '/author/admin', $r->body );
	}

	public function test_author_archive_404_in_archives_mode_and_kept_in_lookup_mode(): void {
		$this->on( array( 'authors' => 'archives' ) );
		$this->assertSame( 404, $this->get( '/author/admin/' )->status );
		$this->assertSame( 404, $this->get( '/author/admin/feed/' )->status );
		$this->assertSame( 404, $this->get( '/?author=1' )->status );
		$this->on( array( 'authors' => 'lookup' ) );
		$this->assertSame( 200, $this->get( '/author/admin/' )->status );
	}

	public function test_rest_users_hidden_from_visitors_kept_for_editors(): void {
		$this->on();
		foreach ( array( '/wp-json/wp/v2/users', '/wp-json/wp/v2/users/1', '/?rest_route=/wp/v2/users' ) as $path ) {
			$this->assertContains( $this->get( $path )->status, array( 401, 404 ), $path );
		}
		$cookies = $this->login_cookies( 'wpe-editor' );
		$nonce   = $this->wp(
			'eval',
			'$_COOKIE[LOGGED_IN_COOKIE] = ' . var_export( $cookies[ $this->logged_in_cookie_name( $cookies ) ], true ) . ';'
			. ' wp_set_current_user( get_user_by( "login", "wpe-editor" )->ID ); echo wp_create_nonce( "wp_rest" );'
		);
		$r = $this->get( '/wp-json/wp/v2/users', array( 'X-WP-Nonce' => $nonce ), $cookies );
		$this->assertSame( 200, $r->status, $r->body );
	}

	public function test_users_sitemap_gone(): void {
		$this->assertSame( 200, $this->get( '/wp-sitemap-users-1.xml' )->status, 'The test site has a users sitemap to begin with' );
		$this->on();
		$this->assertSame( 404, $this->get( '/wp-sitemap-users-1.xml' )->status );
		$this->assertStringNotContainsString( 'wp-sitemap-users', $this->get( '/wp-sitemap.xml' )->body );
	}

	public function test_embed_author_removed(): void {
		$url = trim( $this->wp( 'eval', 'echo get_permalink( 1 );' ) );
		$this->on();
		$r    = $this->get( '/wp-json/oembed/1.0/embed?url=' . rawurlencode( $url ) );
		$data = (array) json_decode( $r->body, true );
		$this->assertSame( 200, $r->status, $r->body );
		$this->assertArrayHasKey( 'title', $data );
		$this->assertArrayNotHasKey( 'author_name', $data );
		$this->assertArrayNotHasKey( 'author_url', $data );
	}

	/**
	 * @param array<string, string> $cookies Cookies from login_cookies().
	 */
	private function logged_in_cookie_name( array $cookies ): string {
		foreach ( array_keys( $cookies ) as $name ) {
			if ( str_starts_with( (string) $name, 'wordpress_logged_in_' ) ) {
				return (string) $name;
			}
		}
		$this->fail( 'No logged-in cookie' );
	}
}
