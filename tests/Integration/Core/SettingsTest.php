<?php
declare(strict_types=1);

namespace Tuonetti\WPEdits\Tests\Core;

use Tuonetti\WPEdits\ModuleIndex;
use Tuonetti\WPEdits\Options;
use Tuonetti\WPEdits\Settings;
use Tuonetti\WPEdits\Tests\TestCase;

final class SettingsTest extends TestCase {

	private int $admin;

	public function set_up(): void {
		parent::set_up();
		$this->admin                  = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$GLOBALS['wpe_fixture_calls'] = array();
	}

	private function stored(): mixed {
		return get_option( Options::KEY );
	}

	public function test_catalogue_comes_through_the_index(): void {
		$this->assertSame( 'gamma', Settings::catalogue( 'gamma' )['id'] );
		$this->assertNull( Settings::catalogue( 'ghost' ) );
		$this->assertNull( Settings::catalogue( '../gamma' ) );
	}

	public function test_settings_merge_stored_over_defaults(): void {
		$this->set_modules( array(), array( 'gamma' => array( 'count' => 90, 'nope' => 1 ) ) );
		$settings = Options::settings( 'gamma' );
		$this->assertSame( 90, $settings['count'] );
		$this->assertSame( 'here', $settings['place'] );
		$this->assertArrayNotHasKey( 'nope', $settings );
	}

	public function test_stored_values_of_the_wrong_type_fall_back_to_defaults(): void {
		$this->set_modules( array(), array( 'gamma' => array( 'count' => '90', 'paths' => 'x', 'place' => 'there' ) ) );
		$settings = Options::settings( 'gamma' );
		$this->assertSame( 60, $settings['count'] );
		$this->assertSame( array(), $settings['paths'] );
		$this->assertSame( 'there', $settings['place'] );
	}

	public function test_save_turns_on_and_stores_validated_values(): void {
		$this->assertTrue( Settings::save_module( 'gamma', true, array( 'count' => '120', 'paths' => array( '/shop' ) ), $this->admin, true ) );
		$this->assertTrue( Options::is_on( 'gamma' ) );
		$this->assertSame( 120, Options::settings( 'gamma' )['count'] );
		$this->assertSame( array( '/shop' ), Options::settings( 'gamma' )['paths'] );
		$this->assertSame( array( 'normalize', 'install' ), $GLOBALS['wpe_fixture_calls'] );
	}

	public function test_turning_off_calls_uninstall_and_keeps_settings(): void {
		Settings::save_module( 'gamma', true, array( 'count' => 120 ), $this->admin, true );
		$GLOBALS['wpe_fixture_calls'] = array();
		$this->assertTrue( Settings::save_module( 'gamma', false, array(), $this->admin ) );
		$this->assertFalse( Options::is_on( 'gamma' ) );
		$this->assertSame( 120, Options::settings( 'gamma' )['count'] );
		$this->assertSame( array( 'normalize', 'uninstall' ), $GLOBALS['wpe_fixture_calls'] );
	}

	public function test_invalid_input_saves_nothing_for_that_module(): void {
		$this->set_modules( array( 'gamma' ), array( 'gamma' => array( 'count' => 100 ) ) );
		$before = $this->stored();
		$result = Settings::save_module( 'gamma', true, array( 'count' => 200, 'place' => 'everywhere' ), $this->admin, true );
		$this->assertWPError( $result );
		$this->assertSame( 'wpe_tuo_invalid_setting', $result->get_error_code() );
		$this->assertSame( $before, $this->stored() );
		$this->assertSame( array(), $GLOBALS['wpe_fixture_calls'] );
	}

	public function test_unknown_keys_refused(): void {
		$before = $this->stored();
		$result = Settings::save_module( 'gamma', true, array( 'nope' => 1 ), $this->admin, true );
		$this->assertWPError( $result );
		$this->assertSame( 'wpe_tuo_unknown_setting', $result->get_error_code() );
		$this->assertSame( $before, $this->stored() );
	}

