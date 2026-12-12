<?php
/**
 * Public preview links: make, check and revoke them, and show the draft to a visitor who has one.
 *
 * @package WP_Edits_By_Tuonetti
 */

declare(strict_types=1);

namespace Tuonetti\WPEdits\Modules\PublicPreviews;

use Tuonetti\WPEdits\NoCache;
use Tuonetti\WPEdits\Options;
use Tuonetti\WPEdits\Signer;

/**
 * One link per post. The post keeps a random id and an expiry in its meta; the link carries a
 * token signed over the post ID and that id. Revoking deletes the meta, so every token made for
 * it fails. Publishing, trashing or making the post private ends the link the same way.
 */
final class Links {

	/** Query argument that carries the token. */
	public const PARAM = 'wpe_tuo_preview';

	/** Post meta: array{id: string, expires: int}. */
	public const META = '_wpe_tuo_preview';

	/** admin-ajax action, and the start of the per-post nonce action. */
	public const AJAX = 'wpe_tuo_preview';

	/** Script handle for the editor box. */
	private const HANDLE = 'wpe-tuo-previews';

	/** Statuses a link works for. */
	private const STATUSES = array( 'draft', 'pending', 'future' );

	private const MIN_HOURS = 1;

	private const MAX_HOURS = 720;

	/**
	 * Make a new link for a post, ending any earlier one.
	 *
	 * @param int $post_id Post.
	 * @param int $hours   How long the link works, 1 to 720.
	 * @param int $user_id Who asks; needs edit_post.
	 * @return string|\WP_Error The link, or why not.
	 */
	public static function create( int $post_id, int $hours, int $user_id ): string|\WP_Error {
		$post = get_post( $post_id );
		if ( ! $post instanceof \WP_Post || ! user_can( $user_id, 'edit_post', $post_id ) ) {
			return new \WP_Error( 'wpe_tuo_preview_forbidden', __( 'You may not share this post.', 'wpe-tuo' ) );
		}
		if ( ! self::previewable( $post ) ) {
			return new \WP_Error( 'wpe_tuo_preview_status', __( 'Preview links are only for saved drafts, pending and scheduled posts.', 'wpe-tuo' ) );
		}
		if ( $hours < self::MIN_HOURS || $hours > self::MAX_HOURS ) {
			return new \WP_Error( 'wpe_tuo_preview_hours', __( 'A link can last from 1 to 720 hours.', 'wpe-tuo' ) );
		}
		$meta = array(
			'id'      => bin2hex( random_bytes( 8 ) ),
			'expires' => time() + $hours * HOUR_IN_SECONDS,
		);
		update_post_meta( $post_id, self::META, $meta );
		return self::url( $post, $meta );
	}

	/**
	 * End a post's link.
	 *
	 * @param int $post_id Post.
	 * @param int $user_id Who asks; needs edit_post.
	 * @return bool False when they may not.
	 */
	public static function revoke( int $post_id, int $user_id ): bool {
		if ( ! get_post( $post_id ) instanceof \WP_Post || ! user_can( $user_id, 'edit_post', $post_id ) ) {
			return false;
		}
		delete_post_meta( $post_id, self::META );
		return true;
	}

	/**
	 * Whether a token opens a post now.
	 *
	 * @param int    $post_id Post.
	 * @param string $token   Token as received.
	 */
	public static function verify( int $post_id, string $token ): bool {
		$meta = self::meta( $post_id );
		if ( null === $meta || $meta['expires'] < time() || ! self::previewable( get_post( $post_id ) ) ) {
			return false;
		}
		return str_starts_with( $token, $meta['expires'] . '.' ) && Signer::verify( 'preview', $post_id . '|' . $meta['id'], $token );
	}

	/**
	 * The working link of a post, for the editor box.
	 *
	 * @param int $post_id Post.
	 * @return array{url: string, expires: int}|null
	 */
	public static function current( int $post_id ): ?array {
		$meta = self::meta( $post_id );
		$post = get_post( $post_id );
		if ( null === $meta || $meta['expires'] < time() || ! $post instanceof \WP_Post || ! self::previewable( $post ) ) {
			return null;
		}
		return array(
			'url'     => self::url( $post, $meta ),
			'expires' => $meta['expires'],
		);
	}

	/**
	 * Watch this request for a token. Runs once per front-end request.
	 */
	public static function parse_request(): void {
		if ( '' === self::token() ) {
			return;
		}
		add_filter( 'posts_results', array( self::class, 'posts_results' ), 10, 2 );
		add_action( 'template_redirect', array( self::class, 'template_redirect' ), 1 );
	}

