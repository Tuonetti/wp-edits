<?php
declare(strict_types=1);

namespace Tuonetti\WPEdits\Tests\Modules;

use Tuonetti\WPEdits\ModuleIndex;
use Tuonetti\WPEdits\Modules\AdminAlerts\Queue;
use Tuonetti\WPEdits\Modules\AgentAbilities\Registry;
use Tuonetti\WPEdits\Options;
use Tuonetti\WPEdits\Tests\TestCase;

/**
 * WP-Edits abilities for agents: what they return, who may call them and what they refuse.
 */
final class AgentAbilitiesTest extends TestCase {

	private const ID = 'agent_abilities';

	private const NAMES = array(
		'wp-edits/list-modules',
		'wp-edits/get-module-settings',
		'wp-edits/set-module',
		'wp-edits/update-module-settings',
		'wp-edits/run-health-check',
		'wp-edits/get-environment',
		'wp-edits/db-cleanup-preview',
	);

	public function set_up(): void {
		parent::set_up();
		if ( ! function_exists( 'wp_register_ability' ) ) {
			$this->markTestSkipped( 'The Abilities API needs WordPress 6.9.' );
		}
		remove_all_actions( 'wp_abilities_api_categories_init' );
		remove_all_actions( 'wp_abilities_api_init' );
		$this->forget();
		delete_option( Queue::OPTION );
		add_filter( 'pre_http_request', static fn() => new \WP_Error( 'http_request_failed', 'no requests in tests' ) );
	}

	public function tear_down(): void {
		if ( function_exists( 'wp_register_ability' ) ) {
			$this->forget();
		}
		parent::tear_down();
	}

	/**
	 * Unregister WP-Edits abilities left by an earlier test.
	 */
	private function forget(): void {
		foreach ( self::NAMES as $name ) {
			if ( wp_has_ability( $name ) ) {
				wp_unregister_ability( $name );
			}
		}
		if ( wp_has_ability_category( 'wp-edits' ) ) {
			wp_unregister_ability_category( 'wp-edits' );
		}
	}

	/**
	 * Turn the module on (plus others), boot it and fire the abilities hooks as WordPress does.
	 *
	 * @param array<string, array<string, mixed>> $more Other modules on, id => settings.
	 */
	private function on( array $more = array() ): void {
		$this->set_modules( array_merge( array( self::ID ), array_keys( $more ) ), $more );
		$this->boot( self::ID );
		do_action( 'wp_abilities_api_categories_init', \WP_Ability_Categories_Registry::get_instance() );
		do_action( 'wp_abilities_api_init', \WP_Abilities_Registry::get_instance() );
	}

