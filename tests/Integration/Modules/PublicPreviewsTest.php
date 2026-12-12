<?php
declare(strict_types=1);

namespace Tuonetti\WPEdits\Tests\Modules;

use Tuonetti\WPEdits\Modules\PublicPreviews\Links;
use Tuonetti\WPEdits\Signer;
use Tuonetti\WPEdits\Tests\TestCase;

final class PublicPreviewsTest extends TestCase {

	private const ID = 'public_previews';

	private int $editor;

	private int $draft;

	public function set_up(): void {
		parent::set_up();
		$this->editor = self::factory()->user->create( array( 'role' => 'editor' ) );
		$this->draft  = self::factory()->post->create(
			array(
				'post_status'  => 'draft',
				'post_author'  => $this->editor,
				'post_title'   => 'Draft for a client',
				'post_content' => 'Words nobody should see yet',
			)
		);
		$this->set_modules( array( self::ID ) );
		$this->boot( self::ID );
	}

	public function tear_down(): void {
		unset( $_GET[ Links::PARAM ] );
		parent::tear_down();
	}

	/** Open a URL as a visitor without an account. */
	private function visit( string $url ): void {
		wp_set_current_user( 0 );
		$this->go_to( $url );
	}

	/** @return list<int> IDs the main query found. */
	private function found(): array {
		return array_map( 'intval', wp_list_pluck( $GLOBALS['wp_query']->posts, 'ID' ) );
	}

	/** Swap a link's token for another one. */
	private function with_token( string $url, string $token ): string {
		return add_query_arg( Links::PARAM, rawurlencode( $token ), remove_query_arg( Links::PARAM, $url ) );
	}

