<?php
declare(strict_types=1);

namespace Tuonetti\WPEdits\Tests\Modules;

use Tuonetti\WPEdits\Modules\FeedsOff\Feeds;
use Tuonetti\WPEdits\Tests\TestCase;

final class FeedsOffTest extends TestCase {

	private const ID = 'feeds_off';

	public function set_up(): void {
		parent::set_up();
		// In a feed, wp_die() answers in XML; route that to the test library's handler too.
		add_filter( 'wp_die_xml_handler', array( $this, 'get_wp_die_handler' ) );
	}

	/**
	 * @param array<string, mixed> $settings Settings.
	 */
	private function boot_with( array $settings ): void {
		$this->set_modules( array( self::ID ), array( self::ID => $settings ) );
		$this->boot( self::ID );
	}

	public function test_feed_urls_404(): void {
		self::factory()->post->create();
		$this->boot_with( array( 'mode' => 'not_found' ) );
		$this->assertNotFalse( has_action( 'template_redirect', array( Feeds::class, 'template_redirect' ) ) );
		foreach ( array( get_feed_link(), get_feed_link( 'comments_rss2' ), get_feed_link( 'atom' ) ) as $url ) {
			$this->go_to( $url );
			$this->assertTrue( is_feed(), $url );
			try {
				Feeds::template_redirect();
				$this->fail( "No 404 for {$url}" );
			} catch ( \WPDieException $e ) {
				$this->assertSame( 404, $e->getCode(), $url );
			}
		}
	}

	public function test_feed_urls_redirect_home(): void {
		$this->boot_with( array( 'mode' => 'redirect' ) );
		$this->go_to( get_feed_link() );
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
		$this->assertSame( home_url( '/' ), $this->redirect_of( array( Feeds::class, 'template_redirect' ) ) );
		$this->assertSame( 301, $status );
	}

	public function test_other_pages_untouched_and_head_links_gone(): void {
		$this->boot_with( array() );
		$this->go_to( home_url( '/' ) );
		Feeds::template_redirect();
		$this->addToAssertionCount( 1 );
		$this->assertFalse( has_action( 'wp_head', 'feed_links' ) );
		$this->assertFalse( has_action( 'wp_head', 'feed_links_extra' ) );
	}
}
