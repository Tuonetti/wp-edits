<?php
declare(strict_types=1);

namespace Tuonetti\WPEdits\Tests\Core;

use Tuonetti\WPEdits\ModuleIndex;
use Tuonetti\WPEdits\Modules\LoginProtection\Store;
use Tuonetti\WPEdits\Options;
use Tuonetti\WPEdits\Settings;
use Tuonetti\WPEdits\Tests\TestCase;
use Tuonetti\WPEdits\Upgrade;

final class UpgradeTest extends TestCase {

	/** Modules on after every upgrade, whatever 1.1.0 had. */
	private const ALWAYS_ON = array( 'admin_branding', 'site_health' );

	public function set_up(): void {
		parent::set_up();
		delete_option( 'wpe_tuo_options' );
		delete_option( Upgrade::VERSION_OPTION );
		delete_option( Upgrade::BACKUP_OPTION );
	}

	/**
	 * @return array<string, array{string}>
	 */
	public static function fixtures(): array {
		$out = array();
		foreach ( glob( dirname( __DIR__, 2 ) . '/fixtures/legacy/*.json' ) ?: array() as $file ) {
			if ( ! str_ends_with( $file, '.expected.json' ) ) {
				$out[ basename( $file, '.json' ) ] = array( $file );
			}
		}
		return $out;
	}

	/**
	 * @return array<mixed>
	 */
	private static function json( string $file ): array {
		return (array) json_decode( (string) file_get_contents( $file ), true, 64, JSON_THROW_ON_ERROR );
	}

	/**
	 * Sort associative arrays by key, keep lists in order.
	 *
	 * @param mixed $value Value.
	 * @return mixed
	 */
	private static function canonical( mixed $value ): mixed {
		if ( ! is_array( $value ) ) {
			return $value;
		}
		$value = array_map( array( self::class, 'canonical' ), $value );
		if ( ! array_is_list( $value ) ) {
			ksort( $value );
		}
		return $value;
	}

	/**
	 * Every mapped setting is one the 2.0 module accepts, and every on module exists or is on the always-on list.
	 *
	 * @param array<mixed> $mapped Upgrade::map_1x() result.
	 */
	private function assertValid20( array $mapped ): void {
		$this->assertSame( array( 'modules', 'settings' ), array_keys( $mapped ) );
		foreach ( $mapped['modules'] as $id => $on ) {
			$this->assertTrue( $on, $id );
			$this->assertTrue( null !== ModuleIndex::get( $id ) || in_array( $id, self::ALWAYS_ON, true ), "Unknown module {$id}" );
		}
		foreach ( $mapped['settings'] as $id => $settings ) {
			$this->assertIsArray( $settings, $id );
			$checked = Settings::validate( $id, $settings );
			$this->assertNotWPError( $checked, $id . ': ' . ( is_wp_error( $checked ) ? $checked->get_error_message() : '' ) );
			$this->assertSame( self::canonical( $settings ), self::canonical( $checked ), "{$id} keeps its values through validation" );
		}
		$this->assertSame( $mapped, Options::normalise( $mapped ), 'Already in the stored shape' );
	}

	/**
	 * @dataProvider fixtures
	 */
	public function test_each_fixture_maps_to_expected( string $file ): void {
		$expected = self::json( substr( $file, 0, -5 ) . '.expected.json' );
		$mapped   = Upgrade::map_1x( self::json( $file ) );
		$this->assertSame( self::canonical( $expected ), self::canonical( $mapped ) );
		$this->assertValid20( $mapped );
	}

	public function test_nothing_off_turns_on(): void {
		$sources = array(
			'maintenance'        => array( 'coming_soon' ),
			'rest_access'        => array( 'restrict_rest_api' ),
			'hardening'          => array( 'disable_xmlrpc', 'security_hardening' ),
			'user_privacy'       => array( 'security_hardening' ),
			'duplicate_posts'    => array( 'duplicate_post' ),
			'content_tweaks'     => array( 'excerpt_length', 'year_shortcode' ),
			'media_filenames'    => array( 'force_lowercase_uploads' ),
			'heartbeat_autosave' => array( 'performance' ),
			'frontend_cleanup'   => array( 'performance', 'remove_bloat' ),
			'admin_cleanup'      => array( 'remove_bloat' ),
			'comments_off'       => array( 'remove_comments' ),
			'svg_uploads'        => array( 'svg_support' ),
		);
		foreach ( self::fixtures() as $name => [ $file ] ) {
			$old    = self::json( $file );
			$mapped = Upgrade::map_1x( $old );
			foreach ( array_keys( $mapped['modules'] ) as $id ) {
				if ( in_array( $id, self::ALWAYS_ON, true ) ) {
					continue;
				}
				$this->assertArrayHasKey( $id, $sources, "{$name}: {$id} has no 1.1.0 source" );
				$was_on = array_filter( $sources[ $id ], static fn( $feature ) => ! empty( $old['features'][ $feature ] ) );
				$this->assertNotEmpty( $was_on, "{$name}: {$id} is on although its 1.1.0 feature was off" );
			}
		}
	}

