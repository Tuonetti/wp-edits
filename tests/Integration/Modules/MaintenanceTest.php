<?php
declare(strict_types=1);

namespace Tuonetti\WPEdits\Tests\Modules;

use Tuonetti\WPEdits\Modules\Maintenance\Gate;
use Tuonetti\WPEdits\Signer;
use Tuonetti\WPEdits\Tests\TestCase;

final class MaintenanceTest extends TestCase {

	private const ID = 'maintenance';

	private const KEY = 'k3y-For-Preview';

	public function set_up(): void {
		parent::set_up();
		// Earlier tests may leave an admin screen set; these requests are on the front end.
		require_once ABSPATH . 'wp-admin/includes/admin.php';
		set_current_screen( 'front' );
	}

	public function tear_down(): void {
		unset( $_COOKIE[ Gate::COOKIE ], $_COOKIE[ Gate::LEGACY_COOKIE ], $_GET[ Gate::PARAM ], $GLOBALS['pagenow'] );
		parent::tear_down();
	}

	/**
	 * @param array<string, mixed> $settings Settings.
	 */
	private function on( array $settings = array() ): void {
		$this->set_modules( array( self::ID ), array( self::ID => $settings + array( 'access_key' => self::KEY ) ) );
		$this->boot( self::ID );
	}

	public function test_roles_pass_others_do_not(): void {
		$this->on();
		wp_set_current_user( 0 );
		$this->assertFalse( Gate::passes() );
		foreach ( array( 'administrator', 'editor' ) as $role ) {
			wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
			$this->assertTrue( Gate::passes(), $role );
		}
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );
		$this->assertFalse( Gate::passes(), 'author' );

