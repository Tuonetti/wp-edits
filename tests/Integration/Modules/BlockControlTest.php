<?php
declare(strict_types=1);

namespace Tuonetti\WPEdits\Tests\Modules;

use Tuonetti\WPEdits\Tests\TestCase;

final class BlockControlTest extends TestCase {

	private const ID = 'block_control';

	/**
	 * @param array<string, mixed> $settings Settings.
	 */
	private function on( array $settings = array() ): void {
		foreach ( array( 'allowed_block_types_all', 'use_block_editor_for_post_type', 'use_widgets_block_editor', 'enqueue_block_editor_assets' ) as $hook ) {
			remove_all_filters( $hook );
		}
		wp_dequeue_script( 'wpe-tuo-hide-blocks' );
		$this->set_modules( array( self::ID ), array( self::ID => $settings ) );
		$this->boot( self::ID );
	}

	public function test_hidden_blocks_not_allowed(): void {
		$context = new \WP_Block_Editor_Context();
		$this->on();
		$this->assertTrue( apply_filters( 'allowed_block_types_all', true, $context ) );
		do_action( 'enqueue_block_editor_assets' );
		$this->assertFalse( wp_script_is( 'wpe-tuo-hide-blocks', 'enqueued' ), 'Nothing hidden: no script' );

		$this->on( array( 'hidden_blocks' => array( 'core/verse', 'acme/slider' ) ) );
		$this->assertSame( array( 'core/paragraph' ), apply_filters( 'allowed_block_types_all', array( 'core/paragraph', 'core/verse' ), $context ) );
		$this->assertTrue( apply_filters( 'allowed_block_types_all', true, $context ), 'Blocks only the browser knows stay allowed' );
		$this->assertFalse( apply_filters( 'allowed_block_types_all', false, $context ) );

		do_action( 'enqueue_block_editor_assets' );
		$this->assertTrue( wp_script_is( 'wpe-tuo-hide-blocks', 'enqueued' ) );
		$inline = implode( "\n", (array) wp_scripts()->get_data( 'wpe-tuo-hide-blocks', 'before' ) );
		$this->assertStringContainsString( '"core\/verse"', $inline );
		$this->assertStringContainsString( '"acme\/slider"', $inline );
	}

	public function test_classic_editor_per_type(): void {
		$this->on( array( 'classic_editor' => array( 'page' ) ) );
		$this->assertFalse( apply_filters( 'use_block_editor_for_post_type', true, 'page' ) );
		$this->assertTrue( apply_filters( 'use_block_editor_for_post_type', true, 'post' ) );
		$this->assertFalse( apply_filters( 'use_block_editor_for_post_type', false, 'post' ), 'Never turns the block editor on' );
	}

	public function test_classic_widgets(): void {
		$this->on();
		$this->assertTrue( apply_filters( 'use_widgets_block_editor', true ) );
		$this->on( array( 'classic_widgets' => true ) );
		$this->assertFalse( apply_filters( 'use_widgets_block_editor', true ) );
	}
}
