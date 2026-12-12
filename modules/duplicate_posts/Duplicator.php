<?php
/**
 * Duplicate posts: who may copy what, and the copy itself.
 *
 * @package WP_Edits_By_Tuonetti
 */

declare(strict_types=1);

namespace Tuonetti\WPEdits\Modules\DuplicatePosts;

use Tuonetti\WPEdits\Options;

/**
 * Copies a post as a draft owned by the user who asked.
 */
final class Duplicator {

	/** admin-post action, also the bulk action key. */
	public const ACTION = 'wpe_tuo_duplicate';

	/** Types never copied, even when they have an admin screen. */
	public const INTERNAL = array( 'attachment', 'revision', 'nav_menu_item', 'customize_changeset', 'oembed_cache', 'user_request', 'wp_global_styles', 'wp_font_family', 'wp_font_face', 'wp_navigation', 'wp_template', 'wp_template_part' );

	/** Meta that belongs to the original only: editing locks, old slugs, trash state, preview links. */
	private const SKIP_META = array( '_edit_lock', '_edit_last', '_wp_old_slug', '_wp_old_date', '_wpe_tuo_preview', '_wp_trash_meta_status', '_wp_trash_meta_time', '_wp_desired_post_slug' );

	/**
	 * Post types the module offers copying for.
	 *
	 * @return list<string>
	 */
	public static function types(): array {
		$listed = array_map( 'strval', (array) ( Options::settings( 'duplicate_posts' )['post_types'] ?? array() ) );
		$ui     = array_values( array_diff( get_post_types( array( 'show_ui' => true ) ), self::INTERNAL ) );
		return array() === $listed ? $ui : array_values( array_intersect( $listed, $ui ) );
	}

	/**
	 * Whether a user may copy a post: its type is offered, and the user may edit
	 * the original (covers private posts and others' drafts) and create posts of its type.
	 *
	 * @param int $post_id Post to copy.
	 * @param int $user_id User.
	 */
	public static function can( int $post_id, int $user_id ): bool {
		$post = get_post( $post_id );
		if ( ! $post instanceof \WP_Post || ! in_array( $post->post_type, self::types(), true ) ) {
			return false;
		}
		$type = get_post_type_object( $post->post_type );
		if ( ! $type instanceof \WP_Post_Type ) {
			return false;
		}
		return user_can( $user_id, 'edit_post', $post->ID ) && user_can( $user_id, (string) $type->cap->create_posts );
	}

	/**
	 * Copy a post as a draft owned by the user.
	 *
	 * @param int $post_id Post to copy.
	 * @param int $user_id User who asked.
	 * @return int|\WP_Error New post ID.
	 */
	public static function copy( int $post_id, int $user_id ): int|\WP_Error {
		if ( ! self::can( $post_id, $user_id ) ) {
			return new \WP_Error( 'wpe_tuo_duplicate_forbidden', __( 'You are not allowed to copy this.', 'wpe-tuo' ), array( 'status' => 403 ) );
		}
		$post = get_post( $post_id );
		if ( ! $post instanceof \WP_Post ) {
			return new \WP_Error( 'wpe_tuo_duplicate_missing', __( 'The original was not found.', 'wpe-tuo' ), array( 'status' => 404 ) );
		}
		// wp_insert_post() unslashes its input; slashing first keeps backslashes in block markup and builder data.
		$new_id = wp_insert_post(
			array(
				/* translators: %s: title of the original. */
				'post_title'     => addslashes( sprintf( __( '%s (copy)', 'wpe-tuo' ), $post->post_title ) ),
				'post_content'   => addslashes( $post->post_content ),
				'post_excerpt'   => addslashes( $post->post_excerpt ),
				'post_status'    => 'draft',
				'post_type'      => $post->post_type,
				'post_author'    => $user_id,
				'post_parent'    => $post->post_parent,
				'post_password'  => addslashes( $post->post_password ),
				'menu_order'     => $post->menu_order,
				'comment_status' => $post->comment_status,
				'ping_status'    => $post->ping_status,
			),
			true
		);
		if ( is_wp_error( $new_id ) ) {
			return $new_id;
		}
		$new_id = (int) $new_id;
		foreach ( get_object_taxonomies( $post->post_type ) as $taxonomy ) {
			$terms = wp_get_object_terms( $post->ID, $taxonomy, array( 'fields' => 'ids' ) );
			if ( is_array( $terms ) && array() !== $terms ) {
				wp_set_object_terms( $new_id, array_map( 'intval', $terms ), $taxonomy );
			}
		}
		foreach ( (array) get_post_meta( $post->ID ) as $key => $values ) {
			if ( in_array( $key, self::SKIP_META, true ) ) {
				continue;
			}
			foreach ( (array) $values as $value ) {
				// add_post_meta() unslashes strings at any depth, inside objects too.
				$value = map_deep( maybe_unserialize( $value ), static fn( $item ) => is_string( $item ) ? addslashes( $item ) : $item );
				add_post_meta( $new_id, (string) $key, $value );
			}
		}
		return $new_id;
	}