	public function test_migration_is_idempotent(): void {
		update_option( 'wpe_tuo_options', self::json( dirname( __DIR__, 2 ) . '/fixtures/legacy/typical-client.json' ) );
		update_option( Upgrade::VERSION_OPTION, '1.1.0' );
		Upgrade::maybe_upgrade();
		$first  = get_option( 'wpe_tuo_options' );
		$backup = get_option( Upgrade::BACKUP_OPTION );
		Upgrade::maybe_upgrade();
		$this->assertSame( $first, get_option( 'wpe_tuo_options' ) );
		$this->assertSame( $backup, get_option( Upgrade::BACKUP_OPTION ) );
		$this->assertSame( WPE_TUO_VERSION, get_option( Upgrade::VERSION_OPTION ) );

		// A 2.0 option with the version missing (restored database, say) is not mapped again.
		delete_option( Upgrade::VERSION_OPTION );
		Upgrade::maybe_upgrade();
		$this->assertSame( $first, get_option( 'wpe_tuo_options' ) );
	}

	/**
	 * @return array<string, array{mixed}>
	 */
	public static function malformed(): array {
		return array(
			'string'               => array( 'x' ),
			'false'                => array( false ),
			'features null'        => array( array( 'features' => null ) ),
			'settings not array'   => array( array( 'feature_settings' => array( 'coming_soon' => 's' ) ) ),
			'unknown ids'          => array(
				array(
					'features'         => array(
						'teleport'    => 1,
						'coming_soon' => 'yes',
					),
					'feature_settings' => array( 'teleport' => array( 'x' => 1 ) ),
				),
			),
			'plugin key and token' => array(
				array(
					'plugin'   => array( 'github_token' => 'not-a-real-token' ),
					'features' => array( 'excerpt_length' => 1 ),
				),
			),
			'numbers as strings'   => array(
				array(
					'features'         => array(
						'coming_soon'    => '1',
						'excerpt_length' => '1',
						'performance'    => '1',
					),
					'feature_settings' => array(
						'coming_soon'    => array(
							'access_key'  => array( 'nested' ),
							'cookie_days' => '120',
						),
						'excerpt_length' => array( 'length' => '9999' ),
						'performance'    => array(
							'heartbeat'          => 'sometimes',
							'heartbeat_interval' => 'abc',
							'post_revisions'     => '-5',
						),
					),
				),
			),
		);
	}

	/**
	 * @dataProvider malformed
	 */
	public function test_malformed_legacy_shapes_do_not_fatal( mixed $old ): void {
		$mapped = Upgrade::map_1x( is_array( $old ) ? $old : array( 'raw' => $old ) );
		$this->assertValid20( $mapped );
		foreach ( self::ALWAYS_ON as $id ) {
			$this->assertTrue( $mapped['modules'][ $id ] ?? false, $id );
		}
		$this->assertStringNotContainsString( 'not-a-real-token', (string) wp_json_encode( $mapped ) );

		update_option( 'wpe_tuo_options', $old );
		update_option( Upgrade::VERSION_OPTION, '1.0.14' );
		Upgrade::maybe_upgrade();
		$this->assertSame( WPE_TUO_VERSION, get_option( Upgrade::VERSION_OPTION ) );
		$this->assertValid20( (array) get_option( 'wpe_tuo_options' ) );
	}

	public function test_numbers_as_strings_are_read(): void {
		$mapped = Upgrade::map_1x( self::malformed()['numbers as strings'][0] );
		$this->assertSame( 120, $mapped['settings']['maintenance']['cookie_days'] );
		$this->assertSame( '', $mapped['settings']['maintenance']['access_key'] );
		$this->assertSame( 500, $mapped['settings']['content_tweaks']['excerpt_length'], 'Clamped to the 2.0 range' );
		$this->assertSame( 'normal', $mapped['settings']['heartbeat_autosave']['heartbeat_front'], 'An unknown heartbeat mode keeps the default' );
		$this->assertSame( 60, $mapped['settings']['heartbeat_autosave']['interval'] );
		$this->assertSame( -1, $mapped['settings']['heartbeat_autosave']['revisions'] );
	}

