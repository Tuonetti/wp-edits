<?php
declare(strict_types=1);

namespace Tuonetti\WPEdits\Tests\Http;

/**
 * A site that ran 1.1.0 keeps behaving the same after the update to 2.0.
 *
 * 1.1.0 itself (the public release commit) runs as a second plugin folder on the test site,
 * with the same option; then 2.0 takes over and the first request maps the option.
 */
final class UpgradeFromRealInstallTest extends HttpTestCase {

	/** The 1.1.0 release commit. */
	private const LEGACY_COMMIT = 'cc3e2739655a453b164c650663dcfc9203c4943c';

	private const LEGACY_SLUG = 'wp-edits-legacy-110';

	private const KEY = 'realsitekey123456789';

	/**
	 * @return array<string, mixed>
	 */
	private static function legacy_option(): array {
		return array(
			'features'         => array(
				'coming_soon'       => 1,
				'restrict_rest_api' => 1,
				'performance'       => 1,
				'remove_comments'   => 0,
			),
			'feature_settings' => array(
				'coming_soon'       => array(
					'access_key'       => self::KEY,
					'cookie_days'      => 7,
					'bypass_logged_in' => 0,
				),
				'restrict_rest_api' => array( 'mode' => 'logged_in' ),
				'performance'       => array(
					'heartbeat'          => 'default',
					'heartbeat_interval' => 120,
					'post_revisions'     => '5',
				),
			),
		);
	}

	protected function tearDown(): void {
		$this->wp_result( 'plugin', 'deactivate', self::LEGACY_SLUG . '/wp-edits-by-tuonetti.php' );
		$this->wp_result( 'plugin', 'activate', 'wp-edits-by-tuonetti' );
		$this->wp_result( 'option', 'delete', 'wpe_tuo_options_1x' );
		$this->set_modules( array() );
		$this->wp_result( 'eval', 'update_option( "wpe_tuo_db_version", WPE_TUO_VERSION );' );
		parent::tearDown();
	}

	/**
	 * Unpack 1.1.0 into the test site's plugins folder; '' when this checkout lacks the commit
	 * (the public repository's history starts later).
	 */
	private function install_legacy(): string {
		$dir = self::$env['site_dir'] . '/wp-content/plugins/' . self::LEGACY_SLUG;
		if ( is_file( $dir . '/wp-edits-by-tuonetti.php' ) ) {
			return $dir;
		}
		$root = dirname( __DIR__, 2 );
		if ( 0 !== $this->shell( array( 'git', '-C', $root, 'cat-file', '-e', self::LEGACY_COMMIT . '^{commit}' ) ) ) {
			return '';
		}
		if ( ! is_dir( $dir ) && ! mkdir( $dir, 0755, true ) ) {
			return '';
		}
		$code = $this->shell( array( 'bash', '-c', 'git -C "$1" archive --format=tar "$2" | tar -x -C "$3"', 'archive', $root, self::LEGACY_COMMIT, $dir ) );
		return 0 === $code && is_file( $dir . '/wp-edits-by-tuonetti.php' ) ? $dir : '';
	}

	/**
	 * @param list<string> $cmd Command.
	 */
	private function shell( array $cmd ): int {
		$proc = proc_open( $cmd, array( 1 => array( 'file', '/dev/null', 'w' ), 2 => array( 'file', '/dev/null', 'w' ) ), $pipes );
		return is_resource( $proc ) ? proc_close( $proc ) : 1;
	}

	private function store_legacy_option(): void {
		$this->wp( 'option', 'update', 'wpe_tuo_options', (string) json_encode( self::legacy_option() ), '--format=json' );
		$this->wp( 'option', 'update', 'wpe_tuo_db_version', '1.1.0' );
	}

	/** The 1.1.0 access cookie (name => value) that following the access link set. */
	private function legacy_cookie(): array {
		$unlock = $this->get( '/?access=' . self::KEY );
		foreach ( $unlock->headers['set-cookie'] ?? array() as $line ) {
			if ( 1 === preg_match( '/^(wpe_cs_access)=([^;]+)/', $line, $m ) ) {
				return array( $m[1] => $m[2] );
			}
		}
		return array();
	}

