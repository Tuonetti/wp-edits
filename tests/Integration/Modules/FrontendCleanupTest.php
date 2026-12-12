<?php
declare(strict_types=1);

namespace Tuonetti\WPEdits\Tests\Modules;

use Tuonetti\WPEdits\Modules\FrontendCleanup\Cleanup;
use Tuonetti\WPEdits\Settings;
use Tuonetti\WPEdits\Tests\TestCase;

/**
 * A class shaped like a plugin's generator printer, for the callback list.
 */
final class FakeGeneratorPlugin {
	public function meta_generator_tag(): void {
		echo '<meta name="generator" content="Fake 1.0" />';
	}
}

final class FrontendCleanupTest extends TestCase {

	private const ID = 'frontend_cleanup';

	/** wp_head needles, one per tick that prints into the head. */
	private const NEEDLES = array(
		'rsd'            => 'EditURI',
		'shortlink'      => "rel='shortlink'",
		'rest_link'      => 'https://api.w.org/',
		'feed_links'     => 'application/rss+xml',
		'adjacent_posts' => "rel='prev'",
		'generators'     => 'name="generator"',
	);

	private int $newer = 0;

	public function set_up(): void {
		parent::set_up();
		$older       = self::factory()->post->create( array( 'post_date' => '2026-01-01 10:00:00' ) );
		$this->newer = self::factory()->post->create( array( 'post_date' => '2026-02-01 10:00:00' ) );
		unset( $older );
	}

	public function tear_down(): void {
		$GLOBALS['wp_scripts'] = null;
		$GLOBALS['wp_styles']  = null;
		set_current_screen( 'front' );
		parent::tear_down();
	}

	/**
	 * @param array<string, mixed> $settings Ticks for this test.
	 */
	private function boot_with( array $settings ): void {
		$this->set_modules( array( self::ID ), array( self::ID => $settings ) );
		$this->boot( self::ID );
	}

	/** Core no longer hooks these itself on 7.x; themes and old installs still do. */
	private function add_legacy_head_hooks(): void {
		add_theme_support( 'automatic-feed-links' );
		if ( ! has_action( 'wp_head', 'adjacent_posts_rel_link_wp_head' ) ) {
			add_action( 'wp_head', 'adjacent_posts_rel_link_wp_head', 10, 0 );
		}
	}

	private function head_of_single_post(): string {
		$this->go_to( get_permalink( $this->newer ) );
		ob_start();
		do_action( 'wp_head' );
		return (string) ob_get_clean();
	}

	public function test_each_tick_removes_only_its_output(): void {
		$this->add_legacy_head_hooks();
		$head = $this->head_of_single_post();
		foreach ( self::NEEDLES as $key => $needle ) {
			$this->assertStringContainsString( $needle, $head, "Baseline lacks {$key}" );
		}

		foreach ( self::NEEDLES as $key => $needle ) {
			$this->_restore_hooks();
			$this->_backup_hooks();
			$this->add_legacy_head_hooks();
			$this->boot_with( array( $key => true ) );
			$head = $this->head_of_single_post();
			$this->assertStringNotContainsString( $needle, $head, "{$key} left its tag" );
			foreach ( self::NEEDLES as $other => $other_needle ) {
				if ( $other !== $key ) {
					$this->assertStringContainsString( $other_needle, $head, "{$key} also removed {$other}" );
				}
			}
		}
	}

	public function test_link_headers_go_with_their_tags(): void {
		$this->boot_with( array() );
		$this->assertNotFalse( has_action( 'template_redirect', 'rest_output_link_header' ) );
		$this->assertNotFalse( has_action( 'template_redirect', 'wp_shortlink_header' ) );
		$this->boot_with( array( 'rest_link' => true, 'shortlink' => true ) );
		$this->assertFalse( has_action( 'template_redirect', 'rest_output_link_header' ) );
		$this->assertFalse( has_action( 'template_redirect', 'wp_shortlink_header' ) );
	}

	public function test_wlw_link_removed(): void {
		add_action( 'wp_head', 'wlwmanifest_link' );
		$this->boot_with( array( 'wlw' => true ) );
		$this->assertFalse( has_action( 'wp_head', 'wlwmanifest_link' ) );
	}

