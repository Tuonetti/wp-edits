<?php
/**
 * Closes the doors that reveal account names.
 *
 * @package WP_Edits_By_Tuonetti
 */

declare(strict_types=1);

namespace Tuonetti\WPEdits\Modules\UserPrivacy;

/**
 * People who can list users (administrators) still see everything.
 */
final class Privacy {

	/** Core's routes that list or show users; /users/me stays. */
	private const USER_ROUTES = array( '/wp/v2/users', '/wp/v2/users/(?P<id>[\d]+)' );

	/**
	 * ?author=N answers 404 for visitors; author archives stay.
	 */
	public static function block_lookup(): void {
		if ( self::is_lookup() && ! current_user_can( 'list_users' ) ) {
			self::not_found();
		}
	}

	/**
	 * ?author=N and author archives (and their feeds) answer 404 for visitors.
	 */
	public static function block_archives(): void {
		if ( ( self::is_lookup() || is_author() ) && ! current_user_can( 'list_users' ) ) {
			self::not_found();
		}
	}

	/**
	 * With archives blocked, author links lead home instead of to a 404
	 * that still shows the name in its address.
	 *
	 * @param mixed $link Author archive URL.
	 * @return mixed
	 */
	public static function author_link( mixed $link ): mixed {
		return current_user_can( 'list_users' ) ? $link : home_url( '/' );
	}

	/**
	 * @param mixed $endpoints REST routes.
	 * @return mixed
	 */
	public static function rest_endpoints( mixed $endpoints ): mixed {
		if ( ! is_array( $endpoints ) || current_user_can( 'edit_posts' ) ) {
			return $endpoints;
		}
		foreach ( self::USER_ROUTES as $route ) {
			unset( $endpoints[ $route ] );
		}
		return $endpoints;
	}

	/**
	 * @param mixed  $provider Sitemap provider.
	 * @param string $name     Provider name.
	 * @return mixed
	 */
	public static function sitemap_provider( mixed $provider, string $name = '' ): mixed {
		return 'users' === $name ? false : $provider;
	}

	/**
	 * template_redirect, before core renders sitemaps: the removed users sitemap answers
	 * "not found". WordPress before 7.0 would serve the home page with 200 instead.
	 */
	public static function missing_sitemap(): void {
		if ( 'users' !== get_query_var( 'sitemap' ) ) {
			return;
		}
		global $wp_query;
		$wp_query->set_404();
		status_header( 404 );
		nocache_headers();
	}

	/**
	 * @param mixed $data oEmbed response data.
	 * @return mixed
	 */
	public static function embed_data( mixed $data ): mixed {
		if ( is_array( $data ) ) {
			unset( $data['author_name'], $data['author_url'] );
		}
		return $data;
	}

	/**
	 * Whether the request asked for an author by number (?author=, by GET or POST).
	 */
	private static function is_lookup(): bool {
		global $wp;
		return $wp instanceof \WP && isset( $wp->query_vars['author'] ) && '' !== $wp->query_vars['author'];
	}

	/**
	 * Show the theme's 404 page instead.
	 */
	private static function not_found(): void {
		global $wp_query;
		$wp_query->set_404();
		status_header( 404 );
		nocache_headers();
		remove_action( 'template_redirect', 'redirect_canonical' );
	}
}