	/**
	 * Show the draft to this request's main query when the token fits it.
	 *
	 * @param mixed $posts Posts found.
	 * @param mixed $query The query.
	 * @return mixed
	 */
	public static function posts_results( $posts, $query ) {
		if ( ! is_array( $posts ) || ! $query instanceof \WP_Query || ! $query->is_main_query() ) {
			return $posts;
		}
		remove_filter( 'posts_results', array( self::class, 'posts_results' ), 10 );
		if ( 1 !== count( $posts ) || ! ( $query->is_single() || $query->is_page() ) || ! $posts[0] instanceof \WP_Post ) {
			return $posts;
		}
		if ( ! self::verify( (int) $posts[0]->ID, self::token() ) ) {
			return $posts;
		}
		// This object only: the stored post and every other query still see the real status.
		$posts[0]->post_status = 'publish';
		self::no_cache();
		add_filter( 'comments_open', '__return_false' );
		add_filter( 'pings_open', '__return_false' );
		return $posts;
	}

	/**
	 * A link to a post that has since been published goes to its address, without the token.
	 */
	public static function template_redirect(): void {
		if ( '' === self::token() || ! is_singular() ) {
			return;
		}
		$id = (int) get_queried_object_id();
		if ( $id <= 0 || ! is_post_publicly_viewable( $id ) ) {
			return;
		}
		$url = get_permalink( $id );
		if ( is_string( $url ) && wp_safe_redirect( $url, 302 ) ) {
			exit;
		}
	}

	/**
	 * Response headers of a preview: never cached, never indexed.
	 *
	 * @param mixed $headers Headers.
	 * @return array<string, string>
	 */
	public static function headers( $headers ): array {
		$headers = is_array( $headers ) ? $headers : array();
		unset( $headers['Last-Modified'], $headers['ETag'] );
		$headers['Cache-Control'] = 'no-store, private';
		$headers['X-Robots-Tag']  = 'noindex, nofollow';
		return array_merge( $headers, NoCache::HEADERS );
	}

	/**
	 * Robots meta of a preview.
	 *
	 * @param mixed $robots Directives.
	 * @return array<string, bool|string>
	 */
	public static function robots( $robots ): array {
		$robots = is_array( $robots ) ? $robots : array();
		unset( $robots['index'], $robots['follow'] );
		$robots['noindex']  = true;
		$robots['nofollow'] = true;
		return $robots;
	}

	/**
	 * A post left the statuses a link works for: end its link.
	 *
	 * @param string $new_status New status.
	 * @param string $old_status Old status.
	 * @param mixed  $post       Post.
	 */
	public static function ended( $new_status, $old_status, $post ): void {
		unset( $old_status );
		if ( $post instanceof \WP_Post && ! in_array( $new_status, self::STATUSES, true ) && '' !== get_post_meta( $post->ID, self::META, true ) ) {
			delete_post_meta( $post->ID, self::META );
		}
	}

	/**
	 * Make or revoke a link from the editor box.
	 *
	 * @param array<string, mixed> $request Fields: do (create|revoke), post_id, hours, nonce.
	 * @param int                  $user_id Who asks.
	 * @return array{0: int, 1: array<string, mixed>} HTTP status and data.
	 */
	public static function ajax( array $request, int $user_id ): array {
		$post_id = self::number( $request['post_id'] ?? null );
		$nonce   = is_string( $request['nonce'] ?? null ) ? $request['nonce'] : '';
		if ( null === $post_id || $post_id <= 0 || false === wp_verify_nonce( $nonce, self::AJAX . '_' . $post_id ) ) {
			return array( 403, array( 'message' => __( 'This page has expired. Reload it and try again.', 'wpe-tuo' ) ) );
		}
		$do = $request['do'] ?? '';
		if ( 'revoke' === $do ) {
			if ( ! self::revoke( $post_id, $user_id ) ) {
				return array( 403, array( 'message' => __( 'You may not share this post.', 'wpe-tuo' ) ) );
			}
			return array(
				200,
				array(
					'url'     => '',
					'message' => __( 'The link no longer works.', 'wpe-tuo' ),
				),
			);
		}
		if ( 'create' !== $do ) {
			return array( 400, array( 'message' => __( 'Unknown action.', 'wpe-tuo' ) ) );
		}
		$hours = array_key_exists( 'hours', $request ) ? self::number( $request['hours'] ) : self::default_hours();
		$url   = self::create( $post_id, $hours ?? 0, $user_id );
		if ( $url instanceof \WP_Error ) {
			return array( 'wpe_tuo_preview_forbidden' === $url->get_error_code() ? 403 : 400, array( 'message' => $url->get_error_message() ) );
		}
		$current = self::current( $post_id );
		return array(
			200,
			array(
				'url'     => $url,
				'message' => self::expiry_text( null === $current ? 0 : $current['expires'] ),
			),
		);
	}