	/** The token in a link. */
	private function token_of( string $url ): string {
		parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $query );
		return (string) $query[ Links::PARAM ];
	}

	public function test_valid_link_shows_draft_to_visitor(): void {
		$url = Links::create( $this->draft, 48, $this->editor );
		$this->assertIsString( $url );
		$this->assertStringStartsWith( get_permalink( $this->draft ), $url );

		$this->visit( $url );
		$this->assertFalse( is_404() );
		$this->assertTrue( is_single() );
		$this->assertSame( array( $this->draft ), $this->found() );
		$this->assertFalse( comments_open( $this->draft ), 'No comments on a preview' );
		$this->assertSame( 'draft', get_post_status( $this->draft ), 'The post itself stays a draft' );
		$this->assertSame( array(), ( new \WP_Query( array( 'p' => $this->draft ) ) )->posts, 'Only the main query of that request sees it' );

		$this->visit( get_permalink( $this->draft ) );
		$this->assertTrue( is_404(), 'Without the token the draft stays hidden' );
	}

	public function test_expired_link_404(): void {
		$this->assertIsString( Links::create( $this->draft, 1, $this->editor ) );
		$meta            = get_post_meta( $this->draft, Links::META, true );
		$meta['expires'] = time() - 1;
		update_post_meta( $this->draft, Links::META, $meta );
		$token = Signer::sign( 'preview', $this->draft . '|' . $meta['id'], $meta['expires'] );

		$this->assertFalse( Links::verify( $this->draft, $token ) );
		$this->visit( $this->with_token( get_permalink( $this->draft ), $token ) );
		$this->assertTrue( is_404() );
		$this->assertSame( array(), $this->found() );
	}

	public function test_revoked_link_404(): void {
		$url    = (string) Links::create( $this->draft, 48, $this->editor );
		$author = self::factory()->user->create( array( 'role' => 'author' ) );
		$this->assertFalse( Links::revoke( $this->draft, $author ), 'Someone who may not edit the post cannot revoke' );
		$this->assertTrue( Links::verify( $this->draft, $this->token_of( $url ) ) );

		$this->assertTrue( Links::revoke( $this->draft, $this->editor ) );
		$this->assertSame( '', get_post_meta( $this->draft, Links::META, true ) );
		$this->assertFalse( Links::verify( $this->draft, $this->token_of( $url ) ) );
		$this->visit( $url );
		$this->assertTrue( is_404() );

		$new = (string) Links::create( $this->draft, 48, $this->editor );
		$this->assertNotSame( $url, $new, 'A new link is a new token' );
		$this->assertFalse( Links::verify( $this->draft, $this->token_of( $url ) ), 'The old link stays dead' );
	}

	public function test_token_for_post_a_does_not_open_post_b(): void {
		$other = self::factory()->post->create(
			array(
				'post_status' => 'draft',
				'post_author' => $this->editor,
			)
		);
		$this->assertIsString( Links::create( $other, 48, $this->editor ) );
		$token = $this->token_of( (string) Links::create( $this->draft, 48, $this->editor ) );

		$this->assertFalse( Links::verify( $other, $token ) );
		$this->visit( $this->with_token( get_permalink( $other ), $token ) );
		$this->assertTrue( is_404() );
		$this->assertSame( array(), $this->found() );

		$forged = '0.' . str_repeat( 'a', 64 );
		$this->assertFalse( Links::verify( $this->draft, $forged ) );
		$this->assertFalse( Links::verify( $this->draft, '' ) );
	}

	public function test_hours_bounds_1_to_720(): void {
		$this->assertWPError( Links::create( $this->draft, 0, $this->editor ) );
		$this->assertWPError( Links::create( $this->draft, 721, $this->editor ) );
		$this->assertWPError( Links::create( $this->draft, -5, $this->editor ) );

		$this->assertIsString( Links::create( $this->draft, 1, $this->editor ) );
		$this->assertEqualsWithDelta( time() + HOUR_IN_SECONDS, get_post_meta( $this->draft, Links::META, true )['expires'], 5 );
		$this->assertIsString( Links::create( $this->draft, 720, $this->editor ) );
		$meta = get_post_meta( $this->draft, Links::META, true );
		$this->assertEqualsWithDelta( time() + 720 * HOUR_IN_SECONDS, $meta['expires'], 5 );
		$this->assertMatchesRegularExpression( '/^[0-9a-f]{16}$/D', $meta['id'] );
	}

	public function test_preview_response_is_not_cacheable(): void {
		$this->visit( get_permalink( $this->draft ) );
		$this->assertArrayNotHasKey( 'X-Robots-Tag', apply_filters( 'wp_headers', array(), $GLOBALS['wp'] ), 'Nothing added without a preview' );

		$this->visit( (string) Links::create( $this->draft, 48, $this->editor ) );
		$headers = apply_filters( 'wp_headers', array( 'Last-Modified' => 'x' ), $GLOBALS['wp'] );
		$this->assertStringContainsString( 'no-store', $headers['Cache-Control'] ?? '' );
		$this->assertStringContainsString( 'private', $headers['Cache-Control'] ?? '' );
		$this->assertSame( 'noindex, nofollow', $headers['X-Robots-Tag'] ?? null );
		$this->assertArrayNotHasKey( 'Last-Modified', $headers );
		$this->assertSame( '0', $headers['X-Accel-Expires'] ?? null, 'Server caches that ignore Cache-Control' );
		$this->assertSame( 'no-store', $headers['CDN-Cache-Control'] ?? null );
		// Defined for the rest of this test run once any preview is shown; the HTTP suite checks each response.
		$this->assertTrue( defined( 'DONOTCACHEPAGE' ) );
		$this->assertStringContainsString( 'noindex', get_echo( 'wp_robots' ), 'The robots meta tag says noindex too' );
	}

	public function test_published_post_link_redirects(): void {
		$url = (string) Links::create( $this->draft, 48, $this->editor );
		wp_publish_post( $this->draft );
		$this->assertSame( '', get_post_meta( $this->draft, Links::META, true ), 'Publishing ends the link' );

		$this->visit( $url );
		$status = 0;
		add_filter(
			'wp_redirect',
			static function ( $location, $code ) use ( &$status ) {
				$status = (int) $code;
				return $location;
			},
			1,
			2
		);
		$this->assertSame( get_permalink( $this->draft ), $this->redirect_of( array( Links::class, 'template_redirect' ) ) );
		$this->assertSame( 302, $status );
		$this->assertWPError( Links::create( $this->draft, 48, $this->editor ), 'No links for published posts' );
	}

	public function test_create_refused_without_edit_post_or_nonce(): void {
		$author = self::factory()->user->create( array( 'role' => 'author' ) );
		$this->assertWPError( Links::create( $this->draft, 48, $author ) );
		$this->assertWPError( Links::create( 999999, 48, $this->editor ) );
		$private = self::factory()->post->create( array( 'post_status' => 'private' ) );
		$this->assertWPError( Links::create( $private, 48, $this->editor ), 'Private posts stay private' );
		$this->assertSame( '', get_post_meta( $this->draft, Links::META, true ) );

		wp_set_current_user( $this->editor );
		$request = array(
			'do'      => 'create',
			'post_id' => (string) $this->draft,
			'hours'   => '24',
			'nonce'   => 'bad',
		);
		$this->assertSame( 403, Links::ajax( $request, $this->editor )[0] );
		$this->assertSame( '', get_post_meta( $this->draft, Links::META, true ) );

		$request['nonce'] = wp_create_nonce( Links::AJAX . '_' . $this->draft );
		[ $status, $data ] = Links::ajax( $request, $this->editor );
		$this->assertSame( 200, $status );
		$this->assertTrue( Links::verify( $this->draft, $this->token_of( (string) $data['url'] ) ) );

		wp_set_current_user( $author );
		$request['nonce'] = wp_create_nonce( Links::AJAX . '_' . $this->draft );
		$request['do']    = 'revoke';
		$this->assertSame( 403, Links::ajax( $request, $author )[0], 'A valid nonce is not permission' );
		$this->assertNotSame( '', get_post_meta( $this->draft, Links::META, true ) );
	}

	public function test_box_only_on_unpublished_posts(): void {
		global $wp_meta_boxes;
		require_once ABSPATH . 'wp-admin/includes/template.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-screen.php';
		require_once ABSPATH . 'wp-admin/includes/screen.php';
		wp_set_current_user( $this->editor );
		Links::add_box( 'post', get_post( $this->draft ) );
		$this->assertArrayHasKey( 'wpe-tuo-preview', $wp_meta_boxes['post']['side']['default'] ?? array() );

		$wp_meta_boxes = array();
		$published     = self::factory()->post->create( array( 'post_author' => $this->editor ) );
		Links::add_box( 'post', get_post( $published ) );
		$this->assertArrayNotHasKey( 'wpe-tuo-preview', $wp_meta_boxes['post']['side']['default'] ?? array() );
	}
}
