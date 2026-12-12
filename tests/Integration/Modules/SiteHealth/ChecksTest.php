<?php
declare(strict_types=1);

namespace Tuonetti\WPEdits\Tests\Modules\SiteHealth;

use Tuonetti\WPEdits\Modules\SiteHealth\Runner;
use Tuonetti\WPEdits\Tests\TestCase;

/**
 * Every check against its limits, from facts handed in, so nothing here reads the
 * real server or makes a request.
 */
final class ChecksTest extends TestCase {

	private const NOW = 1796644800; // 2026-12-07 12:00:00 UTC.

	/**
	 * Facts for a healthy site.
	 *
	 * @return array<string, mixed>
	 */
	public static function healthy(): array {
		return array(
			'loopback'    => 'ok',
			'panel'       => null,
			'managed'     => null,
			'server'      => 'apache',
			'https'       => true,
			'hosted'      => false,
			'env_type'    => 'production',
			'now'         => self::NOW,
			'php'         => array(
				'version'             => '8.4.1',
				'memory_limit'        => '256M',
				'max_execution_time'  => 30,
				'upload_max_filesize' => '64M',
				'post_max_size'       => '64M',
				'display_errors'      => '0',
				'opcache'             => true,
				'webp'                => true,
				'avif'                => true,
				'missing_extensions'  => array(),
			),
			'db'          => array(
				'server'      => 'mariadb',
				'version'     => '11.4',
				'not_utf8mb4' => array(),
				'largest'     => array( array( 'wp_posts', 2097152 ) ),
			),
			'cron'        => array(
				'visitor' => false,
				'overdue' => 0,
			),
			'disk'        => array(
				'free'             => 50.0,
				'total'            => 100.0,
				'uploads_writable' => true,
			),
			'smtp'        => array( 'FluentSMTP' ),
			'admin_user'  => false,
			'file_editor' => false,
			'uploads_php' => 'blocked',
			'xmlrpc_off'  => false,
			'net'         => array(
				'ttfb_fresh'      => 200,
				'ttfb_cached'     => 50,
				'http_version'    => '2',
				'compression'     => true,
				'asset_cache'     => 31536000,
				'cert_expires'    => self::NOW + 60 * DAY_IN_SECONDS,
				'debug_log'       => false,
				'uploads_listing' => false,
				'xmlrpc'          => false,
			),
		);
	}

	/**
	 * @param array<string, mixed> $over Facts to change; nested arrays merge.
	 * @return array<string, mixed>
	 */
	public static function facts( array $over ): array {
		$facts = array_replace_recursive( self::healthy(), $over );
		foreach ( $over as $key => $value ) {
			// A list replaces the healthy list instead of merging into it.
			if ( is_array( $value ) && array_is_list( $value ) ) {
				$facts[ $key ] = $value;
			} elseif ( is_array( $value ) ) {
				foreach ( $value as $inner => $inner_value ) {
					if ( is_array( $inner_value ) && array_is_list( $inner_value ) ) {
						$facts[ $key ][ $inner ] = $inner_value;
					}
				}
			}
		}
		return $facts;
	}

