<?php
declare(strict_types=1);

namespace Tuonetti\WPEdits\Tests\Http;

/**
 * Review Focus 3: the same decision on every door into the REST API.
 */
final class RestAccessHttpTest extends HttpTestCase {

	protected function setUp(): void {
		parent::setUp();
		$this->set_modules( array( 'rest_access' ) );
	}

	protected function tearDown(): void {
		$this->set_modules( array() );
		parent::tearDown();
	}

	public function test_rest_route_query_is_blocked_too(): void {
		$this->assertSame( 401, $this->get( '/?rest_route=/wp/v2/users' )->status );
		$this->assertSame( 401, $this->get( '/?rest_route=/blocked-ns/v1/x' )->status );
		$this->assertSame( 200, $this->get( '/?rest_route=/wp/v2/posts' )->status );
	}

	public function test_batch_cannot_wrap_blocked_route(): void {
		$body = (string) json_encode(
			array(
				'requests' => array(
					array(
						'method' => 'POST',
						'path'   => '/blocked-ns/v1/x',
					),
				),
			),
			JSON_UNESCAPED_SLASHES
		);
		$r    = $this->post( '/wp-json/batch/v1', $body, array( 'Content-Type' => 'application/json' ) );
		$data = (array) json_decode( $r->body, true );
		$this->assertSame( 207, $r->status, $r->body );
		$this->assertSame( 401, $data['responses'][0]['status'] ?? null, $r->body );
	}

	public function test_odd_paths_are_normalised(): void {
		foreach ( array( '/wp-json/blocked-ns/v1/x', '/wp-json//Blocked-NS/v1/x', '/wp-json/BLOCKED-NS/v1/x/', '/wp-json/blocked-ns/v1/' ) as $path ) {
			$status = $this->get( $path )->status;
			$this->assertNotSame( 200, $status, $path );
			$this->assertContains( $status, array( 401, 404 ), $path );
		}
		$this->assertSame( 401, $this->get( '/wp-json/Blocked-NS/v1/x' )->status );
		$this->set_modules( array() );
		$this->assertSame( 200, $this->get( '/wp-json/Blocked-NS/v1/x' )->status, 'WordPress matches routes in any case' );
	}
}

