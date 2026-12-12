<?php
declare(strict_types=1);

namespace Tuonetti\WPEdits\Tests\Http;

/**
 * Public preview links on a real site: a visitor sees the draft, caches are told not to keep it,
 * and the link stops once the post is published.
 */
final class PublicPreviewsHttpTest extends HttpTestCase {

	private int $post = 0;

	protected function tearDown(): void {
		if ( $this->post ) {
			$this->wp_result( 'post', 'delete', (string) $this->post, '--force' );
		}
		$this->set_modules( array() );
		parent::tearDown();
	}

	/** Path and query of a full URL on the test site. */
	private function path_of( string $url ): string {
		$parts = (array) parse_url( $url );
		return ( $parts['path'] ?? '/' ) . ( isset( $parts['query'] ) ? '?' . $parts['query'] : '' );
	}

	public function test_visitor_sees_draft_until_published(): void {
		$this->set_modules( array( 'public_previews' ) );
		$this->post = (int) $this->wp( 'post', 'create', '--post_status=draft', '--post_title=Preview draft', '--post_content=Words for the client only', '--post_author=1', '--porcelain' );
		$url        = $this->wp( 'eval', 'echo Tuonetti\WPEdits\Modules\PublicPreviews\Links::create( ' . $this->post . ', 48, 1 );' );

		$preview = $this->get( $this->path_of( $url ) );
		$this->assertSame( 200, $preview->status );
		$this->assertStringContainsString( 'Words for the client only', $preview->body );
		$this->assertStringContainsString( 'no-store', (string) $preview->header( 'cache-control' ) );
		$this->assertSame( 'noindex, nofollow', $preview->header( 'x-robots-tag' ) );

		$plain = $this->get( '/?p=' . $this->post );
		$this->assertSame( 404, $plain->status );
		$this->assertStringNotContainsString( 'Words for the client only', $plain->body );

		$forged = $this->get( '/?p=' . $this->post . '&wpe_tuo_preview=0.' . str_repeat( 'a', 64 ) );
		$this->assertSame( 404, $forged->status );
		$this->assertStringNotContainsString( 'Words for the client only', $forged->body );

		$this->wp( 'post', 'update', (string) $this->post, '--post_status=publish' );
		$permalink = $this->wp( 'eval', 'echo get_permalink( ' . $this->post . ' );' );
		$after     = $this->get( $this->path_of( $url ) );
		$this->assertSame( 302, $after->status );
		$this->assertSame( $permalink, $after->header( 'location' ) );
	}
}
