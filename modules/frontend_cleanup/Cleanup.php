<?php
/**
 * Callbacks of the front-end cleanup module.
 *
 * @package WP_Edits_By_Tuonetti
 */

declare(strict_types=1);

namespace Tuonetti\WPEdits\Modules\FrontendCleanup;

/**
 * Named callbacks, so each can be unhooked and tested on its own.
 */
final class Cleanup {

	/** Block library handles removed in "remove" mode. */
	private const BLOCK_LIBRARY = array( 'wp-block-library', 'wp-block-library-theme', 'wc-blocks-style' );

	/** @var array{callbacks: list<array{hook: string, callback: string|array{string, string}, priority: int}>, filters: list<string>}|null */
	private static ?array $generators = null;

	/**
	 * Generator printers and filters to remove.
	 *
	 * @return array{callbacks: list<array{hook: string, callback: string|array{string, string}, priority: int}>, filters: list<string>}
	 */
	public static function generators(): array {
		if ( null === self::$generators ) {
			self::$generators = require __DIR__ . '/generators.php';
		}
		return self::$generators;
	}

	/**
	 * Unhook WordPress's own emoji output on the front end, in embeds, feeds and email.
	 */
	public static function remove_emojis(): void {
		remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
		remove_action( 'embed_head', 'print_emoji_detection_script' );
		remove_action( 'wp_enqueue_scripts', 'wp_enqueue_emoji_styles' );
		remove_action( 'enqueue_embed_scripts', 'wp_enqueue_emoji_styles' );
		remove_action( 'wp_print_styles', 'print_emoji_styles' );
		remove_filter( 'the_content_feed', 'wp_staticize_emoji' );
		remove_filter( 'comment_text_rss', 'wp_staticize_emoji' );
		remove_filter( 'wp_mail', 'wp_staticize_emoji_for_email' );
	}

	/**
	 * wp-admin adds its emoji hooks after plugins load, so they are removed on admin_init.
	 */
	public static function remove_admin_emojis(): void {
		remove_action( 'admin_print_scripts', 'print_emoji_detection_script' );
		remove_action( 'admin_enqueue_scripts', 'wp_enqueue_emoji_styles' );
		remove_action( 'admin_print_styles', 'print_emoji_styles' );
	}

	/**
	 * @param mixed $plugins TinyMCE plugin names.
	 * @return mixed
	 */
	public static function without_tinymce_emoji( mixed $plugins ): mixed {
		return is_array( $plugins ) ? array_values( array_diff( $plugins, array( 'wpemoji' ) ) ) : $plugins;
	}

	/**
	 * @param mixed  $urls          Resource hint URLs.
	 * @param string $relation_type Hint type.
	 * @return mixed
	 */
	public static function without_emoji_hint( mixed $urls, string $relation_type = '' ): mixed {
		if ( 'dns-prefetch' !== $relation_type || ! is_array( $urls ) ) {
			return $urls;
		}
		return array_values(
			array_filter(
				$urls,
				static fn( $url ): bool => ! is_string( $url ) || ! str_contains( $url, 's.w.org/images/core/emoji' )
			)
		);
	}

	/**
	 * The embed script may be enqueued while content renders, so this also runs in the footer.
	 */
	public static function dequeue_embed(): void {
		wp_dequeue_script( 'wp-embed' );
	}

	/**
	 * Take known plugins' generator printers out of the head.
	 */
	public static function remove_plugin_generators(): void {
		self::remove_callbacks( self::generators()['callbacks'] );
	}

	/**
	 * Unhook callbacks by function name, or by class and method whatever object holds them.
	 *
	 * @param list<array{hook: string, callback: string|array{string, string}, priority: int}> $callbacks Callbacks.
	 */
	public static function remove_callbacks( array $callbacks ): void {
		foreach ( $callbacks as $entry ) {
			$hook     = $entry['hook'];
			$priority = $entry['priority'];
			if ( is_string( $entry['callback'] ) ) {
				remove_action( $hook, $entry['callback'], $priority );
				continue;
			}
			[ $class, $method ] = $entry['callback'];
			$wp_hook            = $GLOBALS['wp_filter'][ $hook ] ?? null;
			if ( ! $wp_hook instanceof \WP_Hook || empty( $wp_hook->callbacks[ $priority ] ) ) {
				continue;
			}
			foreach ( $wp_hook->callbacks[ $priority ] as $callback ) {
				$fn = $callback['function'];
				if ( is_array( $fn ) && $method === $fn[1] && ( ( is_object( $fn[0] ) && $fn[0] instanceof $class ) || ( is_string( $fn[0] ) && 0 === strcasecmp( ltrim( $fn[0], '\\' ), $class ) ) ) ) {
					remove_action( $hook, $fn, $priority );
				}
			}
		}
	}

	/**
	 * Drop jQuery Migrate from jQuery's dependencies, outside wp-admin.
	 *
	 * @param \WP_Scripts $scripts Script registry.
	 */
	public static function without_jquery_migrate( \WP_Scripts $scripts ): void {
		if ( is_admin() || ! isset( $scripts->registered['jquery'] ) ) {
			return;
		}
		$jquery       = $scripts->registered['jquery'];
		$jquery->deps = array_values( array_diff( $jquery->deps, array( 'jquery-migrate' ) ) );
	}

	/**
	 * Visitors do not need the admin icon font. A style that depends on it still loads it.
	 */
	public static function dequeue_dashicons(): void {
		if ( ! is_user_logged_in() ) {
			wp_dequeue_style( 'dashicons' );
		}
	}

	/**
	 * No block library styles at all, for page-builder sites.
	 */
	public static function dequeue_block_library(): void {
		foreach ( self::BLOCK_LIBRARY as $handle ) {
			wp_dequeue_style( $handle );
		}
	}

	/**
	 * Drop pings to this site's own posts.
	 *
	 * @param array<int|string, string> $links Links to ping, by reference.
	 */
	public static function skip_self_pings( array &$links ): void {
		$home  = home_url();
		$links = array_values( array_filter( $links, static fn( $link ): bool => ! str_starts_with( (string) $link, $home ) ) );
	}
}
