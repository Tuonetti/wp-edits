<?php
declare(strict_types=1);

namespace Tuonetti\WPEdits\Tests\Modules;

use Tuonetti\WPEdits\Admin\Fields;
use Tuonetti\WPEdits\ModuleIndex;
use Tuonetti\WPEdits\Modules\GoogleFonts\GoogleFonts;
use Tuonetti\WPEdits\Settings;
use Tuonetti\WPEdits\Tests\TestCase;

final class GoogleFontsTest extends TestCase {

	private const ID = 'google_fonts';

	public function set_up(): void {
		parent::set_up();
		add_filter( 'pre_option_active_plugins', static fn() => array( 'kadence-blocks/kadence-blocks.php' ), 20 );
		$this->set_modules( array( self::ID ) );
		$this->boot( self::ID );
	}

	public function tear_down(): void {
		$GLOBALS['wp_styles'] = null;
		parent::tear_down();
	}

	private function enqueue_fonts(): void {
		wp_enqueue_style( 'kadence-blocks-google-fonts', 'https://fonts.googleapis.com/css2?family=Roboto', array(), null ); // phpcs:ignore
		wp_enqueue_style( get_stylesheet() . '-fonts', '//fonts.googleapis.com/css?family=Lato', array(), null ); // phpcs:ignore
		wp_enqueue_style( 'mystery-font', 'https://fonts.gstatic.com/s/x.woff2', array(), null ); // phpcs:ignore
		wp_enqueue_style( 'local-style', home_url( '/wp-content/themes/x/style.css' ), array(), '1' );
	}

	public function test_google_fonts_removed_and_owner_recorded(): void {
		$this->enqueue_fonts();
		$this->assertNotFalse( has_action( 'wp_enqueue_scripts', array( GoogleFonts::class, 'dequeue' ) ) );
		$this->assertNotFalse( has_action( 'wp_print_styles', array( GoogleFonts::class, 'dequeue' ) ) );
		GoogleFonts::dequeue();
		foreach ( array( 'kadence-blocks-google-fonts', get_stylesheet() . '-fonts', 'mystery-font' ) as $handle ) {
			$this->assertFalse( wp_style_is( $handle, 'enqueued' ), $handle );
		}
		$this->assertTrue( wp_style_is( 'local-style', 'enqueued' ) );

		$seen = get_option( 'wpe_tuo_gfonts_seen' );
		$this->assertSame(
			array(
				'kadence-blocks-google-fonts' => 'plugin:kadence-blocks',
				get_stylesheet() . '-fonts'   => 'theme:' . get_stylesheet(),
				'mystery-font'                => '',
			),
			$seen['handles']
		);
		$this->assertArrayNotHasKey( 'wpe_tuo_gfonts_seen', wp_load_alloptions(), 'Not autoloaded' );

		$lines = implode( "\n", GoogleFonts::info() );
		$this->assertStringContainsString( 'kadence-blocks-google-fonts', $lines );
		$this->assertStringContainsString( 'kadence-blocks-google-fonts, added by the plugin in kadence-blocks', $lines, 'Not installed here, so named by folder' );
		$this->assertStringContainsString( 'mystery-font, added by an unknown plugin or theme', $lines );
	}

	public function test_record_written_at_most_once_a_day(): void {
		$this->enqueue_fonts();
		GoogleFonts::dequeue();
		$first = get_option( 'wpe_tuo_gfonts_seen' );
		wp_enqueue_style( 'later-font', 'https://fonts.googleapis.com/css?family=Open+Sans', array(), null ); // phpcs:ignore
		GoogleFonts::dequeue();
		$this->assertSame( $first, get_option( 'wpe_tuo_gfonts_seen' ) );
		$this->assertFalse( wp_style_is( 'later-font', 'enqueued' ), 'Still removed' );

		update_option( 'wpe_tuo_gfonts_seen', array( 'time' => time() - 2 * DAY_IN_SECONDS ) + $first, false );
		wp_enqueue_style( 'later-font', 'https://fonts.googleapis.com/css?family=Open+Sans', array(), null ); // phpcs:ignore
		GoogleFonts::dequeue();
		$this->assertArrayHasKey( 'later-font', get_option( 'wpe_tuo_gfonts_seen' )['handles'] );
	}

	public function test_resource_hints_dropped(): void {
		$hints = apply_filters(
			'wp_resource_hints',
			array(
				'https://fonts.gstatic.com',
				array(
					'href'        => 'https://fonts.googleapis.com',
					'crossorigin' => 'anonymous',
				),
				'https://cdn.example.com',
			),
			'preconnect'
		);
		$this->assertSame( array( 'https://cdn.example.com' ), array_values( $hints ) );
	}

	public function test_card_points_to_builders_own_setting(): void {
		$catalog = Settings::catalogue( self::ID );
		ob_start();
		Fields::card( self::ID, ModuleIndex::get( self::ID ), $catalog, true, array() );
		$html = (string) ob_get_clean();
		$this->assertStringContainsString( 'Kadence Blocks can load Google Fonts', $html );
	}
}
