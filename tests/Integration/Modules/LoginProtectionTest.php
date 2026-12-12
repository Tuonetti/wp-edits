<?php
declare(strict_types=1);

namespace Tuonetti\WPEdits\Tests\Modules;

use Tuonetti\WPEdits\Modules\LoginProtection\Limiter;
use Tuonetti\WPEdits\Modules\LoginProtection\Logger;
use Tuonetti\WPEdits\Modules\LoginProtection\Store;
use Tuonetti\WPEdits\Settings;
use Tuonetti\WPEdits\Tests\TestCase;

final class LoginProtectionTest extends TestCase {

	private const ID = 'login_protection';

	private const PASSWORD = 'correct-horse-battery';

	/** @var array<string, mixed> */
	private array $server = array();

	private int $victim;

	public function set_up(): void {
		parent::set_up();
		$this->server = $_SERVER;
		Store::install();
		Store::delete_all();
		$this->victim = self::factory()->user->create(
			array(
				'user_login' => 'victim',
				'user_pass'  => self::PASSWORD,
				'role'       => 'administrator',
			)
		);
	}

	public function tear_down(): void {
		$_SERVER = $this->server;
		unset( $_POST['user_login'], $_REQUEST['user_login'], $_REQUEST['redirect_to'] );
		parent::tear_down();
	}

	/**
	 * @param array<string, mixed> $settings Settings.
	 */
	private function boot_with( array $settings = array() ): void {
		$this->set_modules( array( self::ID ), array( self::ID => $settings + array( 'log' => false ) ) );
		$this->boot( self::ID );
	}

	/**
	 * Log in as wp-login.php would, from an address.
	 *
	 * @param array<string, string> $headers Extra $_SERVER values.
	 * @return \WP_User|\WP_Error
	 */
	private function login( string $user, string $password, string $ip = '203.0.113.9', array $headers = array() ): \WP_User|\WP_Error {
		$_SERVER['REMOTE_ADDR'] = $ip;
		unset( $_SERVER['HTTP_X_FORWARDED_FOR'], $_SERVER['HTTP_CF_CONNECTING_IP'] );
		foreach ( $headers as $key => $value ) {
			$_SERVER[ $key ] = $value;
		}
		return wp_authenticate( $user, $password );
	}

	/**
	 * @return array<string, int>|null
	 */
	private function row( string $kind, string $subject ): ?array {
		return Store::get( $kind, $subject );
	}

	public function test_five_failures_in_15_minutes_lock_the_ip_for_15_minutes(): void {
		$this->boot_with();
		for ( $i = 0; $i < 4; $i++ ) {
			$this->login( 'victim', 'wrong' );
		}
		$this->assertNull( Limiter::is_blocked( '203.0.113.9', 'someone' ) );
		$this->login( 'victim', 'wrong' );
		$left = Limiter::is_blocked( '203.0.113.9', 'someone' );
		$this->assertNotNull( $left );
		$this->assertEqualsWithDelta( Limiter::LOCK_BASE, $left, 5 );
		$this->assertNull( Limiter::is_blocked( '203.0.113.10', 'someone' ), 'Other addresses are not affected' );
	}

	public function test_lock_doubles_and_caps_at_24_hours(): void {
		$this->boot_with();
		foreach ( array( 900, 1800, 3600 ) as $expected ) {
			for ( $i = 0; $i < Limiter::MAX_FAILS; $i++ ) {
				Limiter::fail( '203.0.113.9', 'nobody' );
			}
			$row = $this->row( 'ip', '203.0.113.9' );
			$this->assertEqualsWithDelta( time() + $expected, $row['locked_until'], 5 );
			Store::put( array( 'locked_until' => time() - 1 ) + $row );
		}
		Store::put( array( 'lock_count' => 20 ) + $this->row( 'ip', '203.0.113.9' ) );
		for ( $i = 0; $i < Limiter::MAX_FAILS; $i++ ) {
			Limiter::fail( '203.0.113.9', 'nobody' );
		}
		$this->assertEqualsWithDelta( time() + Limiter::LOCK_MAX, $this->row( 'ip', '203.0.113.9' )['locked_until'], 5 );
	}

