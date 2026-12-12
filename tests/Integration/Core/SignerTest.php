<?php
declare(strict_types=1);

namespace Tuonetti\WPEdits\Tests\Core;

use Tuonetti\WPEdits\Signer;
use Tuonetti\WPEdits\Tests\TestCase;

final class SignerTest extends TestCase {

	public function test_round_trip(): void {
		$token = Signer::sign( 'preview', '42' );
		$this->assertMatchesRegularExpression( '/^0\.[0-9a-f]{64}$/', $token );
		$this->assertTrue( Signer::verify( 'preview', '42', $token ) );
		$later = Signer::sign( 'preview', '42', time() + 60 );
		$this->assertTrue( Signer::verify( 'preview', '42', $later ) );
	}

	public function test_other_purpose_fails(): void {
		$this->assertFalse( Signer::verify( 'probe', '42', Signer::sign( 'preview', '42' ) ) );
	}

	public function test_tampered_payload_fails(): void {
		$token = Signer::sign( 'preview', '42', time() + 60 );
		$this->assertFalse( Signer::verify( 'preview', '43', $token ) );
		[ $expires, $mac ] = explode( '.', $token );
		$this->assertFalse( Signer::verify( 'preview', '42', ( (int) $expires + 3600 ) . '.' . $mac ), 'Expiry is signed too' );
	}

	public function test_expired_token_fails(): void {
		$this->assertFalse( Signer::verify( 'preview', '42', Signer::sign( 'preview', '42', time() - 1 ) ) );
	}

	public function test_malformed_tokens_fail(): void {
		foreach ( array( '', '.', 'abc', '1.zz', str_repeat( 'a', 5000 ), '0.' . str_repeat( 'A', 64 ), ' 0.' . str_repeat( 'a', 64 ), '-1.' . str_repeat( 'a', 64 ) ) as $bad ) {
			$this->assertFalse( Signer::verify( 'preview', '42', $bad ), 'Accepted: ' . substr( $bad, 0, 20 ) );
		}
	}

	public function test_payload_and_expiry_cannot_be_shifted(): void {
		$token = Signer::sign( 'p', '1|2', 0 );
		$this->assertFalse( Signer::verify( 'p', '1', $token ) );
		$this->assertFalse( Signer::verify( 'p|1', '2', $token ) );
	}
}
