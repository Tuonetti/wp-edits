<?php
declare(strict_types=1);

namespace Tuonetti\WPEdits\Tests\Core;

use Tuonetti\WPEdits\RealIp;
use Tuonetti\WPEdits\Tests\TestCase;

final class RealIpTest extends TestCase {

	public function test_forged_forwarded_header_ignored_from_public_remote(): void {
		$server = array( 'REMOTE_ADDR' => '198.51.100.7', 'HTTP_X_FORWARDED_FOR' => '1.2.3.4' );
		$this->assertSame( '198.51.100.7', RealIp::client( $server ) );
		$this->assertSame( '198.51.100.7', RealIp::client( $server, 'forwarded' ) );
	}

	public function test_cloudflare_header_only_from_cloudflare_ranges(): void {
		$this->assertSame( '203.0.113.4', RealIp::client( array( 'REMOTE_ADDR' => '173.245.48.5', 'HTTP_CF_CONNECTING_IP' => '203.0.113.4' ) ) );
		$this->assertSame( '198.51.100.7', RealIp::client( array( 'REMOTE_ADDR' => '198.51.100.7', 'HTTP_CF_CONNECTING_IP' => '203.0.113.4' ) ) );
		$this->assertSame( '198.51.100.7', RealIp::client( array( 'REMOTE_ADDR' => '198.51.100.7', 'HTTP_CF_CONNECTING_IP' => '203.0.113.4' ), 'cloudflare' ) );
	}

	public function test_local_proxy(): void {
		$this->assertSame( '203.0.113.4', RealIp::client( array( 'REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_FORWARDED_FOR' => '203.0.113.4' ) ) );
		$this->assertSame( '203.0.113.4', RealIp::client( array( 'REMOTE_ADDR' => '10.0.0.2', 'HTTP_X_FORWARDED_FOR' => '198.51.100.9, 203.0.113.4' ) ), 'Right-most untrusted entry wins' );
	}

	public function test_chain_cloudflare_then_local_proxy(): void {
		$server = array(
			'REMOTE_ADDR'           => '127.0.0.1',
			'HTTP_X_FORWARDED_FOR'  => '203.0.113.4, 173.245.48.5',
			'HTTP_CF_CONNECTING_IP' => '203.0.113.4',
		);
		$this->assertSame( '203.0.113.4', RealIp::client( $server ) );
		$this->assertSame( '203.0.113.4', RealIp::client( $server, 'cloudflare' ) );
		unset( $server['HTTP_CF_CONNECTING_IP'] );
		$this->assertSame( '203.0.113.4', RealIp::client( $server ), 'Without the Cloudflare header the chain is walked' );
	}

	public function test_trusted_proxy_list(): void {
		$server = array( 'REMOTE_ADDR' => '198.51.100.7', 'HTTP_X_FORWARDED_FOR' => '203.0.113.4' );
		$this->assertSame( '203.0.113.4', RealIp::client( $server, 'auto', array( '198.51.100.0/24' ) ) );
		$this->assertSame( '198.51.100.7', RealIp::client( $server, 'auto', array( '198.51.101.0/24' ) ) );
	}

	public function test_ipv6_ranges(): void {
		$this->assertSame( '2001:db8::5', RealIp::client( array( 'REMOTE_ADDR' => '2400:cb00::1', 'HTTP_CF_CONNECTING_IP' => '2001:db8::5' ) ) );
		$this->assertSame( '2001:db8::5', RealIp::client( array( 'REMOTE_ADDR' => '::1', 'HTTP_X_FORWARDED_FOR' => '2001:db8::5' ) ) );
	}

	public function test_remote_addr_mode_ignores_headers(): void {
		$this->assertSame( '127.0.0.1', RealIp::client( array( 'REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_FORWARDED_FOR' => '203.0.113.4' ), 'remote_addr' ) );
	}