	/**
	 * The link for one post.
	 *
	 * @param int $post_id Post.
	 */
	public static function url( int $post_id ): string {
		return wp_nonce_url( admin_url( 'admin-post.php?action=' . self::ACTION . '&post=' . $post_id ), self::ACTION . '_' . $post_id );
	}

	/**
	 * post_row_actions and page_row_actions.
	 *
	 * @param mixed $actions Row actions.
	 * @param mixed $post    Post in the row.
	 * @return mixed
	 */
	public static function row_action( $actions, $post ) {
		if ( is_array( $actions ) && $post instanceof \WP_Post && self::can( $post->ID, get_current_user_id() ) ) {
			$actions[ self::ACTION ] = sprintf(
				'<a href="%1$s" aria-label="%2$s">%3$s</a>',
				esc_url( self::url( $post->ID ) ),
				/* translators: %s: post title. */
				esc_attr( sprintf( __( 'Duplicate "%s"', 'wpe-tuo' ), get_the_title( $post ) ) ),
				esc_html__( 'Duplicate', 'wpe-tuo' )
			);
		}
		return $actions;
	}

	/**
	 * admin_bar_menu: Duplicate on the edit screen.
	 *
	 * @param \WP_Admin_Bar $bar Admin bar.
	 */
	public static function admin_bar( \WP_Admin_Bar $bar ): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$post   = get_post();
		if ( ! $screen instanceof \WP_Screen || 'post' !== $screen->base || ! $post instanceof \WP_Post || 'auto-draft' === $post->post_status || ! self::can( $post->ID, get_current_user_id() ) ) {
			return;
		}
		$bar->add_node(
			array(
				'id'    => 'wpe-tuo-duplicate',
				'title' => esc_html__( 'Duplicate', 'wpe-tuo' ),
				'href'  => self::url( $post->ID ),
			)
		);
	}

	/**
	 * admin-post wpe_tuo_duplicate: copy one post, then open the copy.
	 */
	public static function handle(): void {
		$post_id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0;
		check_admin_referer( self::ACTION . '_' . $post_id );
		$new_id = self::copy( $post_id, get_current_user_id() );
		if ( is_wp_error( $new_id ) ) {
			wp_die( esc_html( $new_id->get_error_message() ), '', array( 'response' => 403 ) );
		}
		wp_safe_redirect( (string) get_edit_post_link( $new_id, 'raw' ) );
		exit;
	}

	/**
	 * admin_init: the bulk action on each offered type's list.
	 */
	public static function register_bulk(): void {
		foreach ( self::types() as $type ) {
			add_filter( "bulk_actions-edit-{$type}", array( self::class, 'bulk_action' ) );
			add_filter( "handle_bulk_actions-edit-{$type}", array( self::class, 'handle_bulk' ), 10, 3 );
		}
	}

	/**
	 * @param mixed $actions Bulk actions.
	 * @return mixed
	 */
	public static function bulk_action( $actions ) {
		if ( is_array( $actions ) ) {
			$actions[ self::ACTION ] = __( 'Duplicate', 'wpe-tuo' );
		}
		return $actions;
	}

	/**
	 * Copy the chosen posts. Core has checked the list's nonce (bulk-posts); each post is checked here.
	 *
	 * @param mixed $sendback Where to go afterwards.
	 * @param mixed $action   Chosen action.
	 * @param mixed $post_ids Chosen posts.
	 * @return mixed
	 */
	public static function handle_bulk( $sendback, $action, $post_ids ) {
		if ( self::ACTION !== $action ) {
			return $sendback;
		}
		$done = 0;
		foreach ( (array) $post_ids as $post_id ) {
			if ( is_int( self::copy( absint( $post_id ), get_current_user_id() ) ) ) {
				++$done;
			}
		}
		return add_query_arg( 'wpe_tuo_duplicated', $done, (string) $sendback );
	}

	/**
	 * admin_notices: how many copies a bulk action made.
	 */
	public static function notice(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only a number to show.
		if ( ! isset( $_GET['wpe_tuo_duplicated'] ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only a number to show.
		$count = absint( $_GET['wpe_tuo_duplicated'] );
		printf(
			'<div class="notice notice-success is-dismissible"><p>%s</p></div>',
			/* translators: %d: number of copies. */
			esc_html( sprintf( _n( '%d copy created as a draft.', '%d copies created as drafts.', $count, 'wpe-tuo' ), $count ) )
		);
	}
}