	/**
	 * @return array<string, array{0: string, 1: array<string, mixed>, 2: string}>
	 */
	public static function limits(): array {
		$day = DAY_IN_SECONDS;
		// 8.3 ends 2027-12-31: 183 days left on 2027-07-01, 182 on 2027-07-02.
		$jul_1 = 1814443200; // 2027-07-01 12:00:00 UTC.
		return array(
			'eol 8.2 24 days left'      => array( 'php_eol', array( 'php' => array( 'version' => '8.2.29' ) ), 'recommended' ),
			'eol 8.3 a year left'       => array( 'php_eol', array( 'php' => array( 'version' => '8.3.6' ) ), 'good' ),
			'eol 183 days left'         => array( 'php_eol', array( 'php' => array( 'version' => '8.3.6' ), 'now' => $jul_1 ), 'good' ),
			'eol 182 days left'         => array( 'php_eol', array( 'php' => array( 'version' => '8.3.6' ), 'now' => $jul_1 + $day ), 'recommended' ),
			'eol last day'              => array( 'php_eol', array( 'php' => array( 'version' => '8.2.1' ), 'now' => 1798718400 ), 'recommended' ), // 2026-12-31 12:00 UTC.
			'eol day after'             => array( 'php_eol', array( 'php' => array( 'version' => '8.2.1' ), 'now' => 1798718400 + $day ), 'critical' ),
			'eol older than the table'  => array( 'php_eol', array( 'php' => array( 'version' => '8.1.30' ) ), 'critical' ),
			'eol newer than the table'  => array( 'php_eol', array( 'php' => array( 'version' => '8.6.0' ) ), 'good' ),
			'memory 256M'               => array( 'php_memory', array( 'php' => array( 'memory_limit' => '256M' ) ), 'good' ),
			'memory 255M'               => array( 'php_memory', array( 'php' => array( 'memory_limit' => '255M' ) ), 'recommended' ),
			'memory 128M'               => array( 'php_memory', array( 'php' => array( 'memory_limit' => '128M' ) ), 'recommended' ),
			'memory 127M'               => array( 'php_memory', array( 'php' => array( 'memory_limit' => '127M' ) ), 'critical' ),
			'memory unlimited'          => array( 'php_memory', array( 'php' => array( 'memory_limit' => '-1' ) ), 'good' ),
			'memory 1G'                 => array( 'php_memory', array( 'php' => array( 'memory_limit' => '1G' ) ), 'good' ),
			'time 29'                   => array( 'php_time', array( 'php' => array( 'max_execution_time' => 29 ) ), 'recommended' ),
			'time 30'                   => array( 'php_time', array( 'php' => array( 'max_execution_time' => 30 ) ), 'good' ),
			'time 0 is unlimited'       => array( 'php_time', array( 'php' => array( 'max_execution_time' => 0 ) ), 'good' ),
			'time 1'                    => array( 'php_time', array( 'php' => array( 'max_execution_time' => 1 ) ), 'recommended' ),
			'upload 32M'                => array( 'php_upload', array( 'php' => array( 'upload_max_filesize' => '32M', 'post_max_size' => '32M' ) ), 'good' ),
			'upload 31M'                => array( 'php_upload', array( 'php' => array( 'upload_max_filesize' => '31M' ) ), 'recommended' ),
			'post 31M'                  => array( 'php_upload', array( 'php' => array( 'post_max_size' => '31M' ) ), 'recommended' ),
			'post 0 is unlimited'       => array( 'php_upload', array( 'php' => array( 'post_max_size' => '0' ) ), 'good' ),
			'opcache off'               => array( 'php_opcache', array( 'php' => array( 'opcache' => false ) ), 'recommended' ),
			'opcache on'                => array( 'php_opcache', array(), 'good' ),
			'no webp'                   => array( 'php_image', array( 'php' => array( 'webp' => false ) ), 'recommended' ),
			'webp'                      => array( 'php_image', array( 'php' => array( 'avif' => false ) ), 'good' ),
			'intl missing'              => array( 'php_extensions', array( 'php' => array( 'missing_extensions' => array( 'intl' ) ) ), 'recommended' ),
			'extensions all there'      => array( 'php_extensions', array(), 'good' ),
			'errors shown, production'  => array( 'php_display_errors', array( 'php' => array( 'display_errors' => '1' ) ), 'critical' ),
			'errors On, production'     => array( 'php_display_errors', array( 'php' => array( 'display_errors' => 'On' ) ), 'critical' ),
			'errors shown, staging'     => array( 'php_display_errors', array( 'php' => array( 'display_errors' => '1' ) , 'env_type' => 'staging' ), 'good' ),
			'errors to stderr'          => array( 'php_display_errors', array( 'php' => array( 'display_errors' => 'stderr' ) ), 'good' ),
			'errors hidden'             => array( 'php_display_errors', array(), 'good' ),
			'mariadb 10.6 ended'        => array( 'db_version', array( 'db' => array( 'version' => '10.6' ) ), 'recommended' ),
			'mariadb 10.11'             => array( 'db_version', array( 'db' => array( 'version' => '10.11' ) ), 'good' ),
			'mysql 8.0 ended'           => array( 'db_version', array( 'db' => array( 'server' => 'mysql', 'version' => '8.0' ) ), 'recommended' ),
			'mysql 8.4'                 => array( 'db_version', array( 'db' => array( 'server' => 'mysql', 'version' => '8.4' ) ), 'good' ),
			'mysql newer than table'    => array( 'db_version', array( 'db' => array( 'server' => 'mysql', 'version' => '26.10' ) ), 'good' ),
			'mysql older than table'    => array( 'db_version', array( 'db' => array( 'server' => 'mysql', 'version' => '5.1' ) ), 'recommended' ),
			'db version unreadable'     => array( 'db_version', array( 'db' => array( 'version' => null ) ), 'unknown' ),
			'latin1 table'              => array( 'db_charset', array( 'db' => array( 'not_utf8mb4' => array( 'wp_old' ) ) ), 'recommended' ),
			'all utf8mb4'               => array( 'db_charset', array(), 'good' ),
			'charset unreadable'        => array( 'db_charset', array( 'db' => array( 'not_utf8mb4' => null ) ), 'unknown' ),
			'ttfb 600'                  => array( 'ttfb', array( 'net' => array( 'ttfb_fresh' => 600 ) ), 'good' ),
			'ttfb 601'                  => array( 'ttfb', array( 'net' => array( 'ttfb_fresh' => 601 ) ), 'recommended' ),
			'ttfb 1500'                 => array( 'ttfb', array( 'net' => array( 'ttfb_fresh' => 1500 ) ), 'recommended' ),
			'ttfb 1501'                 => array( 'ttfb', array( 'net' => array( 'ttfb_fresh' => 1501 ) ), 'critical' ),
			'ttfb not measured'         => array( 'ttfb', array( 'net' => array( 'ttfb_fresh' => null ) ), 'unknown' ),
			'http 1.1'                  => array( 'http_features', array( 'net' => array( 'http_version' => '1.1' ) ), 'recommended' ),
			'http 3'                    => array( 'http_features', array( 'net' => array( 'http_version' => '3' ) ), 'good' ),
			'no compression'            => array( 'http_features', array( 'net' => array( 'compression' => false ) ), 'recommended' ),
			'assets cached an hour'     => array( 'http_features', array( 'net' => array( 'asset_cache' => 3600 ) ), 'recommended' ),
			'assets cached a week'      => array( 'http_features', array( 'net' => array( 'asset_cache' => 7 * $day ) ), 'good' ),
			'cert 14 days'              => array( 'certificate', array( 'net' => array( 'cert_expires' => self::NOW + 14 * $day ) ), 'good' ),
			'cert under 14 days'        => array( 'certificate', array( 'net' => array( 'cert_expires' => self::NOW + 14 * $day - 1 ) ), 'recommended' ),
			'cert expired'              => array( 'certificate', array( 'net' => array( 'cert_expires' => self::NOW - 1 ) ), 'critical' ),
			'no https'                  => array( 'certificate', array( 'https' => false ), 'unknown' ),
			'visitor cron'              => array( 'cron', array( 'cron' => array( 'visitor' => true ) ), 'recommended' ),
			'cron an hour late'         => array( 'cron', array( 'cron' => array( 'overdue' => 3600 ) ), 'good' ),
			'cron over an hour late'    => array( 'cron', array( 'cron' => array( 'overdue' => 3601 ) ), 'recommended' ),
			'disk 10% free'             => array( 'disk', array( 'disk' => array( 'free' => 10.0 ) ), 'good' ),
			'disk 9.9% free'            => array( 'disk', array( 'disk' => array( 'free' => 9.9 ) ), 'recommended' ),
			'disk 3% free'              => array( 'disk', array( 'disk' => array( 'free' => 3.0 ) ), 'recommended' ),
			'disk 2.9% free'            => array( 'disk', array( 'disk' => array( 'free' => 2.9 ) ), 'critical' ),
			'uploads not writable'      => array( 'disk', array( 'disk' => array( 'uploads_writable' => false ) ), 'critical' ),
			'disk unreadable'           => array( 'disk', array( 'disk' => array( 'free' => null ) ), 'unknown' ),
			'no smtp plugin'            => array( 'email', array( 'smtp' => array() ), 'recommended' ),
			'smtp plugin'               => array( 'email', array(), 'good' ),
			'public debug.log'          => array( 'exposure_debug_log', array( 'net' => array( 'debug_log' => true ) ), 'critical' ),
			'no public debug.log'       => array( 'exposure_debug_log', array(), 'good' ),
			'uploads listed'            => array( 'exposure_uploads_listing', array( 'net' => array( 'uploads_listing' => true ) ), 'recommended' ),
			'uploads not listed'        => array( 'exposure_uploads_listing', array(), 'good' ),
			'xmlrpc answers'            => array( 'exposure_xmlrpc', array( 'net' => array( 'xmlrpc' => true ) ), 'recommended' ),
			'xmlrpc refused'            => array( 'exposure_xmlrpc', array(), 'good' ),
			'xmlrpc off by hardening'   => array( 'exposure_xmlrpc', array( 'xmlrpc_off' => true, 'net' => array( 'xmlrpc' => null ) ), 'good' ),
			'user admin'                => array( 'exposure_admin_user', array( 'admin_user' => true ), 'recommended' ),
			'no user admin'             => array( 'exposure_admin_user', array(), 'good' ),
			'file editor on'            => array( 'exposure_file_editor', array( 'file_editor' => true ), 'recommended' ),
			'file editor off'           => array( 'exposure_file_editor', array(), 'good' ),
			'php runs in uploads'       => array( 'exposure_php_in_uploads', array( 'uploads_php' => 'open' ), 'recommended' ),
			'php blocked in uploads'    => array( 'exposure_php_in_uploads', array(), 'good' ),
			'nginx: verify on server'   => array( 'exposure_php_in_uploads', array( 'uploads_php' => 'unknown', 'server' => 'nginx' ), 'unknown' ),
		);
	}

