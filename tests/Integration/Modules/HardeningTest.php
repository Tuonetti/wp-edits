<?php
declare(strict_types=1);

namespace Tuonetti\WPEdits\Tests\Modules;

use Tuonetti\WPEdits\Admin\Fields;
use Tuonetti\WPEdits\ModuleIndex;
use Tuonetti\WPEdits\Options;
use Tuonetti\WPEdits\Settings;
use Tuonetti\WPEdits\Tests\TestCase;

final class HardeningTest extends TestCase {

	private const ID = 'hardening';

	/** Everything at its quietest; tests switch on what they check. */
	private const NONE = array(
		'no_file_editor' => false,
		'xmlrpc'         => 'on',
		'app_passwords'  => 'on',
		'hide_version'   => false,
		'remember_days'  => 0,
	);

	/**
	 * @param array<string, mixed> $settings Settings over NONE.
	 */
	private function boot_with( array $settings ): void {
		$this->set_modules( array( self::ID ), array( self::ID => $settings + self::NONE ) );
		$this->boot( self::ID );
	}

	public function test_file_editor_off(): void {
		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin );
		$this->boot_with( array() );
		$this->assertTrue( current_user_can( 'edit_plugins' ), 'Left alone when unticked' );
		$this->boot_with( array( 'no_file_editor' => true ) );
		foreach ( array( 'edit_plugins', 'edit_themes', 'edit_files' ) as $cap ) {
			$this->assertFalse( current_user_can( $cap ), $cap );
		}
		$this->assertTrue( current_user_can( 'activate_plugins' ) );
		$this->assertTrue( current_user_can( 'install_plugins' ) );
	}

	public function test_app_password_modes(): void {
		$admin  = self::factory()->user->get_object_by_id( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$author = self::factory()->user->get_object_by_id( self::factory()->user->create( array( 'role' => 'author' ) ) );
		$expect = array(
			'on'     => array( true, true, true ),
			'admins' => array( true, true, false ),
			'off'    => array( false, false, false ),
		);
		foreach ( $expect as $mode => [ $site, $for_admin, $for_author ] ) {
			$this->_restore_hooks();
			$this->_backup_hooks();
			// The test site has no HTTPS; WordPress would say no to everyone.
			add_filter( 'wp_is_application_passwords_available', '__return_true', 1 );
			$this->boot_with( array( 'app_passwords' => $mode ) );
			$this->assertSame( $site, wp_is_application_passwords_available(), $mode );
			$this->assertSame( $for_admin, wp_is_application_passwords_available_for_user( $admin ), "{$mode} admin" );
			$this->assertSame( $for_author, wp_is_application_passwords_available_for_user( $author ), "{$mode} author" );
		}
	}

	public function test_version_hidden_everywhere(): void {
		$loader_filters = static fn(): array => array(
			has_filter( 'script_loader_src' ) ? count( $GLOBALS['wp_filter']['script_loader_src']->callbacks, COUNT_RECURSIVE ) : 0,
			has_filter( 'style_loader_src' ) ? count( $GLOBALS['wp_filter']['style_loader_src']->callbacks, COUNT_RECURSIVE ) : 0,
		);
		$before         = $loader_filters();
		$this->boot_with( array( 'hide_version' => true ) );
		foreach ( array( 'html', 'xhtml', 'atom', 'rss2', 'rdf', 'comment', 'export' ) as $type ) {
			ob_start();
			the_generator( $type );
			$this->assertSame( '', trim( (string) ob_get_clean() ), $type ); // the_generator() always adds a line break.
		}
		$this->assertFalse( has_action( 'wp_head', 'wp_generator' ) );
		// ?ver= on assets is the Version strings module's job.
		$this->assertSame( $before, $loader_filters() );
	}

	public function test_remember_me_days(): void {
		$this->boot_with( array( 'remember_days' => 3 ) );
		$this->assertSame( 3 * DAY_IN_SECONDS, apply_filters( 'auth_cookie_expiration', 14 * DAY_IN_SECONDS, 1, true ) );
		$this->assertSame( 2 * DAY_IN_SECONDS, apply_filters( 'auth_cookie_expiration', 2 * DAY_IN_SECONDS, 1, false ) );
		$this->_restore_hooks();
		$this->_backup_hooks();
		$this->boot_with( array( 'remember_days' => 1 ) );
		$this->assertSame( DAY_IN_SECONDS, apply_filters( 'auth_cookie_expiration', 2 * DAY_IN_SECONDS, 1, false ), 'Never longer than "remember me"' );
		$this->_restore_hooks();
		$this->_backup_hooks();
		$this->boot_with( array() );
		$this->assertSame( 14 * DAY_IN_SECONDS, apply_filters( 'auth_cookie_expiration', 14 * DAY_IN_SECONDS, 1, true ), '0 keeps WordPress\'s 14 days' );
	}

	public function test_xmlrpc_modes(): void {
		$methods = array(
			'pingback.ping'                    => 'a',
			'pingback.extensions.getPingbacks' => 'b',
			'wp.getUsersBlogs'                 => 'c',
			'system.listMethods'               => 'd',
		);
		$this->boot_with( array( 'xmlrpc' => 'no_pingbacks' ) );
		$this->assertSame( array( 'wp.getUsersBlogs', 'system.listMethods' ), array_keys( apply_filters( 'xmlrpc_methods', $methods ) ) );
		$this->assertArrayNotHasKey( 'X-Pingback', apply_filters( 'wp_headers', array( 'X-Pingback' => 'x' ) ) );
		$this->assertNotFalse( has_action( 'wp_head', 'rsd_link' ), 'RSD stays for XML-RPC clients' );

		$this->_restore_hooks();
		$this->_backup_hooks();
		$this->boot_with( array( 'xmlrpc' => 'off' ) );
		$this->assertSame( array(), apply_filters( 'xmlrpc_methods', $methods ) );
		$this->assertArrayNotHasKey( 'X-Pingback', apply_filters( 'wp_headers', array( 'X-Pingback' => 'x' ) ) );
		$this->assertFalse( has_action( 'wp_head', 'rsd_link' ) );
		$this->assertFalse( has_action( 'wp_head', 'pingback_header' ) );
	}

	public function test_card_recommends_pingbacks_off_when_jetpack_is_active(): void {
		add_filter( 'pre_option_active_plugins', static fn() => array( 'jetpack/jetpack.php' ) );
		$this->set_modules( array( self::ID ) );
		ob_start();
		Fields::card( self::ID, ModuleIndex::get( self::ID ), Settings::catalogue( self::ID ), true, Options::settings( self::ID ) );
		$html = (string) ob_get_clean();
		$this->assertStringContainsString( 'Jetpack', $html );
		$this->assertStringContainsString( 'Pingbacks off', $html );
	}
}
