<?php
declare(strict_types=1);

namespace Tuonetti\WPEdits\Tests\Modules;

use Tuonetti\WPEdits\Modules\DuplicatePosts\Duplicator;
use Tuonetti\WPEdits\Settings;
use Tuonetti\WPEdits\Tests\TestCase;

final class DuplicatePostsTest extends TestCase {

	private const ID = 'duplicate_posts';

	private int $admin;

	public function set_up(): void {
		parent::set_up();
		$this->admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$this->on();
		wp_set_current_user( $this->admin );
	}

	public function tear_down(): void {
		unset( $_GET['post'], $_GET['_wpnonce'], $_REQUEST['_wpnonce'] );
		parent::tear_down();
	}

	private function on( array $settings = array() ): void {
		$this->set_modules( array( self::ID ), array( self::ID => $settings ) );
		$this->boot( self::ID );
	}

	/** @return list<int> IDs of posts of a type, newest first. */
	private function ids( string $type = 'post' ): array {
		return array_map(
			'intval',
			get_posts(
				array(
					'post_type'   => $type,
					'post_status' => 'any',
					'numberposts' => -1,
					'fields'      => 'ids',
					'orderby'     => 'ID',
				)
			)
		);
	}

	public function test_contributor_cannot_copy_others_private_post_or_draft(): void {
		$private     = self::factory()->post->create( array( 'post_status' => 'private', 'post_author' => $this->admin ) );
		$draft       = self::factory()->post->create( array( 'post_status' => 'draft', 'post_author' => $this->admin ) );
		$published   = self::factory()->post->create( array( 'post_author' => $this->admin ) );
		$contributor = self::factory()->user->create( array( 'role' => 'contributor' ) );
		$own         = self::factory()->post->create( array( 'post_status' => 'draft', 'post_author' => $contributor ) );
		$count       = count( $this->ids() );

		foreach ( array( $private, $draft, $published ) as $post ) {
			$this->assertFalse( Duplicator::can( $post, $contributor ) );
			$this->assertWPError( Duplicator::copy( $post, $contributor ) );
		}
		$this->assertCount( $count, $this->ids(), 'A refusal creates nothing' );
		$this->assertTrue( Duplicator::can( $own, $contributor ), 'Their own draft' );
		$this->assertFalse( Duplicator::can( 999999, $this->admin ), 'No such post' );
		$template = self::factory()->post->create( array( 'post_type' => 'wp_template' ) );
		$this->assertFalse( Duplicator::can( $template, $this->admin ), 'Internal types are never copied' );
	}

	public function test_backslashes_and_block_markup_survive(): void {
		$content = '<!-- wp:x {"a":"b\\c"} /--><!-- wp:paragraph --><p>C:\\path\\to</p><!-- /wp:paragraph -->';
		$source  = self::factory()->post->create( wp_slash( array( 'post_content' => $content ) ) );
		update_post_meta( $source, '_builder_data', wp_slash( '{"x":"a\\b","q":"\\"quoted\\""}' ) );
		update_post_meta( $source, '_builder_rows', wp_slash( array( 'path' => 'C:\\dir', 'list' => array( 'a\\b' ) ) ) );
		$this->assertSame( $content, get_post( $source )->post_content, 'The source holds the backslashes' );

		$copy = Duplicator::copy( $source, $this->admin );
		$this->assertIsInt( $copy );
		$this->assertSame( $content, get_post( $copy )->post_content );
		$this->assertSame( get_post_meta( $source, '_builder_data', true ), get_post_meta( $copy, '_builder_data', true ) );
		$this->assertSame( get_post_meta( $source, '_builder_rows', true ), get_post_meta( $copy, '_builder_rows', true ) );
	}