	public function test_emojis_removed_everywhere(): void {
		$this->boot_with( array( 'emojis' => true ) );
		$head = $this->head_of_single_post();
		$this->assertStringNotContainsString( 'wpemojiSettings', $head );
		$this->assertStringNotContainsString( 'wp-emoji', $head );
		foreach ( array( 'the_content_feed' => 'wp_staticize_emoji', 'comment_text_rss' => 'wp_staticize_emoji', 'wp_mail' => 'wp_staticize_emoji_for_email', 'wp_enqueue_scripts' => 'wp_enqueue_emoji_styles', 'embed_head' => 'print_emoji_detection_script' ) as $hook => $callback ) {
			$this->assertFalse( has_filter( $hook, $callback ), "{$hook} {$callback}" );
		}
		$this->assertFalse( apply_filters( 'emoji_svg_url', 'https://s.w.org/images/core/emoji/17.0.2/svg/' ) );
		$this->assertSame( array( 'lists' ), array_values( apply_filters( 'tiny_mce_plugins', array( 'wpemoji', 'lists' ) ) ) );
		$this->assertSame( array( 'https://cdn.example.com' ), array_values( apply_filters( 'wp_resource_hints', array( 'https://s.w.org/images/core/emoji/17.0.2/svg/', 'https://cdn.example.com' ), 'dns-prefetch' ) ) );

		// wp-admin adds its own emoji hooks after plugins load; they go on admin_init.
		add_action( 'admin_print_scripts', 'print_emoji_detection_script' );
		add_action( 'admin_enqueue_scripts', 'wp_enqueue_emoji_styles' );
		$this->assertNotFalse( has_action( 'admin_init', array( Cleanup::class, 'remove_admin_emojis' ) ) );
		Cleanup::remove_admin_emojis();
		$this->assertFalse( has_action( 'admin_print_scripts', 'print_emoji_detection_script' ) );
		$this->assertFalse( has_action( 'admin_enqueue_scripts', 'wp_enqueue_emoji_styles' ) );
	}

	public function test_embeds_removed(): void {
		$this->boot_with( array( 'embeds' => true ) );
		$this->assertStringNotContainsString( 'json+oembed', $this->head_of_single_post() );
		$this->assertFalse( has_action( 'wp_head', 'wp_oembed_add_host_js' ) );
		apply_filters( 'embed_oembed_html', '<blockquote class="wp-embedded-content">x</blockquote>', '', array(), 0 );
		$this->assertFalse( wp_script_is( 'wp-embed', 'enqueued' ) );
		wp_enqueue_script( 'wp-embed' );
		$this->assertNotFalse( has_action( 'wp_footer', array( Cleanup::class, 'dequeue_embed' ) ) );
		Cleanup::dequeue_embed();
		$this->assertFalse( wp_script_is( 'wp-embed', 'enqueued' ) );
	}

	public function test_jquery_migrate_only_front(): void {
		$this->boot_with( array( 'jquery_migrate' => true ) );
		$GLOBALS['wp_scripts'] = null;
		$this->assertNotContains( 'jquery-migrate', wp_scripts()->registered['jquery']->deps );

		$this->_restore_hooks();
		$this->_backup_hooks();
		set_current_screen( 'dashboard' );
		$this->boot_with( array( 'jquery_migrate' => true ) );
		$GLOBALS['wp_scripts'] = null;
		$this->assertContains( 'jquery-migrate', wp_scripts()->registered['jquery']->deps );
	}

