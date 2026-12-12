<?php
declare(strict_types=1);

namespace Tuonetti\WPEdits\Tests\Modules;

use Tuonetti\WPEdits\Tests\FakeAvifEditor;
use Tuonetti\WPEdits\Tests\TestCase;

final class ImageSettingsTest extends TestCase {

	private const ID = 'image_settings';

	public function set_up(): void {
		parent::set_up();
		require_once ABSPATH . WPINC . '/class-wp-image-editor.php';
	}

	/**
	 * @param array<string, mixed> $settings Settings.
	 */
	private function on( array $settings = array() ): void {
		// A fresh boot in the same test replaces the last one, as a new request would.
		foreach ( array( 'big_image_size_threshold', 'wp_editor_set_quality', 'image_editor_output_format', 'intermediate_image_sizes_advanced' ) as $hook ) {
			remove_all_filters( $hook );
		}
		$this->set_modules( array( self::ID ), array( self::ID => $settings ) );
		$this->boot( self::ID );
	}

	/** The big-image limit WordPress would use for a starting value. */
	private function threshold( int $start ): mixed {
		return apply_filters( 'big_image_size_threshold', $start, array( 6000, 4000 ), '/tmp/x.jpg', 0 );
	}

	/** @param list<string> $editors Image editor classes the server offers. */
	private function editors( array $editors ): void {
		add_filter(
			'wp_image_editors',
			static function () use ( $editors ) {
				return $editors;
			}
		);
	}

	public function test_big_image_modes(): void {
		$this->on();
		$this->assertSame( 1234, $this->threshold( 1234 ), 'default leaves WordPress alone' );

		$this->on( array( 'big_image' => 'off' ) );
		$this->assertFalse( $this->threshold( 2560 ) );

		$this->on( array( 'big_image' => '1920' ) );
		$this->assertSame( 1920, $this->threshold( 2560 ) );

		$this->on( array( 'big_image' => '2560' ) );
		$this->assertSame( 2560, $this->threshold( 9999 ) );

		$this->on(
			array(
				'big_image'    => 'custom',
				'big_image_px' => 4000,
			)
		);
		$this->assertSame( 4000, $this->threshold( 2560 ) );
	}

	public function test_quality_zero_keeps_default(): void {
		$this->on();
		$this->assertSame( 82, apply_filters( 'wp_editor_set_quality', 82, 'image/jpeg' ) );
		$this->assertSame( 86, apply_filters( 'wp_editor_set_quality', 86, 'image/webp' ) );

		$this->on( array( 'jpeg_quality' => 70 ) );
		$this->assertSame( 70, apply_filters( 'wp_editor_set_quality', 82, 'image/jpeg' ) );
		$this->assertSame( 86, apply_filters( 'wp_editor_set_quality', 86, 'image/webp' ), 'WebP left alone' );
		$this->assertSame( 82, apply_filters( 'wp_editor_set_quality', 82, 'image/png' ) );

		$this->on( array( 'webp_quality' => 60 ) );
		$this->assertSame( 82, apply_filters( 'wp_editor_set_quality', 82, 'image/jpeg' ) );
		$this->assertSame( 60, apply_filters( 'wp_editor_set_quality', 86, 'image/webp' ) );
	}

	public function test_avif_only_when_supported(): void {
		$this->on( array( 'output' => 'avif' ) );
		$this->editors( array() );
		$this->assertSame( array(), apply_filters( 'image_editor_output_format', array(), '/tmp/x.jpg', 'image/jpeg' ), 'No AVIF support: nothing converted' );
		$normalize = require dirname( __DIR__, 3 ) . '/modules/image_settings/module.php';
		$this->assertWPError( call_user_func( $normalize['normalize'], array( 'output' => 'avif' ) + $this->defaults(), 0, true ) );
		$this->assertIsArray( call_user_func( $normalize['normalize'], array( 'output' => 'avif' ) + $this->defaults(), 0, false ), 'Turned off: anything may be stored' );
		$this->assertIsArray( call_user_func( $normalize['normalize'], $this->defaults(), 0, true ) );

		$this->editors( array( FakeAvifEditor::class ) );
		$formats = apply_filters( 'image_editor_output_format', array( 'image/heic' => 'image/jpeg' ), '/tmp/x.jpg', 'image/jpeg' );
		$this->assertSame( 'image/avif', $formats['image/jpeg'] ?? null );
		$this->assertSame( 'image/avif', $formats['image/png'] ?? null );
		$this->assertSame( 'image/jpeg', $formats['image/heic'] ?? null, 'Other mappings kept' );
		$this->assertArrayNotHasKey( 'image/gif', $formats, 'GIFs may be animated: left alone' );
		$this->assertIsArray( call_user_func( $normalize['normalize'], array( 'output' => 'avif' ) + $this->defaults(), 0, true ) );

		$this->on( array( 'output' => 'webp' ) );
		$this->assertSame( 'image/webp', apply_filters( 'image_editor_output_format', array(), '/tmp/x.png', 'image/png' )['image/png'] ?? null );
	}

	public function test_disabled_sizes_not_generated(): void {
		$this->on( array( 'disabled_sizes' => array( 'medium', 'large' ) ) );
		$id    = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/33772.jpg' );
		$sizes = array_keys( (array) ( wp_get_attachment_metadata( $id )['sizes'] ?? array() ) );
		$this->assertContains( 'thumbnail', $sizes );
		$this->assertNotContains( 'medium', $sizes );
		$this->assertNotContains( 'large', $sizes );
		wp_delete_attachment( $id, true );

		$info = implode( "\n", \Tuonetti\WPEdits\Modules\ImageSettings\Images::info() );
		$this->assertStringContainsString( 'thumbnail (150', $info );
		$this->assertMatchesRegularExpression( '/medium \(300 × 300\), not made/', $info );
	}

	/** @return array<string, mixed> */
	private function defaults(): array {
		return \Tuonetti\WPEdits\ModuleIndex::MODULES[ self::ID ]['defaults'] ?? array();
	}
}
