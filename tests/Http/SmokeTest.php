<?php
declare(strict_types=1);

namespace Tuonetti\WPEdits\Tests\Http;

use Tuonetti\WPEdits\ModuleIndex;

/**
 * Every module on at once, with settings that make each one do something,
 * through the pages a visitor and an administrator open. Any notice, warning
 * or deprecation from the plugin's own code fails the test.
 */
final class SmokeTest extends HttpTestCase {

	/**
	 * Settings that switch on most of each module's code paths.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function settings(): array {
		$port = (int) self::$env['port'];
		return array(
			'admin_alerts'       => array( 'emails' => array( 'admin@example.org' ) ),
			'admin_cleanup'      => array(
				'widgets'               => array( 'dashboard_primary', 'dashboard_quick_press' ),
				'no_howdy'              => true,
				'admin_bar_admins_only' => true,
				'notices_admins_only'   => true,
			),
			'block_control'      => array( 'hidden_blocks' => array( 'core/verse' ) ),
			'client_mode'        => array(
				'users'      => array( 1 ),
				'hide_menus' => array( 'tools.php' ),
			),
			'content_tweaks'     => array(
				'excerpt_length'      => 30,
				'read_more'           => 'Read more',
				'shortcodes'          => true,
				'copyright_from'      => 2020,
				'no_attachment_pages' => true,
				'no_editor_extras'    => true,
			),
			'environment_badge'  => array( 'production_url' => "http://127.0.0.1:{$port}" ),
			'frontend_cleanup'   => array_fill_keys( array( 'emojis', 'embeds', 'rsd', 'wlw', 'shortlink', 'rest_link', 'feed_links', 'adjacent_posts', 'generators', 'jquery_migrate', 'dashicons', 'global_styles', 'self_pingbacks' ), true ) + array( 'block_css' => 'per_block' ),
			'header_footer_code' => array(
				'head'        => '<meta name="wpe-smoke" content="head">',
				'body'        => '<!-- wpe-smoke body -->',
				'footer'      => '<!-- wpe-smoke footer -->',
				'skip_admins' => false,
			),
			'heartbeat_autosave' => array(
				'heartbeat_front' => 'off',
				'autosave'        => 120,
				'revisions'       => 5,
			),
			'image_settings'     => array(
				'big_image'    => '1920',
				'jpeg_quality' => 80,
			),
			'security_headers'   => array(
				'hsts'             => '300',
				'csp'              => 'report_only',
				'add_when_unknown' => true,
			),
			'maintenance'        => array( 'access_key' => 'smoke-test-access-key-0123456789' ),
		);
	}

	/**
	 * Debug log lines from the plugin's own code: a path in the plugin (outside
	 * the test site under tests/), or a message naming the plugin. Core's lines
	 * are left out.
	 */
	private function plugin_lines( string $log ): string {
		$root = dirname( __DIR__, 2 );
		$out  = array();
		foreach ( preg_split( '/\r?\n/', $log ) as $line ) {
			if ( '' === trim( $line ) ) {
				continue;
			}
			$ours = str_contains( $line, '/plugins/wp-edits-by-tuonetti/' )
				|| str_contains( $line, 'wpe_tuo' ) || str_contains( $line, 'wpe-tuo' ) || str_contains( $line, 'Tuonetti\\WPEdits' )
				|| ( str_contains( $line, $root . '/' ) && ! str_contains( $line, $root . '/tests/' ) );
			if ( $ours ) {
				$out[] = $line;
			}
		}
		return implode( "\n", $out );
	}

	/**
	 * @param list<string> $extra Module ids to add to every module but maintenance.
	 */
	private function all_on( array $extra = array() ): void {
		require_once dirname( __DIR__, 2 ) . '/src/ModuleIndex.php';
		$on = array_values( array_diff( array_keys( ModuleIndex::all() ), array( 'maintenance' ) ) );
		$this->set_modules( array_merge( $on, $extra ), self::settings() );
		$this->wp( 'option', 'update', 'wpe_tuo_db_version', $this->wp( 'eval', 'echo WPE_TUO_VERSION;' ) );
		// What turning a module on in the settings does next: its install step (tables, schedules).
		$this->wp(
			'eval',
			'foreach ( array_keys( \Tuonetti\WPEdits\Options::all()["modules"] ) as $id ) {'
			. ' $hook = \Tuonetti\WPEdits\Settings::catalogue( $id )["install"] ?? null;'
			. ' if ( is_callable( $hook ) ) { call_user_func( $hook, \Tuonetti\WPEdits\Options::settings( $id ) ); } }'
		);
	}

