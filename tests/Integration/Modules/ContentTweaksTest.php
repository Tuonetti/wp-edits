<?php
declare(strict_types=1);

namespace Tuonetti\WPEdits\Tests\Modules;

use Tuonetti\WPEdits\Modules\ContentTweaks\Tweaks;
use Tuonetti\WPEdits\Tests\TestCase;

final class ContentTweaksTest extends TestCase {

	private const ID = 'content_tweaks';

	private const HOOKS = array( 'excerpt_length', 'excerpt_more', 'pre_option_wp_attachment_pages_enabled', 'block_editor_settings_all', 'should_load_remote_block_patterns' );

	public function tear_down(): void {
		foreach ( array( 'year', 'site_name', 'copyright' ) as $tag ) {
			remove_shortcode( $tag );
		}
		parent::tear_down();
	}

	/**
	 * @param array<string, mixed> $settings Settings.
	 */
	private function on( array $settings = array() ): void {
		// A fresh boot in the same test replaces the last one, as a new request would.
		foreach ( self::HOOKS as $hook ) {
			remove_all_filters( $hook );
		}
		$this->set_modules( array( self::ID ), array( self::ID => $settings ) );
		$this->boot( self::ID );
	}

	public function test_excerpt_length_and_read_more(): void {
		$post = self::factory()->post->create( array( 'post_content' => implode( ' ', array_fill( 0, 30, 'sana' ) ) ) );
		$this->on(
			array(
				'excerpt_length' => 10,
				'read_more'      => 'Lue <lisää>',
			)
		);
		$this->assertSame( 10, apply_filters( 'excerpt_length', 55 ) );

		$this->go_to( get_permalink( $post ) );
		the_post();
		$excerpt = wp_trim_excerpt( '', $post );
		$this->assertSame( 10, substr_count( $excerpt, 'sana' ) );
		$this->assertStringContainsString( 'Lue &lt;lisää&gt;</a>', $excerpt, 'The text is escaped' );
		$this->assertStringContainsString( 'href="' . get_permalink( $post ) . '"', $excerpt );
	}

	public function test_zero_keeps_core_defaults(): void {
		$this->assertTrue( (bool) has_action( 'enqueue_block_editor_assets', 'wp_enqueue_editor_block_directory_assets' ), 'Core default' );
		update_option( 'wp_attachment_pages_enabled', '1' );
		$this->on();
		$this->assertSame( 55, apply_filters( 'excerpt_length', 55 ) );
		$this->assertSame( ' [&hellip;]', apply_filters( 'excerpt_more', ' [&hellip;]' ) );
		$this->assertFalse( shortcode_exists( 'year' ) );
		$this->assertSame( '1', get_option( 'wp_attachment_pages_enabled' ) );
		$this->assertTrue( apply_filters( 'should_load_remote_block_patterns', true ) );
		$this->assertTrue( (bool) has_action( 'enqueue_block_editor_assets', 'wp_enqueue_editor_block_directory_assets' ) );
	}

	public function test_shortcodes(): void {
		$june_2026 = 1780300800; // 2026-06-01 08:00 UTC.
		$this->assertSame( '© 2019–2026 Test Blog', Tweaks::copyright( 2019, $june_2026 ) );
		$this->assertSame( '© 2026 Test Blog', Tweaks::copyright( 0, $june_2026 ) );
		$this->assertSame( '© 2026 Test Blog', Tweaks::copyright( 2026, $june_2026 ) );
		$this->assertSame( '© 2026 Test Blog', Tweaks::copyright( 2030, $june_2026 ), 'A start year in the future is ignored' );

		add_shortcode(
			'site_name',
			static function () {
				return 'theirs';
			}
		);
		$this->on(
			array(
				'shortcodes'     => true,
				'copyright_from' => 2019,
			)
		);
		$this->assertSame( wp_date( 'Y' ), do_shortcode( '[year]' ) );
		$this->assertSame( Tweaks::copyright( 2019, time() ), do_shortcode( '[copyright]' ) );
		$this->assertSame( 'theirs', do_shortcode( '[site_name]' ), 'Another plugin\'s shortcode keeps working' );
		remove_shortcode( 'site_name' );
		update_option( 'blogname', 'Me & You' );
		$this->assertSame( '© 2026 Me &amp; You', Tweaks::copyright( 0, $june_2026 ) );
	}

	public function test_attachment_pages_off_and_seopress_skip(): void {
		update_option( 'wp_attachment_pages_enabled', '1' );
		$this->on( array( 'no_attachment_pages' => true ) );
		$this->assertSame( '0', get_option( 'wp_attachment_pages_enabled' ) );

		add_filter( 'pre_option_active_plugins', static fn() => array( 'wp-seopress/seopress.php' ), 20 );
		update_option( 'seopress_advanced_option_name', array( 'seopress_advanced_advanced_attachments' => '1' ) );
		$this->on( array( 'no_attachment_pages' => true ) );
		$this->assertSame( '1', get_option( 'wp_attachment_pages_enabled' ), 'SEOPress redirects them already' );
		$this->assertStringContainsString( 'SEOPress', implode( "\n", Tweaks::info() ) );

		update_option( 'seopress_advanced_option_name', array( 'seopress_advanced_advanced_attachments' => '' ) );
		$this->on( array( 'no_attachment_pages' => true ) );
		$this->assertSame( '0', get_option( 'wp_attachment_pages_enabled' ), 'SEOPress present but not redirecting' );
	}

	public function test_editor_extras_off(): void {
		$this->on( array( 'no_editor_extras' => true ) );
		$settings = apply_filters( 'block_editor_settings_all', array( 'enableOpenverseMediaCategory' => true ), new \WP_Block_Editor_Context() );
		$this->assertFalse( $settings['enableOpenverseMediaCategory'] );
		$this->assertFalse( apply_filters( 'should_load_remote_block_patterns', true ) );
		$this->assertFalse( has_action( 'enqueue_block_editor_assets', 'wp_enqueue_editor_block_directory_assets' ) );
	}
}
