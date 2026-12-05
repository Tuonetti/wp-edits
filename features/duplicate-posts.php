<?php
/**
 * Duplicate posts, pages and custom post types as drafts.
 *
 * @package WP_Edits_By_Tuonetti
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Post types that are never copied, even when they show in the admin.
 *
 * @return string[]
 */
function wpe_tuo_duplicate_excluded_types() {
	return array( 'attachment', 'revision', 'nav_menu_item', 'customize_changeset', 'oembed_cache', 'user_request', 'wp_global_styles', 'wp_font_family', 'wp_font_face' );
}

/**
 * Whether the current user may copy this post.
 *
 * The user must be allowed to edit the original (which also covers private
 * posts and other people's drafts) and to create posts of its type.
 *
 * @param int|WP_Post $post Post to copy.
 * @return bool
 */
function wpe_tuo_can_duplicate( $post ) {
	$post = get_post( $post );
	if ( ! $post || in_array( $post->post_type, wpe_tuo_duplicate_excluded_types(), true ) ) {
		return false;
	}
	$type = get_post_type_object( $post->post_type );
	if ( ! $type || empty( $type->show_ui ) ) {
		return false;
	}
	return current_user_can( 'edit_post', $post->ID ) && current_user_can( $type->cap->create_posts );
}

/**
 * Copy a post as a draft owned by the current user.
 *
 * @param int $post_id Post to copy.
 * @return int|WP_Error New post ID.
 */
function wpe_tuo_do_duplicate_post( $post_id ) {
	$post = get_post( absint( $post_id ) );

	if ( ! $post ) {
		return new WP_Error( 'not_found', __( 'Alkuperäistä julkaisua ei löytynyt.', 'wpe-tuo' ) );
	}
	if ( ! wpe_tuo_can_duplicate( $post ) ) {
		return new WP_Error( 'forbidden', __( 'Sinulla ei ole oikeutta kopioida tätä sisältöä.', 'wpe-tuo' ) );
	}

	// wp_insert_post() expects slashed data; without this, backslashes in
	// block markup and page-builder data would be lost.
	$new_post_id = wp_insert_post(
		wp_slash(
			array(
				'post_title'     => $post->post_title . ' (Kopio)',
				'post_content'   => $post->post_content,
				'post_excerpt'   => $post->post_excerpt,
				'post_status'    => 'draft',
				'post_type'      => $post->post_type,
				'post_author'    => get_current_user_id(),
				'post_parent'    => $post->post_parent,
				'post_password'  => $post->post_password,
				'menu_order'     => $post->menu_order,
				'comment_status' => $post->comment_status,
				'ping_status'    => $post->ping_status,
			)
		),
		true
	);

	if ( is_wp_error( $new_post_id ) ) {
		return $new_post_id;
	}

	// Copy taxonomies
	foreach ( get_object_taxonomies( $post->post_type ) as $taxonomy ) {
		$terms = wp_get_object_terms( $post->ID, $taxonomy, array( 'fields' => 'ids' ) );
		if ( ! is_wp_error( $terms ) && $terms ) {
			wp_set_object_terms( $new_post_id, $terms, $taxonomy );
		}
	}

	// Copy meta, except what belongs to the original only.
	$skip = array( '_edit_lock', '_edit_last', '_wp_old_slug', '_wp_old_date', '_wp_trash_meta_status', '_wp_trash_meta_time', '_wp_desired_post_slug' );
	foreach ( get_post_meta( $post->ID ) as $key => $values ) {
		if ( in_array( $key, $skip, true ) ) {
			continue;
		}
		foreach ( $values as $value ) {
			// add_post_meta() unslashes its value (arrays and objects too), so slash it first.
			$value = map_deep(
				maybe_unserialize( $value ),
				function ( $v ) {
					return is_string( $v ) ? addslashes( $v ) : $v;
				}
			);
			add_post_meta( $new_post_id, $key, $value );
		}
	}

	return $new_post_id;
}

/**
 * "Luo Kopio" link in the post list, only where the user may copy.
 *
 * @param array   $actions Row actions.
 * @param WP_Post $post    Post in the row.
 * @return array
 */
