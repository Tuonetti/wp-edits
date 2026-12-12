<?php
declare(strict_types=1);

namespace Tuonetti\WPEdits\Tests\Http;

final class XmlRpcTest extends HttpTestCase {

	private const LIST_METHODS = '<?xml version="1.0"?><methodCall><methodName>system.listMethods</methodName><params></params></methodCall>';

	protected function tearDown(): void {
		$this->set_modules( array() );
		parent::tearDown();
	}

	private function list_methods(): Response {
		return $this->post( '/xmlrpc.php', self::LIST_METHODS, array( 'Content-Type' => 'text/xml' ) );
	}

	public function test_xmlrpc_off_answers_403(): void {
		$this->set_modules( array( 'hardening' ), array( 'hardening' => array( 'xmlrpc' => 'off' ) ) );
		$response = $this->list_methods();
		$this->assertSame( 403, $response->status );
		$this->assertStringNotContainsString( 'methodResponse', $response->body );
		$this->assertSame( 403, $this->get( '/xmlrpc.php?rsd' )->status, 'The RSD document goes too' );
		$this->assertStringNotContainsString( 'PHP Notice', $this->new_debug_log(), 'The early refusal must not load translations before init' );
	}

	public function test_no_pingbacks_keeps_other_methods(): void {
		$this->set_modules( array( 'hardening' ), array( 'hardening' => array( 'xmlrpc' => 'no_pingbacks' ) ) );
		$response = $this->list_methods();
		$this->assertSame( 200, $response->status );
		$this->assertStringContainsString( 'wp.getUsersBlogs', $response->body );
		$this->assertStringNotContainsString( 'pingback.ping', $response->body );
		$this->assertStringNotContainsString( 'pingback.extensions.getPingbacks', $response->body );
	}
}