	/**
	 * admin-ajax endpoint.
	 */
	public static function handle_ajax(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- the per-post nonce is checked in ajax(), every field is cast there.
		[ $status, $data ] = self::ajax( wp_unslash( $_POST ), get_current_user_id() );
		if ( 200 === $status ) {
			wp_send_json_success( $data );
		}
		wp_send_json_error( $data, $status );
	}

	/**
	 * Classic editor box, on unpublished posts the user may edit.
	 *
	 * @param string $post_type Post type.
	 * @param mixed  $post      Post being edited.
	 */
	public static function add_box( $post_type, $post ): void {
		if ( ! $post instanceof \WP_Post || ! self::previewable( $post ) || ! current_user_can( 'edit_post', $post->ID ) ) {
			return;
		}
		add_meta_box(
			'wpe-tuo-preview',
			__( 'Public preview', 'wpe-tuo' ),
			array( self::class, 'render_box' ),
			(string) $post_type,
			'side',
			'default',
			array( '__back_compat_meta_box' => true )
		);
	}

	/**
	 * Classic editor box contents; the buttons work through previews.js.
	 *
	 * @param mixed $post Post.
	 */
	public static function render_box( $post ): void {
		if ( ! $post instanceof \WP_Post ) {
			return;
		}
		$current = self::current( $post->ID );
		?>
		<div id="wpe-tuo-preview-box">
			<p><?php esc_html_e( 'A link that shows this draft to anyone who has it, without an account.', 'wpe-tuo' ); ?></p>
			<p><input type="text" class="widefat" readonly id="wpe-tuo-preview-url" value="<?php echo esc_attr( null === $current ? '' : $current['url'] ); ?>" aria-label="<?php esc_attr_e( 'Preview link', 'wpe-tuo' ); ?>" <?php echo null === $current ? 'hidden' : ''; ?>></p>
			<p>
				<label for="wpe-tuo-preview-hours"><?php esc_html_e( 'Works for (hours)', 'wpe-tuo' ); ?></label>
				<input type="number" class="small-text" id="wpe-tuo-preview-hours" min="<?php echo (int) self::MIN_HOURS; ?>" max="<?php echo (int) self::MAX_HOURS; ?>" value="<?php echo (int) self::default_hours(); ?>">
			</p>
			<p>
				<button type="button" class="button" data-wpe-tuo-preview="create"><?php esc_html_e( 'Make a new link', 'wpe-tuo' ); ?></button>
				<button type="button" class="button-link button-link-delete" data-wpe-tuo-preview="revoke" <?php echo null === $current ? 'hidden' : ''; ?>><?php esc_html_e( 'Revoke', 'wpe-tuo' ); ?></button>
			</p>
			<p class="description" id="wpe-tuo-preview-status" aria-live="polite"><?php echo esc_html( null === $current ? '' : self::expiry_text( $current['expires'] ) ); ?></p>
		</div>
		<?php
	}