	public function test_unknown_module_refused(): void {
		$before = $this->stored();
		$this->assertSame( 'wpe_tuo_unknown_module', Settings::save_module( 'ghost', true, array(), $this->admin )->get_error_code() );
		$this->assertSame( 'wpe_tuo_unknown_module', Settings::save_module( '../alpha', true, array(), $this->admin )->get_error_code() );
		$this->assertSame( $before, $this->stored() );
	}

	public function test_save_needs_manage_options(): void {
		$editor = self::factory()->user->create( array( 'role' => 'editor' ) );
		$before = $this->stored();
		$result = Settings::save_module( 'alpha', true, array(), $editor );
		$this->assertWPError( $result );
		$this->assertSame( 'wpe_tuo_forbidden', $result->get_error_code() );
		$this->assertSame( $before, $this->stored() );
	}

	public function test_actor_zero_outside_wp_cli_is_refused(): void {
		$before = $this->stored();
		$this->assertSame( 'wpe_tuo_forbidden', Settings::save_module( 'alpha', true, array(), 0 )->get_error_code() );
		$this->assertSame( 'wpe_tuo_forbidden', Settings::import( Settings::export(), 0 )->get_error_code() );
		$this->assertSame( $before, $this->stored() );
	}

	public function test_non_allowlisted_admin_refused_in_client_mode(): void {
		$this->set_modules( array( 'client_mode' ), array( 'client_mode' => array( 'users' => array( $this->admin ) ) ) );
		$other  = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$before = $this->stored();
		$this->assertSame( 'wpe_tuo_forbidden', Settings::save_module( 'alpha', true, array(), $other )->get_error_code() );
		$this->assertSame( $before, $this->stored() );
		$this->assertTrue( Settings::save_module( 'alpha', true, array(), $this->admin ) );
	}

	public function test_risky_module_needs_confirmation(): void {
		$before = $this->stored();
		$result = Settings::save_module( 'gamma', true, array(), $this->admin );
		$this->assertWPError( $result );
		$this->assertSame( 'wpe_tuo_needs_confirmation', $result->get_error_code() );
		$this->assertSame( $before, $this->stored() );
		$this->assertSame( array(), $GLOBALS['wpe_fixture_calls'] );
		$this->assertTrue( Settings::save_module( 'gamma', true, array(), $this->admin, true ) );
		$this->assertTrue( Settings::save_module( 'gamma', true, array( 'count' => 70 ), $this->admin ), 'Already on: no new confirmation' );
	}

	public function test_module_needing_newer_wordpress_cannot_be_turned_on(): void {
		$before = $this->stored();
		$this->assertSame( 'wpe_tuo_needs_newer_wp', Settings::save_module( 'delta', true, array(), $this->admin )->get_error_code() );
		$this->assertSame( $before, $this->stored() );
	}

	public function test_normalize_can_refuse(): void {
		$before = $this->stored();
		$this->assertSame( 'fixture_refuses', Settings::save_module( 'gamma', true, array( 'count' => 299 ), $this->admin, true )->get_error_code() );
		$this->assertSame( $before, $this->stored() );
	}

	public function test_export_never_contains_secrets(): void {
		$on       = array();
		$settings = array();
		foreach ( ModuleIndex::all() as $id => $entry ) {
			$on[] = $id;
			foreach ( $entry['secrets'] as $key ) {
				$settings[ $id ][ $key ] = 'SENTINEL-' . $id . '-' . $key;
			}
		}
		$this->set_modules( $on, $settings );
		$export = Settings::export();
		$json   = (string) wp_json_encode( $export );
		$this->assertStringNotContainsString( 'SENTINEL', $json );
		$this->assertSame( 'wp-edits-by-tuonetti', $export['plugin'] );
		$this->assertSame( WPE_TUO_VERSION, $export['version'] );
		$this->assertArrayNotHasKey( 'secret_key', $export['settings']['beta'] );
		$this->assertArrayNotHasKey( 'hook_url', $export['settings']['gamma'] );
		$this->assertTrue( $export['modules']['beta'] );
	}

