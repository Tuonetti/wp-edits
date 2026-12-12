<?php
declare(strict_types=1);

namespace Tuonetti\WPEdits\Tests\Modules;

use Tuonetti\WPEdits\Options;
use Tuonetti\WPEdits\Settings;
use Tuonetti\WPEdits\Tests\TestCase;

final class HeaderFooterCodeTest extends TestCase {

	private const ID = 'header_footer_code';

	private const CODE = array(
		'head'   => '<meta name="wpe-test" content="head">',
		'body'   => '<div id="wpe-test-body"></div>',
		'footer' => '<script>/* wpe-test-footer */</script>',
	);

	/**
	 * @param array<string, mixed> $settings Settings.
	 */
	private function on( array $settings ): void {
		foreach ( array( 'wp_head', 'wp_body_open', 'wp_footer' ) as $hook ) {
			remove_all_actions( $hook );
		}
		$this->set_modules( array( self::ID ), array( self::ID => $settings ) );
		$this->boot( self::ID );
	}

	/** What a hook prints. */
	private function printed( string $hook ): string {
		ob_start();
		do_action( $hook );
		return (string) ob_get_clean();
	}

	public function test_outputs_in_three_places(): void {
		$this->on( self::CODE + array( 'skip_admins' => false ) );
		wp_set_current_user( 0 );
		$this->assertStringContainsString( self::CODE['head'], $this->printed( 'wp_head' ) );
		$this->assertStringContainsString( self::CODE['body'], $this->printed( 'wp_body_open' ) );
		$this->assertStringContainsString( self::CODE['footer'], $this->printed( 'wp_footer' ) );
		$this->assertStringNotContainsString( self::CODE['footer'], $this->printed( 'wp_head' ), 'Each box in its own place' );
	}

	public function test_skipped_for_admins_when_set(): void {
		$admin  = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$editor = self::factory()->user->create( array( 'role' => 'editor' ) );
		$this->on( self::CODE + array( 'skip_admins' => true ) );

		wp_set_current_user( $admin );
		$this->assertStringNotContainsString( self::CODE['head'], $this->printed( 'wp_head' ) );
		$this->assertStringNotContainsString( self::CODE['footer'], $this->printed( 'wp_footer' ) );
		wp_set_current_user( $editor );
		$this->assertStringContainsString( self::CODE['head'], $this->printed( 'wp_head' ) );

		$this->on( self::CODE + array( 'skip_admins' => false ) );
		wp_set_current_user( $admin );
		$this->assertStringContainsString( self::CODE['head'], $this->printed( 'wp_head' ) );
	}

	public function test_change_refused_without_unfiltered_html(): void {
		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$this->set_modules( array( self::ID ), array( self::ID => array( 'head' => '<!-- before -->' ) ) );

		// As on multisite, where only super admins may post unfiltered HTML.
		$deny = static function ( $caps, $cap ) {
			return 'unfiltered_html' === $cap ? array( 'do_not_allow' ) : $caps;
		};
		add_filter( 'map_meta_cap', $deny, 10, 2 );
		$result = Settings::save_module( self::ID, true, array( 'head' => '<script>evil()</script>' ), $admin );
		$this->assertWPError( $result );
		$this->assertSame( '<!-- before -->', Options::settings( self::ID )['head'] );
		$this->assertTrue( Settings::save_module( self::ID, true, array( 'head' => '<!-- before -->', 'skip_admins' => false ), $admin ), 'Other settings may change' );
		$this->assertFalse( Options::settings( self::ID )['skip_admins'] );

		remove_filter( 'map_meta_cap', $deny, 10 );
		$this->assertTrue( Settings::save_module( self::ID, true, array( 'head' => '<!-- after -->' ), $admin ) );
		$this->assertSame( '<!-- after -->', Options::settings( self::ID )['head'] );

		$other = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$this->set_modules(
			array( self::ID, 'client_mode' ),
			array(
				self::ID      => array( 'head' => '<!-- after -->' ),
				'client_mode' => array( 'users' => array( $admin ) ),
			)
		);
		$catalog = require dirname( __DIR__, 3 ) . '/modules/header_footer_code/module.php';
		$changed = array( 'head' => '<!-- other -->' ) + Options::settings( self::ID );
		$this->assertWPError( call_user_func( $catalog['normalize'], $changed, $other, true ), 'Client mode: only the allow-list' );
		$this->assertIsArray( call_user_func( $catalog['normalize'], $changed, $admin, true ) );
		$this->assertWPError( call_user_func( $catalog['normalize'], $changed, 0, true ), 'Actor 0 outside WP-CLI' );
	}

	public function test_php_is_printed_not_run(): void {
		$this->on(
			array(
				'head'        => '<?php echo 7*6; ?>',
				'skip_admins' => false,
			)
		);
		wp_set_current_user( 0 );
		$out = $this->printed( 'wp_head' );
		$this->assertStringContainsString( '<?php echo 7*6; ?>', $out );
		$this->assertStringNotContainsString( '42', $out );
	}
}