	public function test_dashicons_only_for_visitors(): void {
		$this->boot_with( array( 'dashicons' => true ) );
		wp_enqueue_style( 'dashicons' );
		do_action( 'wp_enqueue_scripts' );
		$this->assertFalse( wp_style_is( 'dashicons', 'enqueued' ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		wp_enqueue_style( 'dashicons' );
		do_action( 'wp_enqueue_scripts' );
		$this->assertTrue( wp_style_is( 'dashicons', 'enqueued' ) );
	}

	public function test_block_css_modes(): void {
		$filters = count( $GLOBALS['wp_filter']['should_load_separate_core_block_assets']->callbacks ?? array(), COUNT_RECURSIVE );
		$this->boot_with( array( 'block_css' => 'keep' ) );
		$this->assertSame( $filters, count( $GLOBALS['wp_filter']['should_load_separate_core_block_assets']->callbacks ?? array(), COUNT_RECURSIVE ), 'Keep leaves WordPress to decide' );

		$this->boot_with( array( 'block_css' => 'per_block' ) );
		$this->assertTrue( wp_should_load_separate_core_block_assets() );

		$this->_restore_hooks();
		$this->_backup_hooks();
		$this->boot_with( array( 'block_css' => 'remove' ) );
		wp_register_style( 'wc-blocks-style', false, array(), '1' );
		foreach ( array( 'wp-block-library', 'wp-block-library-theme', 'wc-blocks-style' ) as $handle ) {
			wp_enqueue_style( $handle );
		}
		do_action( 'wp_enqueue_scripts' );
		foreach ( array( 'wp-block-library', 'wp-block-library-theme', 'wc-blocks-style' ) as $handle ) {
			$this->assertFalse( wp_style_is( $handle, 'enqueued' ), $handle );
		}
	}

	public function test_global_styles_removed_and_block_theme_flagged(): void {
		$this->boot_with( array( 'global_styles' => true ) );
		$this->assertFalse( has_action( 'wp_enqueue_scripts', 'wp_enqueue_global_styles' ) );
		$this->assertFalse( has_action( 'wp_footer', 'wp_enqueue_global_styles' ) );
		$this->assertFalse( has_action( 'wp_footer', array( 'WP_Duotone', 'output_footer_assets' ) ) );
		$this->assertFalse( has_action( 'wp_enqueue_scripts', array( 'WP_Duotone', 'output_global_styles' ) ) );
		$this->assertFalse( has_filter( 'render_block', array( 'WP_Duotone', 'render_duotone_support' ) ) );
		$help = (string) Settings::catalogue( self::ID )['settings']['global_styles']['help'];
		$this->assertStringContainsString( 'block theme', $help );
	}

	public function test_global_styles_off_takes_block_style_variations_along(): void {
		$this->boot_with( array( 'global_styles' => true ) );
		// What core does while rendering a block with a style variation.
		wp_register_style( 'block-style-variation-styles', false, array( 'wp-block-library', 'global-styles' ) );
		wp_add_inline_style( 'block-style-variation-styles', '.is-style-x{color:red}' );
		do_action( 'wp_enqueue_scripts' );
		$this->assertFalse( wp_style_is( 'block-style-variation-styles', 'enqueued' ), 'It depends on the removed global styles, so WordPress would log a notice on every page.' );
	}

	public function test_self_pingbacks_skipped(): void {
		$this->boot_with( array( 'self_pingbacks' => true ) );
		$links = array( home_url( '/hello/' ), 'https://other.example/post/' );
		$pung  = array();
		do_action_ref_array( 'pre_ping', array( &$links, &$pung, 1 ) );
		$this->assertSame( array( 'https://other.example/post/' ), $links );
	}

	public function test_known_plugin_generators_removed(): void {
		$plugin = new FakeGeneratorPlugin();
		add_action( 'wp_head', array( $plugin, 'meta_generator_tag' ), 20 );
		Cleanup::remove_callbacks(
			array(
				array(
					'hook'     => 'wp_head',
					'callback' => array( FakeGeneratorPlugin::class, 'meta_generator_tag' ),
					'priority' => 20,
				),
			)
		);
		$this->assertFalse( has_action( 'wp_head', array( $plugin, 'meta_generator_tag' ) ) );

		$this->boot_with( array( 'generators' => true ) );
		$this->assertSame( '', apply_filters( 'googlesitekit_generator', '<meta name="generator" content="Site Kit" />' ) );
		$this->assertSame( '', apply_filters( 'the_generator', '<meta name="generator" content="WordPress" />', 'xhtml' ) );

		$list = require WPE_TUO_DIR . 'modules/frontend_cleanup/generators.php';
		$this->assertNotEmpty( $list['callbacks'] );
		foreach ( $list['callbacks'] as $entry ) {
			$this->assertIsString( $entry['hook'] );
			$this->assertIsInt( $entry['priority'] );
			$this->assertTrue( is_string( $entry['callback'] ) || ( is_array( $entry['callback'] ) && 2 === count( $entry['callback'] ) ) );
		}
		$this->assertContains( 'the_generator', $list['filters'] );
	}

	public function test_nothing_ticked_adds_no_hooks(): void {
		$before = count( $GLOBALS['wp_filter'], COUNT_RECURSIVE );
		$this->boot_with( array() );
		$this->assertSame( $before, count( $GLOBALS['wp_filter'], COUNT_RECURSIVE ) );
	}
}