	public function test_site_specific_settings_stay_out_of_exports_and_are_kept_on_import(): void {
		$this->set_modules(
			array(),
			array(
				'environment_badge' => array( 'production_url' => 'https://this-site.example' ),
				'client_mode'       => array( 'users' => array( $this->admin ) ),
			)
		);
		$this->assertSame( array( 'client_mode' => array( 'users' ), 'environment_badge' => array( 'production_url' ) ), array_filter( array_map( static fn( $entry ) => $entry['local'], array_intersect_key( ModuleIndex::all(), array_flip( array( 'client_mode', 'environment_badge' ) ) ) ) ) );
		$export = Settings::export();
		$this->assertArrayNotHasKey( 'production_url', $export['settings']['environment_badge'], 'An address belongs to one site' );
		$this->assertArrayNotHasKey( 'users', $export['settings']['client_mode'], 'User IDs belong to one site' );

		$data = array(
			'plugin'   => 'wp-edits-by-tuonetti',
			'version'  => '2.0.0',
			'modules'  => array(),
			'settings' => array(
				'environment_badge' => array( 'production_url' => 'https://other-site.example' ),
				'client_mode'       => array( 'users' => array( 987654 ) ),
			),
		);
		$this->assertTrue( Settings::import( $data, $this->admin ), 'Site-specific values in an import are left out, not refused' );
		$this->assertSame( 'https://this-site.example', Options::stored( 'environment_badge' )['production_url'] );
		$this->assertSame( array( $this->admin ), Options::stored( 'client_mode' )['users'] );
	}

	public function test_export_import_round_trip(): void {
		Settings::save_module( 'gamma', true, array( 'count' => 150, 'paths' => array( '/a' ) ), $this->admin, true );
		Settings::save_module( 'alpha', true, array( 'x' => 7 ), $this->admin );
		$export = Settings::export();
		update_option( Options::KEY, array() );
		$this->assertTrue( Settings::import( $export, $this->admin, true ) );
		$this->assertTrue( Options::is_on( 'gamma' ) );
		$this->assertSame( 150, Options::settings( 'gamma' )['count'] );
		$this->assertSame( 7, Options::settings( 'alpha' )['x'] );
	}

	public function test_import_keeps_current_secrets(): void {
		$this->set_modules( array( 'beta' ), array( 'beta' => array( 'secret_key' => 'kept-secret', 'z' => false ) ) );
		$data = array(
			'plugin'   => 'wp-edits-by-tuonetti',
			'version'  => '2.0.0',
			'modules'  => array( 'beta' => true ),
			'settings' => array( 'beta' => array( 'z' => true ) ),
		);
		$this->assertTrue( Settings::import( $data, $this->admin ) );
		$this->assertSame( 'kept-secret', Options::stored( 'beta' )['secret_key'] );
		$this->assertTrue( Options::settings( 'beta' )['z'] );
	}

	public function test_import_refuses_secret_values(): void {
		$before = $this->stored();
		$data   = array(
			'plugin'   => 'wp-edits-by-tuonetti',
			'version'  => '2.0.0',
			'modules'  => array(),
			'settings' => array( 'beta' => array( 'secret_key' => 'planted' ) ),
		);
		$this->assertSame( 'wpe_tuo_secret_in_import', Settings::import( $data, $this->admin )->get_error_code() );
		$this->assertSame( $before, $this->stored() );
	}

