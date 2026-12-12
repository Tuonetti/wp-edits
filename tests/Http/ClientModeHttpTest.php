<?php
declare(strict_types=1);

namespace Tuonetti\WPEdits\Tests\Http;

/**
 * Client mode on a real site: the allow-listed account can't be changed through the REST API
 * by a client admin, plugin screens are closed to them, and WP-CLI is never restricted.
 */
final class ClientModeHttpTest extends HttpTestCase {

	private string $app = '';

	private int $admin = 0;

	private int $listed = 0;

	private int $other = 0;

	private int $editor = 0;

	protected function setUp(): void {
		parent::setUp();
		$this->wp_result( 'user', 'delete', 'wpe-other-admin', '--yes' );
		$this->wp_result( 'user', 'delete', 'wpe-client-editor', '--yes' );
		$this->wp_result( 'user', 'delete', 'wpe-listed', '--yes' );
		$this->admin  = (int) $this->wp( 'user', 'get', 'admin', '--field=ID' );
		// The REST attempts target a throwaway listed account, so a regression can't delete the site's admin.
		$this->listed = (int) $this->wp( 'user', 'create', 'wpe-listed', 'listed@example.com', '--role=administrator', '--porcelain' );
		$this->other  = (int) $this->wp( 'user', 'create', 'wpe-other-admin', 'other-admin@example.com', '--role=administrator', '--porcelain' );
		$this->editor = (int) $this->wp( 'user', 'create', 'wpe-client-editor', 'client-editor@example.com', '--role=editor', '--porcelain' );
		$this->app    = $this->wp( 'user', 'application-password', 'create', 'wpe-other-admin', 'client-mode-test', '--porcelain' );
		$this->set_modules( array( 'client_mode' ), array( 'client_mode' => array( 'users' => array( $this->admin, $this->listed ) ) ) );
	}

	protected function tearDown(): void {
		$this->set_modules( array() );
		$this->wp_result( 'user', 'delete', 'wpe-other-admin', '--yes' );
		$this->wp_result( 'user', 'delete', 'wpe-client-editor', '--yes' );
		$this->wp_result( 'user', 'delete', 'wpe-listed', '--yes' );
		parent::tearDown();
	}

	/**
	 * @return array<string, string>
	 */
	private function as_other(): array {
		return array( 'Authorization' => 'Basic ' . base64_encode( 'wpe-other-admin:' . $this->app ) );
	}

	public function test_rest_cannot_delete_or_edit_allowlisted_user(): void {
		$email = $this->wp( 'user', 'get', 'wpe-listed', '--field=user_email' );

		$delete = $this->delete( "/wp-json/wp/v2/users/{$this->listed}?reassign={$this->other}&force=true", $this->as_other() );
		$this->assertSame( 403, $delete->status, $delete->body );
		$edit = $this->post( "/wp-json/wp/v2/users/{$this->listed}", array( 'email' => 'taken-over@example.com' ), $this->as_other() );
		$this->assertSame( 403, $edit->status, $edit->body );
		$demote = $this->post( "/wp-json/wp/v2/users/{$this->listed}", array( 'roles' => array( 'subscriber' ) ), $this->as_other() );
		$this->assertSame( 403, $demote->status, $demote->body );
		$app = $this->post( "/wp-json/wp/v2/users/{$this->listed}/application-passwords", array( 'name' => 'backdoor' ), $this->as_other() );
		$this->assertSame( 403, $app->status, $app->body );

		$this->assertSame( (string) $this->listed, $this->wp( 'user', 'get', 'wpe-listed', '--field=ID' ) );
		$this->assertSame( $email, $this->wp( 'user', 'get', 'wpe-listed', '--field=user_email' ) );
		$this->assertSame( 'administrator', $this->wp( 'user', 'get', 'wpe-listed', '--field=roles' ) );
		$this->assertSame( '0', $this->wp( 'user', 'application-password', 'list', 'wpe-listed', '--format=count' ) );

		$control = $this->post( "/wp-json/wp/v2/users/{$this->editor}", array( 'first_name' => 'Kaisa' ), $this->as_other() );
		$this->assertSame( 200, $control->status, 'The client admin still manages other users: ' . $control->body );
	}

	/**
	 * WordPress refused the screen, with 403 or wp_die's 500. Its message is "not allowed";
	 * WordPress 7.2 says "does not exist" for a menu page the user cannot see.
	 */
	private function assert_refused( Response $response, string $path ): void {
		$this->assertGreaterThanOrEqual( 403, $response->status, $path );
		$this->assertMatchesRegularExpression( '/not allowed|does not exist/', $response->body, $path );
		$this->assertStringNotContainsString( 'class="wpe-tuo-form"', $response->body, $path );
	}

	public function test_plugin_screens_and_wp_edits_closed_to_non_listed_admin(): void {
		$other = $this->login_cookies( 'wpe-other-admin' );
		$admin = $this->login_cookies( 'admin' );
		foreach ( array( '/wp-admin/plugins.php', '/wp-admin/plugin-install.php', '/wp-admin/theme-install.php', '/wp-admin/admin.php?page=wpe-tuo-settings' ) as $path ) {
			$this->assert_refused( $this->get( $path, array(), $other ), $path );
		}
		$this->assertSame( 200, $this->get( '/wp-admin/plugins.php', array(), $admin )->status );
		$this->assertSame( 200, $this->get( '/wp-admin/admin.php?page=wpe-tuo-settings', array(), $admin )->status );
		$this->assertSame( 200, $this->get( '/wp-admin/options-general.php', array(), $other )->status, 'Clients keep their settings' );
	}

	public function test_wp_cli_unrestricted(): void {
		$this->assertSame( 'true', $this->wp( '--user=wpe-other-admin', 'eval', 'var_export( current_user_can( "activate_plugins" ) );' ) );
		$this->assertSame( 'true', $this->wp( '--user=wpe-other-admin', 'eval', 'var_export( current_user_can( "edit_user", ' . $this->listed . ' ) );' ) );
	}
}