	public function test_copy_is_draft_by_current_user_with_suffix(): void {
		$parent = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$image  = self::factory()->attachment->create_object( array( 'file' => 'image.jpg', 'post_mime_type' => 'image/jpeg' ) );
		$source = self::factory()->post->create(
			array(
				'post_type'     => 'page',
				'post_title'    => 'Prices',
				'post_excerpt'  => 'Short',
				'post_parent'   => $parent,
				'menu_order'    => 7,
				'post_password' => 'secret-pass',
				'post_author'   => $this->admin,
			)
		);
		set_post_thumbnail( $source, $image );
		update_post_meta( $source, '_wp_page_template', 'templates/wide.php' );
		$post   = self::factory()->post->create();
		$cat    = self::factory()->category->create();
		$tag    = self::factory()->tag->create();
		wp_set_post_terms( $post, array( $cat ), 'category' );
		wp_set_post_terms( $post, array( $tag ), 'post_tag' );

		$editor = self::factory()->user->create( array( 'role' => 'editor' ) );
		wp_set_current_user( $editor );
		$copy = get_post( Duplicator::copy( $source, $editor ) );

		$this->assertSame( 'draft', $copy->post_status );
		$this->assertSame( $editor, (int) $copy->post_author );
		$this->assertSame( 'Prices (copy)', $copy->post_title );
		$this->assertSame( 'Short', $copy->post_excerpt );
		$this->assertSame( $parent, $copy->post_parent );
		$this->assertSame( 7, $copy->menu_order );
		$this->assertSame( 'secret-pass', $copy->post_password );
		$this->assertSame( $image, (int) get_post_thumbnail_id( $copy ) );
		$this->assertSame( 'templates/wide.php', get_post_meta( $copy->ID, '_wp_page_template', true ) );

		$post_copy = Duplicator::copy( $post, $editor );
		$this->assertSame( array( $cat ), wp_get_post_terms( $post_copy, 'category', array( 'fields' => 'ids' ) ) );
		$this->assertSame( array( $tag ), wp_get_post_terms( $post_copy, 'post_tag', array( 'fields' => 'ids' ) ) );
	}

	public function test_meta_bookkeeping_not_copied(): void {
		$source = self::factory()->post->create();
		foreach ( array( '_edit_lock', '_edit_last', '_wp_old_slug', '_wp_old_date', '_wpe_tuo_preview', '_wp_trash_meta_status', '_wp_desired_post_slug' ) as $key ) {
			update_post_meta( $source, $key, 'x' );
		}
		update_post_meta( $source, 'price', '12' );
		add_post_meta( $source, 'colour', 'red' );
		add_post_meta( $source, 'colour', 'blue' );
		$copy = Duplicator::copy( $source, $this->admin );
		$kept = array_intersect_key( get_post_meta( $copy ), array_flip( array( 'colour', 'price', '_edit_lock', '_edit_last', '_wp_old_slug', '_wp_old_date', '_wpe_tuo_preview', '_wp_trash_meta_status', '_wp_desired_post_slug' ) ) );
		ksort( $kept );
		$this->assertSame(
			array(
				'colour' => array( 'red', 'blue' ),
				'price'  => array( '12' ),
			),
			$kept
		);
	}

	public function test_nonce_required(): void {
		$source = self::factory()->post->create();
		$count  = count( $this->ids() );
		$_GET['post'] = (string) $source;
		foreach ( array( '', wp_create_nonce( 'wpe_tuo_duplicate_' . ( $source + 1 ) ), wp_create_nonce( 'bulk-posts' ) ) as $nonce ) {
			$_GET['_wpnonce']     = $nonce;
			$_REQUEST['_wpnonce'] = $nonce;
			try {
				Duplicator::handle();
				$this->fail( 'Ran without the right nonce' );
			} catch ( \WPDieException $e ) {
				$this->assertCount( $count, $this->ids(), 'Nothing copied' );
			}
		}

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$_GET['_wpnonce']     = wp_create_nonce( 'wpe_tuo_duplicate_' . $source );
		$_REQUEST['_wpnonce'] = $_GET['_wpnonce'];
		try {
			Duplicator::handle();
			$this->fail( 'A subscriber copied a post' );
		} catch ( \WPDieException $e ) {
			$this->assertCount( $count, $this->ids() );
		}

		wp_set_current_user( $this->admin );
		$_GET['_wpnonce']     = wp_create_nonce( 'wpe_tuo_duplicate_' . $source );
		$_REQUEST['_wpnonce'] = $_GET['_wpnonce'];
		$location             = $this->redirect_of( array( Duplicator::class, 'handle' ) );
		$this->assertCount( $count + 1, $this->ids() );
		$this->assertSame( get_edit_post_link( max( $this->ids() ), 'raw' ), $location, 'Straight to the copy' );
	}