	protected function tearDown(): void {
		$this->set_modules( array() );
		parent::tearDown();
	}

	/**
	 * Log lines without their time stamp, for comparing two runs.
	 *
	 * @return list<string>
	 */
	private static function kinds( string $log ): array {
		$out = array();
		foreach ( preg_split( '/\r?\n/', $log ) as $line ) {
			$line = trim( (string) preg_replace( '/^\[[^\]]+\]\s*/', '', $line ) );
			// The test machine cannot reach WordPress.org for update checks.
			if ( '' !== $line && ! str_contains( $line, 'Something may be wrong with WordPress.org' ) ) {
				$out[] = $line;
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Opens the pages as a visitor and as the administrator.
	 *
	 * @param array<string, int>|null $visitor Path => expected status; null opens the paths without checking.
	 * @param list<string>            $admin   Paths that answer 200 to the administrator.
	 */
	private function visit( array $visitor, array $admin, bool $check ): void {
		foreach ( $visitor as $path => $status ) {
			$got = $this->get( $path )->status;
			if ( $check ) {
				$this->assertSame( $status, $got, "visitor {$path}" );
			}
		}
		$cookies = $this->login_cookies( 'admin' );
		// A signed-in user is sent on from wp-login.php by WordPress itself.
		$got = $this->get( '/wp-login.php', array(), $cookies )->status;
		if ( $check ) {
			$this->assertSame( 302, $got, 'admin /wp-login.php' );
		}
		foreach ( $admin as $path ) {
			$got = $this->get( $path, array(), $cookies )->status;
			if ( $check ) {
				$this->assertSame( 200, $got, "admin {$path}" );
			}
		}
	}

	public function test_every_module_on_visitor_and_admin_pages(): void {
		$post_id = (int) $this->wp( 'post', 'list', '--post_type=post', '--name=hello-test', '--field=ID' );
		$this->assertGreaterThan( 0, $post_id );
		$visitor = array(
			'/'                    => 200,
			'/hello-test/'         => 200,
			'/wp-login.php'        => 200,
			'/wp-admin/'           => 302,
			'/wp-json/'            => 401,
			'/wp-json/wp/v2/posts' => 200,
			'/?s=hello'            => 200,
			'/wp-sitemap.xml'      => 200,
			'/feed/'               => 404,
			'/?author=1'           => 404,
			'/wp-json/wp/v2/users' => 404,
		);
		$admin   = array( '/', '/hello-test/', '/wp-admin/', '/wp-admin/edit.php', '/wp-admin/edit.php?post_type=page', '/wp-admin/post.php?post=' . $post_id . '&action=edit', '/wp-admin/post-new.php', '/wp-admin/upload.php', '/wp-admin/users.php', '/wp-admin/site-health.php', '/wp-admin/plugins.php' );
		foreach ( array( 'speed', 'security', 'content', 'admin', 'agency', 'tools' ) as $tab ) {
			$admin[] = '/wp-admin/admin.php?page=wpe-tuo-settings&tab=' . $tab;
		}

		// The same pages with every module off: what WordPress logs by itself.
		$this->set_modules( array() );
		$this->new_debug_log();
		$this->visit( $visitor, $admin, false );
		$baseline = self::kinds( $this->new_debug_log() );

		$this->all_on();
		$offset_log = $this->new_debug_log();
		$this->visit( $visitor, $admin, true );
		$log = substr( $this->new_debug_log(), strlen( $offset_log ) );

		$lines = $this->plugin_lines( $log );
		$this->assertSame( '', $lines, "The plugin wrote to the debug log:\n" . $lines );
		$extra = array_diff( self::kinds( $log ), $baseline );
		$this->assertSame( array(), array_values( $extra ), "With the modules on, WordPress logged:\n" . implode( "\n", $extra ) );
	}

	public function test_maintenance_on_with_everything_else(): void {
		$this->all_on( array( 'maintenance' ) );
		$this->assertSame( 503, $this->get( '/' )->status );
		$this->assertSame( 503, $this->get( '/hello-test/' )->status );
		$this->assertSame( 200, $this->get( '/wp-login.php' )->status );

		$cookies = $this->login_cookies( 'admin' );
		$this->assertSame( 200, $this->get( '/', array(), $cookies )->status );
		$this->assertSame( 200, $this->get( '/wp-admin/', array(), $cookies )->status );

		$lines = $this->plugin_lines( $this->new_debug_log() );
		$this->assertSame( '', $lines, "The plugin wrote to the debug log:\n" . $lines );
	}
}