function wpe_tuo_add_duplicate_link( $actions, $post ) {
	if ( ! wpe_tuo_can_duplicate( $post ) ) {
		return $actions;
	}
	$url = wp_nonce_url(
		add_query_arg(
			array(
				'action' => 'wpe_duplicate_post',
				'post'   => $post->ID,
			),
			admin_url( 'admin.php' )
		),
		'wpe_tuo_duplicate_' . $post->ID,
		'duplicate_nonce'
	);
	$actions['duplicate'] = '<a href="' . esc_url( $url ) . '" title="' . esc_attr__( 'Luo kopio tästä sisällöstä', 'wpe-tuo' ) . '">' . esc_html__( 'Luo Kopio', 'wpe-tuo' ) . '</a>';
	return $actions;
}

/**
 * Handle the "Luo Kopio" link.
 */
function wpe_tuo_duplicate_post_action() {
	$post_id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0;
	$nonce   = isset( $_GET['duplicate_nonce'] ) ? sanitize_key( wp_unslash( $_GET['duplicate_nonce'] ) ) : '';

	if ( ! $post_id || ! wp_verify_nonce( $nonce, 'wpe_tuo_duplicate_' . $post_id ) ) {
		wp_die( esc_html__( 'Virheellinen pyyntö.', 'wpe-tuo' ), '', array( 'response' => 403 ) );
	}
	if ( ! wpe_tuo_can_duplicate( $post_id ) ) {
		wp_die( esc_html__( 'Sinulla ei ole oikeutta kopioida tätä sisältöä.', 'wpe-tuo' ), '', array( 'response' => 403 ) );
	}

	$new_id = wpe_tuo_do_duplicate_post( $post_id );
	if ( is_wp_error( $new_id ) ) {
		wp_die( esc_html( $new_id->get_error_message() ) );
	}

	wp_safe_redirect( admin_url( 'edit.php?post_type=' . rawurlencode( get_post_type( $post_id ) ) ) );
	exit;
}

/**
 * Add "Luo Kopio" to the bulk actions.
 *
 * @param array $bulk_actions Bulk actions.
 * @return array
 */
function wpe_tuo_register_bulk_duplicate( $bulk_actions ) {
	$bulk_actions['wpe_bulk_duplicate'] = __( 'Luo Kopio', 'wpe-tuo' );
	return $bulk_actions;
}

/**
 * Run the bulk action. Core has already checked the list's nonce.
 *
 * @param string $sendback Where to go afterwards.
 * @param string $action   Chosen bulk action.
 * @param int[]  $post_ids Selected posts.
 * @return string
 */
function wpe_tuo_handle_bulk_duplicate( $sendback, $action, $post_ids ) {
	if ( 'wpe_bulk_duplicate' !== $action ) {
		return $sendback;
	}
	foreach ( (array) $post_ids as $post_id ) {
		// Each post is checked on its own inside the copy function.
		wpe_tuo_do_duplicate_post( absint( $post_id ) );
	}
	return $sendback;
}

wpe_register_feature([
	'id'          => 'duplicate_post',
	'title'       => 'Duplicate Content',
	'description' => 'Adds a "Luo Kopio" button to posts, pages and custom post types to duplicate them as drafts. Users can copy only what they are allowed to edit.',
	'default'     => false,
	'callback'    => function( $settings ) {
		add_filter( 'post_row_actions', 'wpe_tuo_add_duplicate_link', 10, 2 );
		add_filter( 'page_row_actions', 'wpe_tuo_add_duplicate_link', 10, 2 );
		add_action( 'admin_action_wpe_duplicate_post', 'wpe_tuo_duplicate_post_action' );

		add_action( 'admin_init', function() {
			foreach ( get_post_types( array( 'show_ui' => true ), 'names' ) as $pt ) {
				if ( in_array( $pt, wpe_tuo_duplicate_excluded_types(), true ) ) {
					continue;
				}
				add_filter( "bulk_actions-edit-{$pt}", 'wpe_tuo_register_bulk_duplicate' );
				add_filter( "handle_bulk_actions-edit-{$pt}", 'wpe_tuo_handle_bulk_duplicate', 10, 3 );
			}
		} );
	},
]);