	/**
	 * Editor script, for the classic box or the block editor panel.
	 *
	 * @param string $hook Screen hook suffix.
	 */
	public static function assets( $hook ): void {
		if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
			return;
		}
		$post   = get_post();
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $post instanceof \WP_Post || ! is_post_type_viewable( $post->post_type ) || ! current_user_can( 'edit_post', $post->ID ) ) {
			return;
		}
		$block = null !== $screen && $screen->is_block_editor();
		if ( ! $block && ! self::previewable( $post ) ) {
			return;
		}
		$deps = $block ? array( 'wp-plugins', 'wp-editor', 'wp-element', 'wp-components', 'wp-data' ) : array();
		wp_enqueue_script( self::HANDLE, WPE_TUO_URL . 'assets/admin/previews.js', $deps, WPE_TUO_VERSION, array( 'in_footer' => true ) );
		wp_add_inline_script( self::HANDLE, 'window.wpeTuoPreview = ' . wp_json_encode( self::config( $post ) ) . ';', 'before' );
	}

	/**
	 * Turning the module off ends every link, so turning it on again revives none.
	 */
	public static function uninstall(): void {
		delete_metadata( 'post', 0, self::META, '', true );
	}

	/**
	 * What previews.js needs.
	 *
	 * @param \WP_Post $post Post.
	 * @return array<string, mixed>
	 */
	private static function config( \WP_Post $post ): array {
		$current = self::current( $post->ID );
		return array(
			'ajaxUrl'  => admin_url( 'admin-ajax.php' ),
			'action'   => self::AJAX,
			'nonce'    => wp_create_nonce( self::AJAX . '_' . $post->ID ),
			'postId'   => $post->ID,
			'hours'    => self::default_hours(),
			'min'      => self::MIN_HOURS,
			'max'      => self::MAX_HOURS,
			'statuses' => self::STATUSES,
			'url'      => null === $current ? '' : $current['url'],
			'expires'  => null === $current ? '' : self::expiry_text( $current['expires'] ),
			'text'     => array(
				'title'   => __( 'Public preview', 'wpe-tuo' ),
				'intro'   => __( 'A link that shows this draft to anyone who has it, without an account.', 'wpe-tuo' ),
				'save'    => __( 'Save the draft first, then make a link.', 'wpe-tuo' ),
				'hours'   => __( 'Works for (hours)', 'wpe-tuo' ),
				'link'    => __( 'Preview link', 'wpe-tuo' ),
				'create'  => __( 'Make a new link', 'wpe-tuo' ),
				'revoke'  => __( 'Revoke', 'wpe-tuo' ),
				'copy'    => __( 'Copy', 'wpe-tuo' ),
				'copied'  => __( 'Copied.', 'wpe-tuo' ),
				'failed'  => __( 'That did not work. Reload the page and try again.', 'wpe-tuo' ),
				'renewed' => __( 'Making a new link ends the old one.', 'wpe-tuo' ),
			),
		);
	}

	/**
	 * Mark this response as one no cache may keep.
	 */
	private static function no_cache(): void {
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- the name page caches look for.
		}
		add_filter( 'wp_headers', array( self::class, 'headers' ), PHP_INT_MAX );
		add_filter( 'wp_robots', array( self::class, 'robots' ), PHP_INT_MAX );
	}

	/**
	 * A post's stored link data, when well formed.
	 *
	 * @param int $post_id Post.
	 * @return array{id: string, expires: int}|null
	 */
	private static function meta( int $post_id ): ?array {
		$meta = get_post_meta( $post_id, self::META, true );
		if ( ! is_array( $meta ) || ! is_string( $meta['id'] ?? null ) || ! is_int( $meta['expires'] ?? null ) || 1 !== preg_match( '/^[0-9a-f]{16}$/D', $meta['id'] ) ) {
			return null;
		}
		return array(
			'id'      => $meta['id'],
			'expires' => $meta['expires'],
		);
	}

	/**
	 * The link for stored link data.
	 *
	 * @param \WP_Post                        $post Post.
	 * @param array{id: string, expires: int} $meta Link data.
	 */
	private static function url( \WP_Post $post, array $meta ): string {
		$token = Signer::sign( 'preview', $post->ID . '|' . $meta['id'], $meta['expires'] );
		return add_query_arg( self::PARAM, $token, (string) get_permalink( $post ) );
	}

	/**
	 * Whether a post may have a working link: unpublished, saved, of a type with a front end.
	 *
	 * @param mixed $post Post.
	 */
	private static function previewable( $post ): bool {
		return $post instanceof \WP_Post && in_array( $post->post_status, self::STATUSES, true ) && is_post_type_viewable( $post->post_type );
	}

	/**
	 * The token of this request, or ''.
	 */
	private static function token(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- a signed token, verified before use.
		$token = isset( $_GET[ self::PARAM ] ) ? wp_unslash( $_GET[ self::PARAM ] ) : '';
		return is_string( $token ) ? $token : '';
	}

	/**
	 * A whole number from a form field, or null.
	 *
	 * @param mixed $value Field.
	 */
	private static function number( $value ): ?int {
		if ( is_int( $value ) ) {
			return $value;
		}
		return is_string( $value ) && 1 === preg_match( '/^-?[0-9]{1,6}$/D', $value ) ? (int) $value : null;
	}

	/**
	 * The lifetime set on the settings page.
	 */
	private static function default_hours(): int {
		$hours = Options::settings( 'public_previews' )['hours'] ?? 48;
		return is_int( $hours ) ? $hours : 48;
	}

	/**
	 * "Works until …" in the site's date and time format.
	 *
	 * @param int $expires Unix time.
	 */
	private static function expiry_text( int $expires ): string {
		if ( $expires <= 0 ) {
			return '';
		}
		/* translators: %s: date and time. */
		return sprintf( __( 'Works until %s.', 'wpe-tuo' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $expires ) );
	}
}
