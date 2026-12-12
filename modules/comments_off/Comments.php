<?php
/**
 * Hides comments everywhere without deleting them.
 *
 * @package WP_Edits_By_Tuonetti
 */

declare(strict_types=1);

namespace Tuonetti\WPEdits\Modules\CommentsOff;

/**
 * Callbacks for the Comments off module.
 */
final class Comments {

	/** Admin screens that only manage comments. */
	private const SCREENS = array( 'edit-comments.php', 'comment.php' );

	/** Blocks that show comments or link to them. */
	private const BLOCK_PREFIXES = array( 'core/comment', 'core/post-comments', 'core/latest-comments' );

	/**
	 * Refuse a comment sent straight to wp-comments-post.php. WordPress
	 * already refuses closed posts; this also covers a post that something
	 * else opened again.
	 */
	public static function refuse(): void {
		wp_die( esc_html__( 'Comments are turned off on this site.', 'wpe-tuo' ), '', array( 'response' => 403 ) );
	}

	/**
	 * Comment and trackback support off for every post type, which hides
	 * the discussion boxes and comment columns.
	 */
	public static function remove_support(): void {
		foreach ( get_post_types() as $type ) {
			remove_post_type_support( $type, 'comments' );
			remove_post_type_support( $type, 'trackbacks' );
		}
	}

	/**
	 * Comment blocks render nothing.
	 *
	 * @param mixed $content Block HTML.
	 * @param mixed $block   Parsed block.
	 * @return mixed
	 */
	public static function render_block( mixed $content, mixed $block = array() ): mixed {
		$name = is_array( $block ) && is_string( $block['blockName'] ?? null ) ? $block['blockName'] : '';
		foreach ( self::BLOCK_PREFIXES as $prefix ) {
			if ( str_starts_with( $name, $prefix ) ) {
				return '';
			}
		}
		return $content;
	}

	/**
	 * The Recent Comments widget goes.
	 */
	public static function widgets(): void {
		unregister_widget( 'WP_Widget_Recent_Comments' );
	}

	/**
	 * Only WordPress's own comment routes go; other plugins' routes that
	 * happen to contain "comments" stay.
	 *
	 * @param mixed $endpoints Routes.
	 * @return mixed
	 */
	public static function rest_endpoints( mixed $endpoints ): mixed {
		if ( ! is_array( $endpoints ) ) {
			return $endpoints;
		}
		foreach ( array_keys( $endpoints ) as $route ) {
			if ( '/wp/v2/comments' === $route || str_starts_with( (string) $route, '/wp/v2/comments/' ) ) {
				unset( $endpoints[ $route ] );
			}
		}
		return $endpoints;
	}

	/**
	 * Comment feeds answer 404.
	 */
	public static function template_redirect(): void {
		if ( is_comment_feed() ) {
			wp_die( esc_html__( 'Comments are turned off on this site.', 'wpe-tuo' ), '', array( 'response' => 404 ) );
		}
	}

	/**
	 * The comment reply script is not loaded.
	 */
	public static function dequeue(): void {
		wp_dequeue_script( 'comment-reply' );
	}

	/**
	 * The comments item leaves the admin bar.
	 *
	 * @param \WP_Admin_Bar $bar Admin bar.
	 */
	public static function admin_bar( \WP_Admin_Bar $bar ): void {
		$bar->remove_node( 'comments' );
	}

	/**
	 * The comment screens send people to the dashboard.
	 */
	public static function admin_redirect(): void {
		global $pagenow;
		if ( in_array( $pagenow, self::SCREENS, true ) ) {
			wp_safe_redirect( admin_url() );
			exit;
		}
	}

	/**
	 * The Comments menu goes.
	 */
	public static function menu(): void {
		remove_menu_page( 'edit-comments.php' );
	}

	/**
	 * On the dashboard, At a Glance and Activity show no comments.
	 */
	public static function dashboard(): void {
		add_filter( 'wp_count_comments', array( self::class, 'zero_counts' ) );
		add_filter( 'comments_pre_query', array( self::class, 'no_comments' ), 10, 2 );
	}

	/**
	 * @return object Comment counts, all zero.
	 */
	public static function zero_counts(): object {
		return (object) array_fill_keys( array( 'approved', 'moderated', 'spam', 'trash', 'post-trashed', 'total_comments', 'all' ), 0 );
	}

	/**
	 * @param mixed             $data  Comments found so far.
	 * @param \WP_Comment_Query $query The query.
	 * @return array<mixed>|int
	 */
	public static function no_comments( mixed $data, \WP_Comment_Query $query ): array|int {
		unset( $data );
		return empty( $query->query_vars['count'] ) ? array() : 0;
	}
}
