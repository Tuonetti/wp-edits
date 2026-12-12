<?php
declare(strict_types=1);

namespace Tuonetti\WPEdits\Tests\Http;

final class LoginProtectionHttpTest extends HttpTestCase {

	protected function setUp(): void {
		parent::setUp();
		$this->set_modules( array( 'login_protection' ), array( 'login_protection' => array( 'log' => false ) ) );
		$this->wp( 'eval', '\Tuonetti\WPEdits\Modules\LoginProtection\Store::install();' );
		$this->wp( 'wp-edits', 'login', 'unlock', '--all' );
	}

	protected function tearDown(): void {
		$this->wp( 'wp-edits', 'login', 'unlock', '--all' );
		$this->set_modules( array() );
		parent::tearDown();
	}

	private function xmlrpc_blogs( string $password, string $ip ): Response {
		$body = '<?xml version="1.0"?><methodCall><methodName>wp.getUsersBlogs</methodName><params>'
			. '<param><value><string>admin</string></value></param>'
			. '<param><value><string>' . htmlspecialchars( $password ) . '</string></value></param>'
			. '</params></methodCall>';
		return $this->post(
			'/xmlrpc.php',
			$body,
			array(
				'Content-Type'          => 'text/xml',
				'X-Test-Remote-Addr'    => $ip,
			)
		);
	}

	private function users_me( string $password, string $ip ): Response {
		return $this->get(
			'/wp-json/wp/v2/users/me',
			array(
				'Authorization'      => 'Basic ' . base64_encode( 'admin:' . $password ),
				'X-Test-Remote-Addr' => $ip,
			)
		);
	}

	public function test_xmlrpc_and_application_passwords_count(): void {
		$this->assertStringContainsString( 'isAdmin', $this->xmlrpc_blogs( 'admin-test-password', '203.0.113.78' )->body, 'Works before any failure' );
		for ( $i = 0; $i < 5; $i++ ) {
			$this->xmlrpc_blogs( 'wrong', '203.0.113.78' );
		}
		$locked = $this->xmlrpc_blogs( 'admin-test-password', '203.0.113.78' );
		$this->assertStringContainsString( 'faultCode', $locked->body, 'The right password is refused while the address is locked' );

		// The five failures also slowed the admin account; start the second door clean.
		$this->wp( 'wp-edits', 'login', 'unlock', '--all' );
		$app = $this->wp( 'user', 'application-password', 'create', 'admin', 'login-test', '--porcelain' );
		try {
			$this->assertSame( 200, $this->users_me( $app, '203.0.113.79' )->status, 'Works before any failure' );
			for ( $i = 0; $i < 5; $i++ ) {
				$this->assertSame( 401, $this->users_me( 'wrong pass word', '203.0.113.79' )->status );
			}
			$this->assertSame( 401, $this->users_me( $app, '203.0.113.79' )->status, 'Locked after five wrong application passwords' );
		} finally {
			$this->wp( 'user', 'application-password', 'delete', 'admin', '--all' );
		}
	}

	public function test_unlock_cli_clears_rows(): void {
		$lock = static fn( string $ip ): string => '\Tuonetti\WPEdits\Modules\LoginProtection\Store::put( array( "kind" => "ip", "subject" => "' . $ip . '", "fails" => 0, "window_start" => time(), "locked_until" => time() + 900, "lock_count" => 1 ) );';
		$this->wp( 'eval', $lock( '203.0.113.90' ) . $lock( '203.0.113.91' ) );
		$this->assertStringContainsString( '203.0.113.90', $this->wp( 'wp-edits', 'login', 'unlock', '203.0.113.90' ) );
		$left = $this->wp( 'eval', 'echo wp_json_encode( array( \Tuonetti\WPEdits\Modules\LoginProtection\Store::get( "ip", "203.0.113.90" ), (bool) \Tuonetti\WPEdits\Modules\LoginProtection\Store::get( "ip", "203.0.113.91" ) ) );' );
		$this->assertSame( '[null,true]', $left );
		$this->wp( 'wp-edits', 'login', 'unlock', '--all' );
		$this->assertSame( 'null', $this->wp( 'eval', 'echo wp_json_encode( \Tuonetti\WPEdits\Modules\LoginProtection\Store::get( "ip", "203.0.113.91" ) );' ) );
		$this->assertNotSame( 0, $this->wp_result( 'wp-edits', 'login', 'unlock' )['code'], 'Nothing named: refuses' );
	}
}