	public function test_garbage_headers_fall_back(): void {
		$this->assertSame( '127.0.0.1', RealIp::client( array( 'REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_FORWARDED_FOR' => 'unknown, <script>' ) ) );
		$this->assertSame( '127.0.0.1', RealIp::client( array( 'REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_FORWARDED_FOR' => '203.0.113.4, junk' ) ), 'Stops at the first entry it cannot read' );
		$this->assertSame( '173.245.48.5', RealIp::client( array( 'REMOTE_ADDR' => '173.245.48.5', 'HTTP_CF_CONNECTING_IP' => 'nope' ) ) );
		$this->assertSame( '0.0.0.0', RealIp::client( array() ) );
		$this->assertSame( '0.0.0.0', RealIp::client( array( 'REMOTE_ADDR' => 'x' ) ) );
	}

	public function test_mapped_ipv4_is_read_as_ipv4(): void {
		$this->assertSame( '203.0.113.4', RealIp::client( array( 'REMOTE_ADDR' => '::ffff:127.0.0.1', 'HTTP_X_FORWARDED_FOR' => '203.0.113.4' ) ) );
	}

	public function test_shared_addresses(): void {
		foreach ( array( '127.0.0.1', '10.0.0.2', '172.20.1.1', '192.168.1.25', '169.254.1.1', '::1', 'fd00::1', 'fe80::1', '173.245.48.5', '2606:4700::1' ) as $ip ) {
			$this->assertTrue( RealIp::is_shared_address( $ip ), $ip );
		}
		foreach ( array( '203.0.113.4', '198.51.100.7', '2001:db8::5', 'garbage' ) as $ip ) {
			$this->assertFalse( RealIp::is_shared_address( $ip ), $ip );
		}
		$this->assertTrue( RealIp::is_shared_address( '198.51.100.7', array( '198.51.100.7' ) ) );
	}

	public function test_local_means_not_cloudflare(): void {
		$this->assertTrue( RealIp::is_local( '127.0.0.1' ) );
		$this->assertTrue( RealIp::is_local( '192.168.1.25' ) );
		$this->assertFalse( RealIp::is_local( '173.245.48.5' ) );
		$this->assertFalse( RealIp::is_local( '203.0.113.4' ) );
	}

	public function test_in_range(): void {
		$this->assertTrue( RealIp::in_range( '10.1.2.3', '10.0.0.0/8' ) );
		$this->assertFalse( RealIp::in_range( '11.1.2.3', '10.0.0.0/8' ) );
		$this->assertTrue( RealIp::in_range( '2a06:98c7::1', '2a06:98c0::/29' ) );
		$this->assertFalse( RealIp::in_range( '2a06:98c8::1', '2a06:98c0::/29' ) );
		$this->assertFalse( RealIp::in_range( '10.1.2.3', '2a06:98c0::/29' ) );
		$this->assertFalse( RealIp::in_range( '10.1.2.3', '10.0.0.0/33' ) );
		$this->assertTrue( RealIp::in_range( '10.1.2.3', '10.1.2.3' ) );
	}

	public function test_update_script_writes_the_list_and_refuses_garbage(): void {
		$out = (string) tempnam( sys_get_temp_dir(), 'wpe-cf' );
		$run = static function ( string $dir ) use ( $out ): int {
			exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( WPE_TUO_DIR . 'scripts/update-cloudflare-ips.php' ) . ' --source-dir=' . escapeshellarg( $dir ) . ' --out=' . escapeshellarg( $out ) . ' 2>&1', $lines, $code );
			return $code;
		};
		$this->assertSame( 0, $run( WPE_TUO_DIR . 'tests/fixtures/cloudflare' ) );
		$this->assertSame( require WPE_TUO_DIR . 'src/data/cloudflare-ips.php', require $out, 'Shipped list matches the fixture copy of the published list' );
		$bad = sys_get_temp_dir() . '/wpe-cf-bad-' . wp_generate_password( 6, false );
		mkdir( $bad );
		file_put_contents( $bad . '/ips-v4', "173.245.48.0/20\n<html>\n" );
		file_put_contents( $bad . '/ips-v6', "2400:cb00::/32\n" );
		$before = (string) file_get_contents( $out );
		$this->assertSame( 1, $run( $bad ) );
		$this->assertSame( $before, (string) file_get_contents( $out ), 'A refused list writes nothing' );
		array_map( 'unlink', glob( $bad . '/*' ) );
		rmdir( $bad );
		unlink( $out );
	}
}