	/**
	 * @dataProvider limits
	 * @param string               $id       Check id.
	 * @param array<string, mixed> $over     Facts to change.
	 * @param string               $expected Expected status.
	 */
	public function test_each_check_thresholds( string $id, array $over, string $expected ): void {
		$check = Runner::check( $id );
		$this->assertNotNull( $check, "No check {$id}" );
		$result = $check->run( self::facts( $over ) );
		$this->assertSame( $id, $result->id );
		$this->assertSame( $expected, $result->status, $result->label . ' / ' . $result->description );
		$this->assertNotSame( '', $result->label );
	}

	public function test_every_check_is_covered_and_good_on_a_healthy_site(): void {
		$covered = array_unique( array_column( self::limits(), 0 ) );
		$ids     = array();
		foreach ( Runner::checks() as $check ) {
			$ids[] = $check->id();
			$this->assertSame( 'good', $check->run( self::healthy() )->status, $check->id() );
		}
		sort( $covered );
		sort( $ids );
		$this->assertSame( $ids, array_values( $covered ) );
		$this->assertCount( 22, $ids );
	}

	public function test_blocked_loopback_is_unknown_not_critical(): void {
		$facts = self::facts(
			array(
				'loopback' => 'challenge',
				'net'      => array(
					'ttfb_fresh'      => 5000,
					'debug_log'       => true,
					'uploads_listing' => true,
					'xmlrpc'          => true,
					'cert_expires'    => self::NOW - 1,
					'http_version'    => '1.1',
				),
			)
		);
		$network = array();
		foreach ( Runner::checks() as $check ) {
			if ( $check->network() ) {
				$network[] = $check->id();
				$this->assertSame( 'unknown', $check->run( $facts )->status, $check->id() );
			}
		}
		sort( $network );
		$this->assertSame( array( 'certificate', 'exposure_debug_log', 'exposure_uploads_listing', 'exposure_xmlrpc', 'http_features', 'ttfb' ), $network );
	}

	public function test_missing_php_facts_are_unknown(): void {
		$facts = self::healthy();
		unset( $facts['php'] );
		foreach ( array( 'php_eol', 'php_memory', 'php_time', 'php_upload', 'php_opcache', 'php_image', 'php_extensions', 'php_display_errors' ) as $id ) {
			$this->assertSame( 'unknown', Runner::check( $id )->run( $facts )->status, $id );
		}
	}

	public function test_host_level_checks(): void {
		$host = array();
		foreach ( Runner::checks() as $check ) {
			if ( $check->run( self::healthy() )->host_level ) {
				$host[] = $check->id();
			}
		}
		sort( $host );
		$this->assertSame( array( 'db_version', 'php_eol', 'php_memory', 'php_time', 'ttfb' ), $host );
	}

	public function test_largest_tables_listed_as_information(): void {
		$result = Runner::check( 'db_version' )->run( self::healthy() );
		$this->assertStringContainsString( 'wp_posts', $result->description );
		$this->assertStringContainsString( '2 MB', $result->description );
	}
}