	/**
	 * What a visitor, a visitor with the access cookie and an administrator see.
	 *
	 * @param array<string, string> $cookie The 1.1.0 access cookie.
	 * @return array<string, mixed>
	 */
	private function behaviour( array $cookie ): array {
		$rest = $this->get( '/wp-json/wp/v2/posts' );
		$dash = $this->get( '/wp-admin/index.php', array(), $this->login_cookies( 'admin' ) );
		return array(
			'visitor'          => $this->get( '/' )->status,
			'visitor_cookie'   => $this->get( '/', array(), $cookie )->status,
			'rest_refused'     => 200 !== $rest->status && ! str_contains( $rest->body, 'Hello test' ),
			'admin_dashboard'  => $dash->status,
			'heartbeat_120'    => 1 === preg_match( '/heartbeatSettings\s*=\s*\{[^}]*"interval":\s*"?120/', $dash->body ),
		);
	}

	public function test_real_1_1_0_site_behaves_the_same_after_update(): void {
		if ( '' === $this->install_legacy() ) {
			if ( '1' === getenv( 'WPE_TUO_REQUIRE_LEGACY' ) ) {
				$this->fail( 'The 1.1.0 commit is not in this checkout: check out with full history.' );
			}
			$this->markTestSkipped( 'The 1.1.0 commit is not in this checkout.' );
		}
		$this->wp( 'plugin', 'deactivate', 'wp-edits-by-tuonetti' );
		$this->wp( 'plugin', 'activate', self::LEGACY_SLUG . '/wp-edits-by-tuonetti.php' );
		$this->store_legacy_option();

		$cookie = $this->legacy_cookie();
		$this->assertNotSame( array(), $cookie, '1.1.0 set its access cookie' );
		$before = $this->behaviour( $cookie );
		$this->assertSame(
			array(
				'visitor'         => 503,
				'visitor_cookie'  => 200,
				'rest_refused'    => true,
				'admin_dashboard' => 200,
				'heartbeat_120'   => true,
			),
			$before,
			'1.1.0 as it runs today'
		);

		$this->wp( 'plugin', 'deactivate', self::LEGACY_SLUG . '/wp-edits-by-tuonetti.php' );
		$this->wp( 'plugin', 'activate', 'wp-edits-by-tuonetti' );
		$this->assertSame( $before, $this->behaviour( $cookie ), '2.0 behaves the same, and the 1.1.0 access cookie still works' );

		$export = json_decode( $this->wp( 'wp-edits', 'settings', 'export' ), true );
		$this->assertIsArray( $export );
		foreach ( array( 'maintenance', 'rest_access', 'heartbeat_autosave', 'admin_branding' ) as $id ) {
			$this->assertTrue( $export['modules'][ $id ] ?? false, $id );
		}
		$this->assertSame( 'logged_in', $export['settings']['rest_access']['mode'] );
		$this->assertArrayNotHasKey( 'access_key', $export['settings']['maintenance'], 'Exports never hold secrets' );
		$this->assertSame( self::legacy_option(), json_decode( $this->wp( 'option', 'get', 'wpe_tuo_options_1x', '--format=json' ), true ) );
	}

	public function test_restore_1x_cli_puts_the_old_settings_back(): void {
		$this->store_legacy_option();
		$this->assertSame( 503, $this->get( '/' )->status, 'The first request maps the 1.1.0 option' );
		$this->assertSame( 'true', $this->wp( 'eval', 'var_export( \Tuonetti\WPEdits\Options::is_on( "maintenance" ) );' ) );

		$this->wp( 'wp-edits', 'upgrade', 'restore-1x' );
		// Read without loading 2.0, which would map the option again on load (as the command says).
		$this->assertSame( self::legacy_option(), json_decode( $this->wp( '--skip-plugins=wp-edits-by-tuonetti', 'option', 'get', 'wpe_tuo_options', '--format=json' ), true ) );
		$this->assertSame( '1.1.0', $this->wp( '--skip-plugins=wp-edits-by-tuonetti', 'option', 'get', 'wpe_tuo_db_version' ) );
	}
}