	public function test_fresh_install_defaults(): void {
		Upgrade::maybe_upgrade();
		$this->assertSame(
			array(
				'modules'  => array(
					'admin_branding' => true,
					'site_health'    => true,
				),
				'settings' => array(),
			),
			get_option( 'wpe_tuo_options' )
		);
		$this->assertSame( WPE_TUO_VERSION, get_option( Upgrade::VERSION_OPTION ) );
		$this->assertFalse( get_option( Upgrade::BACKUP_OPTION ) );
	}

	public function test_backup_kept_and_restore_cli(): void {
		$old = self::json( dirname( __DIR__, 2 ) . '/fixtures/legacy/typical-client.json' );
		update_option( 'wpe_tuo_options', $old );
		update_option( Upgrade::VERSION_OPTION, '1.1.0' );
		Upgrade::maybe_upgrade();
		$this->assertSame( $old, get_option( Upgrade::BACKUP_OPTION ) );
		wp_cache_delete( 'alloptions', 'options' );
		$this->assertArrayNotHasKey( Upgrade::BACKUP_OPTION, wp_load_alloptions(), 'The backup is not autoloaded' );
		$this->assertTrue( Options::is_on( 'maintenance' ) );

		$this->assertTrue( Upgrade::restore_1x() );
		$this->assertSame( $old, get_option( 'wpe_tuo_options' ) );
		$this->assertSame( '1.1.0', get_option( Upgrade::VERSION_OPTION ) );

		delete_option( Upgrade::BACKUP_OPTION );
		$this->assertWPError( Upgrade::restore_1x() );
	}

	public function test_pre_1_1_0_gets_a_new_access_key_and_loses_the_token(): void {
		update_option(
			'wpe_tuo_options',
			array(
				'plugin'           => array( 'github_token' => 'not-a-real-token' ),
				'features'         => array( 'coming_soon' => 1 ),
				'feature_settings' => array( 'coming_soon' => array( 'access_key' => 'tuonetti-dev' ) ),
			)
		);
		update_option( Upgrade::VERSION_OPTION, '1.0.14' );
		Upgrade::maybe_upgrade();
		$key = Options::settings( 'maintenance' )['access_key'];
		$this->assertNotSame( 'tuonetti-dev', $key );
		$this->assertMatchesRegularExpression( '/^[a-z0-9]{20}$/', $key );
		$this->assertArrayNotHasKey( 'plugin', (array) get_option( Upgrade::BACKUP_OPTION ) );
	}

	public function test_uninstall_removes_everything(): void {
		global $wpdb;
		Store::install();
		update_option( 'wpe_tuo_options', array( 'modules' => array( 'maintenance' => true ) ) );
		update_option( 'wpe_tuo_held_mail', array( 1 ), false );
		update_option( 'external_updates-wp-edits-by-tuonetti', array( 'x' ) );
		set_transient( 'wpe_tuo_test', 1, 60 );
		$user = self::factory()->user->create();
		update_user_meta( $user, 'wpe_tuo_last_login', '2026-12-07' );
		$post = self::factory()->post->create();
		update_post_meta( $post, '_wpe_tuo_preview', array( 'x' ) );
		update_option( 'other_plugin_wpe_tuo_x', 'kept' );
		wp_schedule_event( time() + 3600, 'daily', 'wpe_tuo_db_cleanup' );
		wp_schedule_single_event( time() + 60, 'wpe_tuo_send_alerts' );

		if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
			define( 'WP_UNINSTALL_PLUGIN', 'wp-edits-by-tuonetti/wp-edits-by-tuonetti.php' );
		}
		include WPE_TUO_DIR . 'uninstall.php';
		wp_cache_flush();

		$like = $wpdb->esc_like( 'wpe_tuo_' ) . '%';
		$this->assertSame( '0', $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s", $like, '\_transient\_wpe\_tuo\_%', '\_transient\_timeout\_wpe\_tuo\_%' ) ) );
		$this->assertFalse( get_option( 'external_updates-wp-edits-by-tuonetti' ) );
		$this->assertSame( 'kept', get_option( 'other_plugin_wpe_tuo_x' ), 'Only our own prefix' );
		$this->assertSame( '0', $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->usermeta} WHERE meta_key LIKE %s", $like ) ) );
		$this->assertSame( '0', $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key LIKE %s", '\_wpe\_tuo\_%' ) ) );
		$this->assertNull( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->prefix . 'wpe_tuo_login' ) ) );
		$this->assertFalse( wp_next_scheduled( 'wpe_tuo_db_cleanup' ) );
		$this->assertFalse( wp_next_scheduled( 'wpe_tuo_send_alerts' ) );

		Store::install();
	}
}