	public function test_post_type_list_respected(): void {
		set_current_screen( 'edit-page' );
		$this->on( array( 'post_types' => array( 'page', 'attachment' ) ) );
		$post = get_post( self::factory()->post->create() );
		$page = get_post( self::factory()->post->create( array( 'post_type' => 'page' ) ) );
		$this->assertFalse( Duplicator::can( $post->ID, $this->admin ) );
		$this->assertTrue( Duplicator::can( $page->ID, $this->admin ) );
		$this->assertSame( array( 'page' ), Duplicator::types(), 'Internal types are left out even when listed' );
		$this->assertArrayNotHasKey( 'wpe_tuo_duplicate', apply_filters( 'post_row_actions', array(), $post ) );
		$action = apply_filters( 'page_row_actions', array(), $page )['wpe_tuo_duplicate'] ?? '';
		$this->assertStringContainsString( 'action=wpe_tuo_duplicate', $action );
		$this->assertStringContainsString( 'post=' . $page->ID, $action );
		$this->assertStringContainsString( '_wpnonce=', $action );
		$this->assertWPError( Settings::validate( self::ID, array( 'post_types' => array( 'Bad Type!' ) ) ) );

		$this->on();
		$this->assertContains( 'post', Duplicator::types(), 'Empty list: every type with an admin screen' );
		$this->assertNotContains( 'wp_navigation', Duplicator::types() );
		$this->assertNotContains( 'attachment', Duplicator::types() );
	}

	public function test_admin_bar_item_on_the_edit_screen_only(): void {
		require_once ABSPATH . WPINC . '/class-wp-admin-bar.php';
		$GLOBALS['post'] = get_post( self::factory()->post->create() );
		set_current_screen( 'edit-post' );
		$bar = new \WP_Admin_Bar();
		Duplicator::admin_bar( $bar );
		$this->assertNull( $bar->get_node( 'wpe-tuo-duplicate' ), 'Not on the list screen' );
		set_current_screen( 'post' );
		Duplicator::admin_bar( $bar );
		$this->assertSame( Duplicator::url( $GLOBALS['post']->ID ), $bar->get_node( 'wpe-tuo-duplicate' )->href ?? null );
		unset( $GLOBALS['post'] );
	}

	public function test_bulk_copy(): void {
		Duplicator::register_bulk();
		$this->assertArrayHasKey( 'wpe_tuo_duplicate', apply_filters( 'bulk_actions-edit-post', array() ) );
		$mine   = self::factory()->post->create( array( 'post_author' => $this->admin ) );
		$also   = self::factory()->post->create( array( 'post_author' => $this->admin ) );
		$editor = self::factory()->user->create( array( 'role' => 'editor' ) );
		$count  = count( $this->ids() );

		$sendback = apply_filters( 'handle_bulk_actions-edit-post', 'http://example.org/wp-admin/edit.php', 'wpe_tuo_duplicate', array( $mine, $also, 999999 ) );
		$this->assertCount( $count + 2, $this->ids() );
		$this->assertStringContainsString( 'wpe_tuo_duplicated=2', $sendback );

		$this->assertSame( 'http://x/', apply_filters( 'handle_bulk_actions-edit-post', 'http://x/', 'trash', array( $mine ) ), 'Other actions untouched' );
		unset( $editor );
	}
}
