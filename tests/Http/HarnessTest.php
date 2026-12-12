<?php
declare(strict_types=1);

namespace Tuonetti\WPEdits\Tests\Http;

final class HarnessTest extends HttpTestCase {

	public function test_site_answers_and_fake_remote_addr_works(): void {
		$this->assertSame( 200, $this->get( '/' )->status );
		$this->assertSame( 'ok', $this->wp( 'eval', 'echo "ok";' ) );
		$r = $this->get( '/?wpe_test_echo_ip=1', array( 'X-Test-Remote-Addr' => '203.0.113.9' ) );
		$this->assertStringContainsString( '203.0.113.9', $r->body );
	}
}