		$this->on( array( 'roles' => array( 'administrator' ) ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertFalse( Gate::passes(), 'editor not listed' );
	}

	public function test_login_admin_cron_pass(): void {
		$this->on();
		wp_set_current_user( 0 );
		$GLOBALS['pagenow'] = 'wp-login.php';
		$this->assertTrue( Gate::passes() );
		unset( $GLOBALS['pagenow'] );

		add_filter( 'wp_doing_cron', '__return_true' );
		$this->assertTrue( Gate::passes() );
		remove_filter( 'wp_doing_cron', '__return_true' );

		set_current_screen( 'dashboard' );
		$this->assertTrue( Gate::passes() );
		set_current_screen( 'front' );
		$this->assertFalse( Gate::passes() );
	}

	public function test_visitor_rest_503_logged_in_rest_works(): void {
		$this->on();
		$request = new \WP_REST_Request( 'GET', '/wp/v2/posts' );
		wp_set_current_user( 0 );
		$result = apply_filters( 'rest_pre_dispatch', null, rest_get_server(), $request );
		$this->assertWPError( $result );
		$this->assertSame( 503, $result->get_error_data()['status'] ?? null );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertNull( apply_filters( 'rest_pre_dispatch', null, rest_get_server(), $request ) );
	}

	public function test_access_key_sets_signed_cookie_and_cookie_passes(): void {
		$this->on( array( 'cookie_days' => 7 ) );
		wp_set_current_user( 0 );
		$value = Gate::cookie_value( self::KEY, 7 );
		$this->assertTrue( Signer::verify( 'maintenance', self::KEY, $value ) );
		$this->assertEqualsWithDelta( time() + 7 * DAY_IN_SECONDS, (int) strtok( $value, '.' ), 5 );

		$_GET[ Gate::PARAM ] = self::KEY;
		$this->assertSame( 'unlock', Gate::decide() );
		unset( $_GET[ Gate::PARAM ] );

		$_COOKIE[ Gate::COOKIE ] = $value;
		$this->assertTrue( Gate::passes() );
		$this->assertSame( 'pass_private', Gate::decide() );
	}

	public function test_wrong_key_and_tampered_cookie_refused(): void {
		$this->on();
		wp_set_current_user( 0 );
		$_GET[ Gate::PARAM ] = 'wrong';
		$this->assertSame( 'page', Gate::decide() );
		unset( $_GET[ Gate::PARAM ] );

		$value                   = Gate::cookie_value( self::KEY, 30 );
		$_COOKIE[ Gate::COOKIE ] = substr( $value, 0, -1 ) . ( str_ends_with( $value, 'a' ) ? 'b' : 'a' );
		$this->assertFalse( Gate::passes(), 'Tampered' );
		$_COOKIE[ Gate::COOKIE ] = Signer::sign( 'maintenance', self::KEY, time() - 10 );
		$this->assertFalse( Gate::passes(), 'Expired' );
		$_COOKIE[ Gate::COOKIE ] = Gate::cookie_value( 'old-key', 30 );
		$this->assertFalse( Gate::passes(), 'Made for an earlier key' );
		$_COOKIE[ Gate::COOKIE ] = array( 'x' );
		$this->assertFalse( Gate::passes(), 'Not a string' );
	}

	public function test_legacy_1_1_0_cookie_accepted(): void {
		$this->on();
		wp_set_current_user( 0 );
		$_COOKIE[ Gate::LEGACY_COOKIE ] = hash_hmac( 'sha256', 'wpe_cs_access|' . self::KEY, wp_salt( 'auth' ) );
		$this->assertTrue( Gate::passes() );
		$_COOKIE[ Gate::LEGACY_COOKIE ] = hash_hmac( 'sha256', 'wpe_cs_access|other', wp_salt( 'auth' ) );
		$this->assertFalse( Gate::passes() );
	}

	public function test_empty_key_never_opens_site(): void {
		$this->set_modules( array( self::ID ), array( self::ID => array( 'access_key' => '' ) ) );
		$this->boot( self::ID );
		wp_set_current_user( 0 );
		$_COOKIE[ Gate::LEGACY_COOKIE ] = hash_hmac( 'sha256', 'wpe_cs_access|', wp_salt( 'auth' ) );
		$_COOKIE[ Gate::COOKIE ]        = Signer::sign( 'maintenance', '', time() + 3600 );
		$this->assertFalse( Gate::passes() );
		$_GET[ Gate::PARAM ] = '';
		$this->assertSame( 'page', Gate::decide() );
	}

	public function test_key_generated_on_turn_on(): void {
		$catalog  = require dirname( __DIR__, 3 ) . '/modules/maintenance/module.php';
		$settings = array(
			'mode'        => 'maintenance',
			'roles'       => array( 'administrator' ),
			'access_key'  => '',
			'cookie_days' => 30,
		);
		$on       = call_user_func( $catalog['normalize'], $settings, 1, true );
		$this->assertIsArray( $on );
		$this->assertMatchesRegularExpression( '/^[A-Za-z0-9]{32}$/D', $on['access_key'] );
		$this->assertSame( '', call_user_func( $catalog['normalize'], $settings, 1, false )['access_key'], 'Off: nothing generated' );
		$this->assertSame( self::KEY, call_user_func( $catalog['normalize'], array( 'access_key' => self::KEY ) + $settings, 1, true )['access_key'] );
	}

	public function test_access_key_view_is_not_cacheable(): void {
		$this->on();
		wp_set_current_user( 0 );
		$_COOKIE[ Gate::COOKIE ] = Gate::cookie_value( self::KEY, 30 );
		Gate::template_redirect();
		// Defined for the rest of this test run once any preview passes; the HTTP suite checks each response's headers.
		$this->assertTrue( defined( 'DONOTCACHEPAGE' ) );
		$this->assertSame( 'pass_private', Gate::decide() );
	}

	public function test_no_cache_headers_always_say_no_store(): void {
		// WordPress before 6.8 leaves no-store and private out for visitors.
		$old     = array(
			'Expires'       => 'Wed, 11 Jan 1984 05:00:00 GMT',
			'Cache-Control' => 'no-cache, must-revalidate, max-age=0',
		);
		$headers = Gate::no_store( $old );
		$this->assertStringContainsString( 'no-store', $headers['Cache-Control'] );
		$this->assertStringContainsString( 'private', $headers['Cache-Control'] );
		$this->assertSame( $old['Expires'], $headers['Expires'] );
		// Server caches set up to ignore Cache-Control (nginx fastcgi_ignore_headers) and CDNs.
		$this->assertSame( '0', $headers['X-Accel-Expires'] ?? null );
		$this->assertSame( 'no-store', $headers['CDN-Cache-Control'] ?? null );
		$this->assertSame( 'no-cache', $headers['X-LiteSpeed-Cache-Control'] ?? null );
		// The usual nginx and APO skip lists match the access cookie, so they never cache what it opens.
		$this->assertMatchesRegularExpression( '/wordpress_no_cache/', Gate::COOKIE );
		$this->assertStringStartsWith( 'wordpress_', Gate::COOKIE );

		$this->on();
		wp_set_current_user( 0 );
		$_COOKIE[ Gate::COOKIE ] = Gate::cookie_value( self::KEY, 30 );
		Gate::template_redirect();
		$this->assertStringContainsString( 'no-store', wp_get_nocache_headers()['Cache-Control'], 'The access-link view is sent with no-store' );
	}

	public function test_page_has_no_external_urls(): void {
		$this->on( array( 'mode' => 'coming_soon' ) );
		$html = Gate::page_html( 'coming_soon' );
		$this->assertStringContainsString( 'Opening soon', $html );
		$this->assertStringContainsString( '<svg', $html );
		preg_match_all( '#(?:https?:)?//[^\s"\'<>)]+#i', $html, $urls );
		foreach ( $urls[0] as $url ) {
			$this->assertStringStartsWith( \Tuonetti\WPEdits\Brand::SITE_URL, $url, 'No outside requests' );
		}
		$this->assertStringContainsString( "We'll be back soon", str_replace( '&#039;', "'", Gate::page_html( 'maintenance' ) ) );
	}
}
