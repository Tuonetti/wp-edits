<?php
declare(strict_types=1);

namespace Tuonetti\WPEdits\Tests\Http;

final class CommentsOffHttpTest extends HttpTestCase {

	private int $post = 0;

	protected function tearDown(): void {
		if ( $this->post > 0 ) {
			$this->wp( 'post', 'delete', (string) $this->post, '--force' );
		}
		$this->set_modules( array() );
		parent::tearDown();
	}

	public function test_direct_post_to_wp_comments_post_refused(): void {
		$this->post = (int) $this->wp( 'post', 'create', '--post_title=Open post', '--post_status=publish', '--comment_status=open', '--porcelain' );
		$this->set_modules( array( 'comments_off' ) );
		$response = $this->post(
			'/wp-comments-post.php',
			array(
				'comment_post_ID' => (string) $this->post,
				'author'          => 'Visitor',
				'email'           => 'visitor@example.com',
				'comment'         => 'Hello there, this is a comment.',
			)
		);
		$this->assertSame( 403, $response->status );
		$this->assertSame( '0', $this->wp( 'comment', 'list', '--post_id=' . $this->post, '--format=count' ) );
	}
}