	public function test_correct_password_refused_while_locked(): void {
		$this->boot_with();
		for ( $i = 0; $i < Limiter::MAX_FAILS; $i++ ) {
			$this->login( 'nobody-' . $i, 'wrong' );
		}
		$before = $this->row( 'ip', '203.0.113.9' );
		$result = $this->login( 'victim', self::PASSWORD );
		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'wpe_tuo_locked', $result->get_error_code() );
		$this->assertSame( $before, $this->row( 'ip', '203.0.113.9' ), 'A refused attempt is not counted again' );
		$this->assertInstanceOf( \WP_User::class, $this->login( 'victim', self::PASSWORD, '198.51.100.20' ) );
	}

	public function test_username_slowed_not_locked_and_known_ip_exempt(): void {
		$this->boot_with();
		for ( $i = 1; $i <= Limiter::MAX_FAILS; $i++ ) {
			$this->login( 'victim', 'wrong', '192.0.2.' . $i );
		}
		$left = Limiter::is_blocked( '192.0.2.200', 'victim' );
		$this->assertNotNull( $left );
		$this->assertLessThanOrEqual( Limiter::USER_SLOW_BASE, $left );
		$this->assertNull( Limiter::is_blocked( '192.0.2.200', 'someone-else' ), 'The address itself is not locked' );
		for ( $i = 1; $i <= Limiter::MAX_FAILS; $i++ ) {
			$this->assertSame( 0, (int) ( $this->row( 'ip', '192.0.2.' . $i )['locked_until'] ?? 0 ) );
		}

		update_user_meta( $this->victim, Limiter::KNOWN_META, array( wp_hash( '198.51.100.7' ) => time() - DAY_IN_SECONDS ) );
		$this->assertNull( Limiter::is_blocked( '198.51.100.7', 'victim' ), 'An address that signed in recently is exempt' );
		$this->assertInstanceOf( \WP_User::class, $this->login( 'victim', self::PASSWORD, '198.51.100.7' ) );
		$this->assertNotNull( Limiter::is_blocked( '192.0.2.200', 'victim' ), 'Still slowed for other addresses' );

		Limiter::success( $this->victim, '198.51.100.7' );
		$this->assertCount( 1, (array) get_user_meta( $this->victim, Limiter::KNOWN_META, true ) );
	}

	public function test_never_locks_proxy_or_loopback_address(): void {
		$this->boot_with( array( 'trusted_proxies' => array( '198.51.100.0/24' ) ) );
		foreach ( array( '127.0.0.1', '198.51.100.5' ) as $ip ) {
			for ( $i = 0; $i < 10; $i++ ) {
				$this->login( 'victim', 'wrong', $ip );
			}
			$this->assertSame( 0, (int) ( $this->row( 'ip', $ip )['locked_until'] ?? 0 ), $ip );
			$this->assertNull( Limiter::is_blocked( $ip, 'someone' ), $ip );
		}
		$this->assertNotNull( Limiter::is_blocked( '127.0.0.1', 'victim' ), 'Username slowing still applies' );
		$this->assertGreaterThan( 0, (int) get_option( 'wpe_tuo_login_shared' )['count'] );
	}

	public function test_shared_address_never_becomes_known(): void {
		$this->boot_with();
		Limiter::success( $this->victim, '127.0.0.1' );
		$this->assertSame( array(), array_filter( (array) get_user_meta( $this->victim, Limiter::KNOWN_META, true ) ), 'A shared address is not remembered' );
		for ( $i = 0; $i < 10; $i++ ) {
			$this->login( 'victim', 'wrong', '127.0.0.1' );
		}
		$this->assertNotNull( Limiter::is_blocked( '127.0.0.1', 'victim' ), 'Attackers behind the same shared address are still slowed' );

		update_user_meta( $this->victim, Limiter::KNOWN_META, array( wp_hash( '127.0.0.1' ) => time() ) );
		$this->assertNotNull( Limiter::is_blocked( '127.0.0.1', 'victim' ), 'Even one remembered before this release' );
	}

	public function test_allow_ips_never_locked(): void {
		$this->boot_with( array( 'allow_ips' => array( '203.0.113.0/24' ) ) );
		for ( $i = 0; $i < 10; $i++ ) {
			$this->login( 'nobody', 'wrong', '203.0.113.50' );
		}
		$this->assertNull( Limiter::is_blocked( '203.0.113.50', 'nobody' ) );
	}

	public function test_forged_forwarded_header_does_not_choose_the_locked_ip(): void {
		$this->boot_with();
		for ( $i = 0; $i < Limiter::MAX_FAILS; $i++ ) {
			$this->login( 'nobody', 'wrong', '203.0.113.9', array( 'HTTP_X_FORWARDED_FOR' => '198.51.100.1' ) );
		}
		$this->assertNotNull( Limiter::is_blocked( '203.0.113.9', 'nobody' ) );
		$this->assertNull( $this->row( 'ip', '198.51.100.1' ) );
	}

	public function test_same_message_for_wrong_user_and_wrong_password(): void {
		$this->boot_with();
		$no_user   = $this->login( 'no-such-user', 'wrong', '192.0.2.1' );
		$bad_pass  = $this->login( 'victim', 'wrong', '192.0.2.2' );
		$bad_email = $this->login( 'nobody@example.com', 'wrong', '192.0.2.3' );
		$this->assertSame( 'invalid_username', $no_user->get_error_code() );
		$this->assertSame( 'incorrect_password', $bad_pass->get_error_code() );
		$this->assertSame( $no_user->get_error_message(), $bad_pass->get_error_message() );
		$this->assertSame( $no_user->get_error_message(), $bad_email->get_error_message() );
		$this->assertStringNotContainsString( 'victim', $bad_pass->get_error_message() );
	}

	public function test_lost_password_does_not_reveal_accounts(): void {
		$this->boot_with();
		$GLOBALS['pagenow'] = 'wp-login.php';
		$this->assertStringEndsWith( 'wp-login.php?checkemail=confirm', $this->redirect_of( static fn() => retrieve_password( 'nobody@example.com' ) ) );
		$this->assertInstanceOf( \WP_Error::class, retrieve_password( '' ), 'An empty form still says so' );
	}

	public function test_log_line_format(): void {
		$this->assertMatchesRegularExpression( '/^Authentication failure for admin from 203\.0\.113\.9$/', Logger::line( 'failure', 'admin', '203.0.113.9' ) );
		$this->assertMatchesRegularExpression( '/^Blocked authentication attempt for admin from 203\.0\.113\.9$/', Logger::line( 'blocked', 'admin', '203.0.113.9' ) );
		$line = Logger::line( 'failure', "ad\nmin\x07" . str_repeat( 'x', 100 ), '203.0.113.9' );
		$this->assertDoesNotMatchRegularExpression( '/[\x00-\x1F\x7F]/', $line );
		$this->assertMatchesRegularExpression( '/^Authentication failure for admin(x{55}) from 203\.0\.113\.9$/', $line );
	}

	public function test_table_created_on_turn_on_and_purged_rows(): void {
		global $wpdb;
		$wpdb->query( 'DROP TABLE IF EXISTS ' . Store::table() ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		delete_option( Store::VERSION_OPTION );
		$this->assertFalse( $this->table_exists() );
		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin );
		$this->set_modules( array() );
		$this->assertTrue( Settings::save_module( self::ID, true, array(), $admin ) );
		$this->assertTrue( $this->table_exists() );
		$this->assertNotFalse( wp_next_scheduled( Store::PURGE_EVENT ) );

		$old = time() - 3 * DAY_IN_SECONDS;
		Store::put(
			array(
				'kind'         => 'ip',
				'subject'      => '203.0.113.1',
				'fails'        => 2,
				'window_start' => $old,
				'locked_until' => $old,
				'lock_count'   => 1,
			)
		);
		Store::put(
			array(
				'kind'         => 'ip',
				'subject'      => '203.0.113.2',
				'fails'        => 1,
				'window_start' => time(),
				'locked_until' => 0,
				'lock_count'   => 0,
			)
		);
		$this->assertSame( 1, Store::purge() );
		$this->assertNull( Store::get( 'ip', '203.0.113.1' ) );
		$this->assertNotNull( Store::get( 'ip', '203.0.113.2' ) );

		$this->assertTrue( Settings::save_module( self::ID, false, array(), $admin ) );
		$this->assertFalse( wp_next_scheduled( Store::PURGE_EVENT ) );
		$this->assertTrue( $this->table_exists(), 'The table stays until the plugin is uninstalled' );
	}

	/**
	 * The test library turns CREATE TABLE into a temporary table, which SHOW TABLES does not list.
	 */
	private function table_exists(): bool {
		global $wpdb;
		$wpdb->suppress_errors( true );
		$count = $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Store::table() ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$wpdb->suppress_errors( false );
		return null !== $count;
	}
}
