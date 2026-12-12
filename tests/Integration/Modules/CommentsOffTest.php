<?php
declare(strict_types=1);

namespace Tuonetti\WPEdits\Tests\Modules;

use Tuonetti\WPEdits\Modules\CommentsOff\Comments;
use Tuonetti\WPEdits\Tests\TestCase;

final class CommentsOffTest extends TestCase {

	private const ID = 'comments_off';

	/** @var array<string, list<string>> Post type => supports removed by the module, put back after each test. */
	private array $supports = array();

	public function set_up(): void {
		parent::set_up();
		add_filter( 'wp_die_xml_handler', array( $this, 'get_wp_die_handler' ) );
		foreach ( get_post_types() as $type ) {
			foreach ( array( 'comments', 'trackbacks' ) as $feature ) {
				if ( post_type_supports( $type, $feature ) ) {
					$this->supports[ $type ][] = $feature;
				}
			}
		}
	}

	public function tear_down(): void {
		foreach ( $this->supports as $type => $features ) {
			add_post_type_support( $type, $features );
		}
		register_widget( 'WP_Widget_Recent_Comments' );
		$GLOBALS['wp_rest_server'] = null;
		parent::tear_down();
	}

	private function boot_module(): void {
		$this->set_modules( array( self::ID ) );
		$this->boot( self::ID );
	}

	public function test_comments_and_pings_closed_everywhere(): void {
		$ids = array();
		foreach ( array( 'post', 'page', 'attachment' ) as $type ) {
			$ids[ $type ] = self::factory()->post->create(
				array(
					'post_type'      => $type,
					'comment_status' => 'open',
					'ping_status'    => 'open',
				)
			);
		}
		// A plugin that opens comments again at a later priority does not win.
		add_filter( 'comments_open', '__return_true', 100 );
		$this->boot_module();
		foreach ( $ids as $type => $id ) {
			$this->assertFalse( comments_open( $id ), $type );
			$this->assertFalse( pings_open( $id ), $type );
		}
		Comments::remove_support();
		foreach ( get_post_types() as $type ) {
			$this->assertFalse( post_type_supports( $type, 'comments' ), $type );
			$this->assertFalse( post_type_supports( $type, 'trackbacks' ), $type );
		}
	}

	public function test_admin_screens_menus_widgets_hidden(): void {
		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin );
		set_current_screen( 'dashboard' ); // The admin hooks are only added in wp-admin.
		$this->boot_module();

		foreach ( array( 'edit-comments.php', 'comment.php' ) as $screen ) {
			$GLOBALS['pagenow'] = $screen;
			$this->assertSame( admin_url(), $this->redirect_of( array( Comments::class, 'admin_redirect' ) ), $screen );
		}
		$GLOBALS['pagenow'] = 'index.php';
		Comments::admin_redirect();
		$this->addToAssertionCount( 1 );

		$GLOBALS['menu'] = array(
			2  => array( 'Dashboard', 'read', 'index.php' ),
			25 => array( 'Comments', 'edit_posts', 'edit-comments.php' ),
		);
		Comments::menu();
		$this->assertSame( array( 'index.php' ), array_values( array_column( $GLOBALS['menu'], 2 ) ) );

		require_once ABSPATH . WPINC . '/class-wp-admin-bar.php';
		$bar = new \WP_Admin_Bar();
		$bar->initialize();
		$bar->add_menus();
		do_action_ref_array( 'admin_bar_menu', array( &$bar ) );
		$this->assertNull( $bar->get_node( 'comments' ) );

		do_action( 'widgets_init' );
		$this->assertArrayNotHasKey( 'WP_Widget_Recent_Comments', $GLOBALS['wp_widget_factory']->widgets );

		self::factory()->comment->create( array( 'comment_post_ID' => self::factory()->post->create() ) );
		do_action( 'load-index.php' ); // phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores
		$this->assertSame( 0, (int) wp_count_comments()->approved, 'At a Glance shows no comments' );
		$this->assertSame( array(), get_comments(), 'Activity shows no comments' );
	}

	public function test_only_core_comment_routes_removed(): void {
		add_action(
			'rest_api_init',
			static function (): void {
				register_rest_route(
					'other/v1',
					'/comments-like',
					array(
						'methods'             => 'GET',
						'callback'            => '__return_true',
						'permission_callback' => '__return_true',
					)
				);
			}
		);
		$this->boot_module();
		$GLOBALS['wp_rest_server'] = null;
		$routes                    = array_keys( rest_get_server()->get_routes() );
		$this->assertSame( array(), array_values( array_filter( $routes, static fn( string $r ): bool => str_starts_with( $r, '/wp/v2/comments' ) ) ) );
		$this->assertContains( '/other/v1/comments-like', $routes );
		$this->assertContains( '/wp/v2/posts', $routes );
	}

	public function test_existing_comments_hidden_not_deleted(): void {
		global $wpdb;
		$post = self::factory()->post->create();
		self::factory()->comment->create_post_comments( $post, 3 );
		$this->boot_module();
		$this->go_to( get_permalink( $post ) );
		$this->assertSame( array(), apply_filters( 'comments_array', get_comments( array( 'post_id' => $post ) ), $post ) );
		$this->assertSame( 0, (int) get_comments_number( $post ) );
		$block = array(
			'blockName'    => 'core/latest-comments',
			'attrs'        => array(),
			'innerBlocks'  => array(),
			'innerHTML'    => '',
			'innerContent' => array(),
		);
		$this->assertSame( '', render_block( $block ) );
		$this->assertSame( '3', $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->comments} WHERE comment_post_ID = %d", $post ) ) );
	}

	public function test_reply_script_and_comment_feeds_gone(): void {
		$post = self::factory()->post->create();
		self::factory()->comment->create_post_comments( $post, 1 );
		$this->boot_module();
		wp_enqueue_script( 'comment-reply' );
		Comments::dequeue();
		$this->assertFalse( wp_script_is( 'comment-reply', 'enqueued' ) );
		$this->assertFalse( apply_filters( 'feed_links_show_comments_feed', true ) );

		foreach ( array( get_feed_link( 'comments_rss2' ), get_post_comments_feed_link( $post ) ) as $url ) {
			$this->go_to( $url );
			$this->assertTrue( is_comment_feed(), $url );
			try {
				Comments::template_redirect();
				$this->fail( "No 404 for {$url}" );
			} catch ( \WPDieException $e ) {
				$this->assertSame( 404, $e->getCode(), $url );
			}
		}
		$this->go_to( get_feed_link() );
		Comments::template_redirect();
		$this->addToAssertionCount( 1 );
	}
}