	private function admin(): int {
		$id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $id );
		return $id;
	}

	/**
	 * @param mixed $input Input.
	 * @return mixed
	 */
	private function call( string $name, $input = null ) {
		$ability = wp_get_ability( $name );
		$this->assertNotNull( $ability, "{$name} is not registered" );
		return $ability->execute( $input );
	}

	public function test_registered_only_on_abilities_hooks(): void {
		$this->set_modules( array( self::ID ) );
		$this->boot( self::ID );
		$this->assertSame( 10, has_action( 'wp_abilities_api_categories_init', array( Registry::class, 'categories' ) ) );
		$this->assertSame( 10, has_action( 'wp_abilities_api_init', array( Registry::class, 'abilities' ) ) );
		$this->assertFalse( wp_has_ability( 'wp-edits/list-modules' ), 'Nothing registered at boot' );

		do_action( 'wp_abilities_api_categories_init', \WP_Ability_Categories_Registry::get_instance() );
		do_action( 'wp_abilities_api_init', \WP_Abilities_Registry::get_instance() );
		$this->assertTrue( wp_has_ability_category( 'wp-edits' ) );
		foreach ( self::NAMES as $name ) {
			$ability = wp_get_ability( $name );
			$this->assertNotNull( $ability, $name );
			$this->assertSame( 'wp-edits', $ability->get_category() );
			$this->assertTrue( $ability->get_meta_item( 'show_in_rest' ), $name );
			$readonly = ! in_array( $name, array( 'wp-edits/set-module', 'wp-edits/update-module-settings' ), true );
			$this->assertSame( $readonly, $ability->get_meta_item( 'annotations' )['readonly'], $name );
			self::assert_strict( $ability->get_input_schema(), $name . ' input' );
			self::assert_strict( $ability->get_output_schema(), $name . ' output' );
		}
	}

	/**
	 * Every object in a schema closes its properties, except a declared map of integers.
	 *
	 * @param array<string, mixed> $schema Schema.
	 */
	private static function assert_strict( array $schema, string $where ): void {
		if ( 'object' === ( $schema['type'] ?? null ) || ( is_array( $schema['type'] ?? null ) && in_array( 'object', $schema['type'], true ) ) ) {
			$extra = $schema['additionalProperties'] ?? null;
			self::assertTrue( false === $extra || ( is_array( $extra ) && 'integer' === ( $extra['type'] ?? null ) ), $where . ' allows extra properties' );
		}
		foreach ( array( 'properties' ) as $key ) {
			foreach ( (array) ( $schema[ $key ] ?? array() ) as $name => $inner ) {
				self::assert_strict( (array) $inner, $where . '.' . $name );
			}
		}
		if ( isset( $schema['items'] ) && is_array( $schema['items'] ) ) {
			self::assert_strict( $schema['items'], $where . '[]' );
		}
	}

	public function test_permission_follows_access_rules(): void {
		$listed = $this->admin();
		$this->on();
		$this->assertIsArray( $this->call( 'wp-edits/list-modules' ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$refused = $this->call( 'wp-edits/list-modules' );
		$this->assertWPError( $refused );
		$this->assertSame( 'ability_invalid_permissions', $refused->get_error_code() );

		$other = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$this->set_modules(
			array( self::ID, 'client_mode' ),
			array( 'client_mode' => array( 'users' => array( $listed ), 'hide_menus' => array() ) )
		);
		wp_set_current_user( $other );
		$this->assertWPError( $this->call( 'wp-edits/get-environment' ), 'Client mode: not on the allow-list' );
		wp_set_current_user( $listed );
		$this->assertIsArray( $this->call( 'wp-edits/get-environment' ) );
	}

	public function test_list_modules_shape(): void {
		$this->admin();
		$this->on();
		$out = $this->call( 'wp-edits/list-modules' );
		$this->assertIsArray( $out );
		$this->assertCount( count( ModuleIndex::all() ), $out['modules'] );
		$row = $out['modules'][0];
		$this->assertSame( array( 'id', 'group', 'on', 'min_wp', 'available', 'overlaps' ), array_keys( $row ) );
		$ids = array_column( $out['modules'], 'on', 'id' );
		$this->assertTrue( $ids[ self::ID ] );
		$this->assertFalse( $ids['feeds_off'] );
	}

	public function test_cannot_toggle_client_mode_or_itself(): void {
		$this->admin();
		$this->on();
		foreach ( array( 'client_mode', self::ID ) as $id ) {
			$result = $this->call( 'wp-edits/set-module', array( 'id' => $id, 'on' => 'client_mode' === $id ) );
			$this->assertWPError( $result, $id );
			$this->assertSame( 'wpe_tuo_ability_refused', $result->get_error_code() );
			$result = $this->call( 'wp-edits/update-module-settings', array( 'id' => $id, 'settings' => array() ) );
			$this->assertWPError( $result, $id );
		}
		$this->assertFalse( Options::is_on( 'client_mode' ) );
		$this->assertTrue( Options::is_on( self::ID ) );
	}

	public function test_set_and_update_go_through_settings(): void {
		$this->admin();
		$this->on();
		$this->assertSame( array( 'id' => 'public_previews', 'on' => true ), $this->call( 'wp-edits/set-module', array( 'id' => 'public_previews', 'on' => true ) ) );
		$this->assertTrue( Options::is_on( 'public_previews' ) );

		$out = $this->call( 'wp-edits/update-module-settings', array( 'id' => 'public_previews', 'settings' => array( 'hours' => 72 ) ) );
		$this->assertSame( 72, $out['settings']['hours'] );
		$this->assertSame( 72, Options::settings( 'public_previews' )['hours'] );

		$bad = $this->call( 'wp-edits/update-module-settings', array( 'id' => 'public_previews', 'settings' => array( 'hours' => 5000 ) ) );
		$this->assertWPError( $bad, 'Validated like the settings page' );
		$this->assertSame( 72, Options::settings( 'public_previews' )['hours'] );
	}

	public function test_secrets_never_returned(): void {
		$this->admin();
		$this->on(
			array(
				'admin_alerts' => array(
					'emails'  => array(),
					'webhook' => 'https://hooks.example.com/s3cr3t',
					'events'  => array(),
				),
			)
		);
		$out = $this->call( 'wp-edits/get-module-settings', array( 'id' => 'admin_alerts' ) );
		$this->assertArrayNotHasKey( 'webhook', $out['settings'] );
		$this->assertSame( array( 'webhook' ), $out['secrets_set'] );

		$out = $this->call( 'wp-edits/update-module-settings', array( 'id' => 'public_previews', 'settings' => array( 'hours' => 24 ) ) );
		$this->assertArrayNotHasKey( 'webhook', $out['settings'] );
		$this->assertSame( 'https://hooks.example.com/s3cr3t', Options::settings( 'admin_alerts' )['webhook'], 'Kept' );

		foreach ( self::NAMES as $name ) {
			$this->assertStringNotContainsString( 's3cr3t', (string) wp_json_encode( wp_get_ability( $name )->get_output_schema() ) );
		}
		$this->assertStringNotContainsString( 's3cr3t', (string) wp_json_encode( $this->call( 'wp-edits/list-modules' ) ) );
	}

	public function test_cannot_silence_or_redirect_admin_alerts(): void {
		$this->admin();
		$settings = array(
			'emails'  => array( 'owner@example.com' ),
			'webhook' => 'https://hooks.example.com/s3cr3t',
			'events'  => array( 'settings_changed', 'ability_change' ),
		);
		$this->on( array( 'admin_alerts' => $settings ) );
		$off = $this->call( 'wp-edits/set-module', array( 'id' => 'admin_alerts', 'on' => false ) );
		$this->assertWPError( $off );
		$this->assertSame( 'wpe_tuo_ability_refused', $off->get_error_code() );
		foreach ( array( array( 'events' => array() ), array( 'emails' => array( 'agent@example.net' ) ) ) as $change ) {
			$result = $this->call( 'wp-edits/update-module-settings', array( 'id' => 'admin_alerts', 'settings' => $change ) );
			$this->assertWPError( $result, (string) wp_json_encode( $change ) );
		}
		$this->assertTrue( Options::is_on( 'admin_alerts' ) );
		$this->assertSame( $settings['emails'], Options::settings( 'admin_alerts' )['emails'] );
		$this->assertSame( $settings['events'], Options::settings( 'admin_alerts' )['events'] );
	}

	public function test_secret_keys_cannot_be_set(): void {
		$this->admin();
		$this->on( array( 'maintenance' => array( 'access_key' => 'the-real-key-1234567890' ) ) );
		$schema = (string) wp_json_encode( wp_get_ability( 'wp-edits/update-module-settings' )->get_input_schema() );
		$this->assertStringNotContainsString( '"access_key"', $schema );
		$this->assertStringNotContainsString( '"webhook"', $schema );
		$result = $this->call( 'wp-edits/update-module-settings', array( 'id' => 'maintenance', 'settings' => array( 'access_key' => 'planted-key-1234567890' ) ) );
		$this->assertWPError( $result );
		$this->assertSame( 'the-real-key-1234567890', Options::stored( 'maintenance' )['access_key'] ?? null );
	}

	public function test_no_cleanup_run_ability(): void {
		$this->admin();
		$this->on();
		$names = array_map( static fn( $ability ) => $ability->get_name(), array_values( array_filter( wp_get_abilities(), static fn( $ability ) => 'wp-edits' === $ability->get_category() ) ) );
		sort( $names );
		$expected = self::NAMES;
		sort( $expected );
		$this->assertSame( $expected, $names );

		$preview = $this->call( 'wp-edits/db-cleanup-preview' );
		$this->assertIsArray( $preview );
		$this->assertSame( array( 'counts' ), array_keys( $preview ) );
	}

	public function test_invalid_input_refused_by_schema(): void {
		$this->admin();
		$this->on();
		$cases = array(
			array( 'wp-edits/set-module', array( 'id' => 'no_such_module', 'on' => true ) ),
			array( 'wp-edits/set-module', array( 'id' => 'feeds_off', 'on' => 'yes' ) ),
			array( 'wp-edits/set-module', array( 'id' => 'feeds_off', 'on' => true, 'extra' => 1 ) ),
			array( 'wp-edits/set-module', array( 'id' => 'feeds_off' ) ),
			array( 'wp-edits/update-module-settings', array( 'id' => 'public_previews', 'settings' => array( 'not_a_setting' => 1 ) ) ),
			array( 'wp-edits/update-module-settings', array( 'id' => 'public_previews', 'settings' => array( 'hours' => 'many' ) ) ),
			array( 'wp-edits/get-module-settings', array() ),
		);
		foreach ( $cases as $case ) {
			$result = $this->call( $case[0], $case[1] );
			$this->assertWPError( $result, $case[0] . ' ' . wp_json_encode( $case[1] ) );
			$this->assertSame( 'ability_invalid_input', $result->get_error_code(), $case[0] . ' ' . wp_json_encode( $case[1] ) );
		}
		$this->assertFalse( Options::is_on( 'feeds_off' ) );

		$result = $this->call( 'wp-edits/list-modules', array( 'anything' => true ) );
		$this->assertWPError( $result, 'Abilities without input take none' );
		$this->assertSame( 'ability_missing_input_schema', $result->get_error_code() );
	}

	public function test_change_sends_alert(): void {
		$admin = $this->admin();
		$this->on( array( 'admin_alerts' => array( 'emails' => array(), 'webhook' => '', 'events' => array( 'ability_change' ) ) ) );
		$this->call( 'wp-edits/set-module', array( 'id' => 'feeds_off', 'on' => true ) );
		$items = array_values( array_filter( Queue::items(), static fn( $item ) => 'ability_change' === $item['event'] ) );
		$this->assertCount( 1, $items );
		$this->assertSame( get_userdata( $admin )->user_login, $items[0]['context']['user'] );
		$this->assertSame( 'wp-edits/set-module', $items[0]['context']['ability'] );
		$this->assertSame( 'feeds_off', $items[0]['context']['module'] );

		$this->call( 'wp-edits/list-modules' );
		$this->call( 'wp-edits/set-module', array( 'id' => 'maintenance', 'on' => true ) );
		$this->assertCount( 1, array_filter( Queue::items(), static fn( $item ) => 'ability_change' === $item['event'] ), 'Reads and refused changes send nothing' );
	}

	public function test_risky_module_refused(): void {
		$this->admin();
		$this->on();
		$result = $this->call( 'wp-edits/set-module', array( 'id' => 'maintenance', 'on' => true ) );
		$this->assertWPError( $result );
		$this->assertSame( 'wpe_tuo_needs_confirmation', $result->get_error_code() );
		$this->assertFalse( Options::is_on( 'maintenance' ) );
	}

	public function test_health_check_returns_stored_results_and_schedules(): void {
		$this->admin();
		$this->on( array( 'site_health' => array( 'hosted_by_tuonetti' => 'no' ) ) );
		$out = $this->call( 'wp-edits/run-health-check' );
		$this->assertSame( 0, $out['checked_at'] );
		$this->assertSame( array(), $out['results'] );
		$this->assertTrue( $out['scheduled'] );
		$this->assertNotFalse( wp_next_scheduled( 'wpe_tuo_health_run' ) );

		$env = $this->call( 'wp-edits/get-environment' );
		$this->assertArrayHasKey( 'loopback', $env );
		$this->assertArrayHasKey( 'panel', $env );
	}
}