	public function test_import_refuses_unknown_module_and_over_256_kb(): void {
		$before = $this->stored();
		$data   = array(
			'plugin'   => 'wp-edits-by-tuonetti',
			'version'  => '2.0.0',
			'modules'  => array( 'ghost' => true ),
			'settings' => array(),
		);
		$this->assertSame( 'wpe_tuo_unknown_module', Settings::import( $data, $this->admin )->get_error_code() );
		$big = (string) wp_json_encode( array( 'plugin' => 'wp-edits-by-tuonetti', 'pad' => '' ) );
		$big = str_replace( '"pad":""', '"pad":"' . str_repeat( 'a', 262145 - strlen( $big ) ) . '"', $big );
		$this->assertSame( 262145, strlen( $big ) );
		$this->assertSame( 'wpe_tuo_import_too_large', Settings::import_json( $big, $this->admin )->get_error_code() );
		$this->assertSame( $before, $this->stored() );
	}

	public function test_import_refuses_foreign_or_broken_files(): void {
		$before = $this->stored();
		$this->assertSame( 'wpe_tuo_import_invalid', Settings::import_json( '{"plugin":', $this->admin )->get_error_code() );
		$this->assertSame( 'wpe_tuo_import_invalid', Settings::import_json( '"text"', $this->admin )->get_error_code() );
		$this->assertSame( 'wpe_tuo_import_invalid', Settings::import( array( 'plugin' => 'other', 'modules' => array(), 'settings' => array() ), $this->admin )->get_error_code() );
		$this->assertSame( 'wpe_tuo_import_invalid', Settings::import( array( 'plugin' => 'wp-edits-by-tuonetti', 'modules' => array(), 'settings' => array(), 'extra' => 1 ), $this->admin )->get_error_code() );
		$this->assertSame( 'wpe_tuo_import_invalid', Settings::import( array( 'plugin' => 'wp-edits-by-tuonetti', 'modules' => array( 'alpha' => 'yes' ), 'settings' => array() ), $this->admin )->get_error_code() );
		$this->assertSame( $before, $this->stored() );
	}

	public function test_import_is_all_or_nothing(): void {
		$this->set_modules( array( 'alpha' ), array( 'alpha' => array( 'x' => 2 ) ) );
		$before = $this->stored();
		$data   = array(
			'plugin'   => 'wp-edits-by-tuonetti',
			'version'  => '2.0.0',
			'modules'  => array( 'alpha' => true ),
			'settings' => array(
				'alpha' => array( 'x' => 5 ),
				'gamma' => array( 'count' => 1000 ),
			),
		);
		$this->assertSame( 'wpe_tuo_invalid_setting', Settings::import( $data, $this->admin )->get_error_code() );
		$this->assertSame( $before, $this->stored() );
	}

	public function test_import_of_risky_module_needs_confirmation(): void {
		$before = $this->stored();
		$data   = array(
			'plugin'   => 'wp-edits-by-tuonetti',
			'version'  => '2.0.0',
			'modules'  => array( 'gamma' => true ),
			'settings' => array(),
		);
		$this->assertSame( 'wpe_tuo_needs_confirmation', Settings::import( $data, $this->admin )->get_error_code() );
		$this->assertSame( $before, $this->stored() );
		$this->assertTrue( Settings::import( $data, $this->admin, true ) );
	}

	public function test_changed_hook_fires_once_with_old_and_new(): void {
		$this->set_modules( array(), array( 'beta' => array( 'secret_key' => 'hidden' ) ) );
		$calls = array();
		add_action(
			'wpe_tuo_settings_changed',
			static function ( ...$args ) use ( &$calls ) {
				$calls[] = $args;
			},
			10,
			4
		);
		$this->assertTrue( Settings::save_module( 'beta', true, array( 'z' => true ), $this->admin ) );
		$this->assertCount( 1, $calls );
		[ $id, $old, $new, $actor ] = $calls[0];
		$this->assertSame( 'beta', $id );
		$this->assertSame( array( 'on' => false, 'settings' => array( 'z' => false ) ), $old );
		$this->assertSame( array( 'on' => true, 'settings' => array( 'z' => true ) ), $new );
		$this->assertSame( $this->admin, $actor );
		$this->assertStringNotContainsString( 'hidden', (string) wp_json_encode( $calls ) );
	}
}
