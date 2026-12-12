<?php
/**
 * Agent abilities: the abilities and what they do.
 *
 * @package WP_Edits_By_Tuonetti
 */

declare(strict_types=1);

namespace Tuonetti\WPEdits\Modules\AgentAbilities;

use Tuonetti\WPEdits\Access;
use Tuonetti\WPEdits\Alerts;
use Tuonetti\WPEdits\Environment;
use Tuonetti\WPEdits\ModuleIndex;
use Tuonetti\WPEdits\Modules\DbCleanup\Cleaner;
use Tuonetti\WPEdits\Modules\SiteHealth\Result;
use Tuonetti\WPEdits\Modules\SiteHealth\Runner;
use Tuonetti\WPEdits\Options;
use Tuonetti\WPEdits\Overlaps;
use Tuonetti\WPEdits\Settings;

/**
 * Seven abilities in the "wp-edits" category. Permission is the settings page's:
 * Access::can_manage(). Changes go through Settings::save_module() as the calling
 * user, with no way to confirm a risky module, and send an Admin alert.
 */
final class Registry {

	public const CATEGORY = 'wp-edits';

	/**
	 * Modules abilities never change: an agent must not lift Client mode or its own
	 * limits, nor silence or redirect the alerts that report what it does.
	 */
	public const REFUSED = array( 'client_mode', 'agent_abilities', 'admin_alerts' );

	/**
	 * On wp_abilities_api_categories_init.
	 */
	public static function categories(): void {
		wp_register_ability_category(
			self::CATEGORY,
			array(
				'label'       => 'WP-Edits',
				'description' => __( 'WP-Edits by Tuonetti: modules, settings, hosting checks and database cleanup previews.', 'wpe-tuo' ),
			)
		);
	}

	/**
	 * On wp_abilities_api_init.
	 */
	public static function abilities(): void {
		foreach ( self::definitions() as $name => $args ) {
			wp_register_ability( $name, $args );
		}
	}

	/**
	 * Whether the current user may use the abilities: the same rule as the settings page.
	 *
	 * @param mixed $input Input (unused).
	 */
	public static function permission( mixed $input = null ): bool { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- WordPress passes the input.
		return Access::can_manage();
	}

	/**
	 * @return array{modules: list<array{id: string, group: string, on: bool, min_wp: string, available: bool, overlaps: list<string>}>}
	 */
	public static function list_modules(): array {
		$out = array();
		foreach ( ModuleIndex::all() as $id => $entry ) {
			$names = array();
			foreach ( (array) ( Settings::catalogue( $id )['overlaps'] ?? array() ) as $category ) {
				$names = array_merge( $names, array_values( Overlaps::active( (string) $category ) ) );
			}
			$out[] = array(
				'id'        => (string) $id,
				'group'     => (string) $entry['group'],
				'on'        => Options::is_on( (string) $id ),
				'min_wp'    => (string) $entry['min_wp'],
				'available' => version_compare( (string) $GLOBALS['wp_version'], (string) $entry['min_wp'], '>=' ),
				'overlaps'  => array_values( array_unique( $names ) ),
			);
		}
		return array( 'modules' => $out );
	}

	/**
	 * @param array<string, mixed> $input {id}.
	 * @return array{id: string, settings: array<string, mixed>, secrets_set: list<string>}
	 */
	public static function get_module_settings( array $input ): array {
		$id       = (string) $input['id'];
		$settings = Options::settings( $id );
		$set      = array();
		foreach ( self::secrets( $id ) as $key ) {
			if ( ! empty( $settings[ $key ] ) ) {
				$set[] = $key;
			}
		}
		return array(
			'id'          => $id,
			'settings'    => self::without_secrets( $id, $settings ),
			'secrets_set' => $set,
		);
	}

	/**
	 * @param array<string, mixed> $input {id, on}.
	 * @return array{id: string, on: bool}|\WP_Error
	 */
	public static function set_module( array $input ): array|\WP_Error {
		$id = (string) $input['id'];
		if ( in_array( $id, self::REFUSED, true ) ) {
			return self::refused( $id );
		}
		$on     = filter_var( $input['on'], FILTER_VALIDATE_BOOLEAN );
		$result = Settings::save_module( $id, $on, array(), get_current_user_id() );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		self::alert( 'wp-edits/set-module', $id );
		return array(
			'id' => $id,
			'on' => Options::is_on( $id ),
		);
	}

	/**
	 * @param array<string, mixed> $input {id, settings}.
	 * @return array{id: string, settings: array<string, mixed>}|\WP_Error
	 */
	public static function update_module_settings( array $input ): array|\WP_Error {
		$id = (string) $input['id'];
		if ( in_array( $id, self::REFUSED, true ) ) {
			return self::refused( $id );
		}
		$settings = is_array( $input['settings'] ) ? $input['settings'] : array();
		if ( array() !== array_intersect_key( $settings, array_flip( self::secrets( $id ) ) ) ) {
			return new \WP_Error( 'wpe_tuo_ability_secret', __( 'Agents cannot set a secret. Set it on the WP-Edits settings page.', 'wpe-tuo' ) );
		}
		$result = Settings::save_module( $id, Options::is_on( $id ), $settings, get_current_user_id() );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		self::alert( 'wp-edits/update-module-settings', $id );
		return array(
			'id'       => $id,
			'settings' => self::without_secrets( $id, Options::settings( $id ) ),
		);
	}

	/**
	 * Stored results now; a fresh full run is scheduled when Site health is on.
	 *
	 * @return array{checked_at: int, scheduled: bool, results: list<array<string, mixed>>}
	 */
	public static function run_health_check(): array {
		$scheduled = Options::is_on( 'site_health' ) && ! Options::killed( 'site_health' );
		if ( $scheduled ) {
			Runner::check_now();
		}
		return array(
			'checked_at' => Runner::stored()['checked_at'],
			'scheduled'  => $scheduled,
			'results'    => array_values( array_map( static fn( Result $result ): array => $result->to_array(), Runner::stored_results() ) ),
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function get_environment(): array {
		return Environment::get();
	}

	/**
	 * What Database cleanup would remove with its current settings, as counts. Never runs it.
	 *
	 * @return array{counts: array<string, int>}
	 */
	public static function db_cleanup_preview(): array {
		return array( 'counts' => Cleaner::counts( Options::settings( 'db_cleanup' ) ) );
	}

	/**
	 * @return array<string, array<string, mixed>> Ability name => arguments.
	 */
	private static function definitions(): array {
		$read   = array(
			'readonly'    => true,
			'destructive' => false,
			'idempotent'  => true,
		);
		$change = array(
			'readonly'    => false,
			'destructive' => false,
			'idempotent'  => true,
		);
		$base   = static fn( string $label, string $description, callable $execute, array $annotations, array $output, ?array $input = null ): array => array_filter(
			array(
				'label'               => $label,
				'description'         => $description,
				'category'            => self::CATEGORY,
				'execute_callback'    => $execute,
				'permission_callback' => array( self::class, 'permission' ),
				'input_schema'        => $input,
				'output_schema'       => $output,
				'meta'                => array(
					'annotations'  => $annotations,
					'show_in_rest' => true,
				),
			),
			static fn( $value ): bool => null !== $value
		);
		return array(
			'wp-edits/list-modules'           => $base( __( 'List WP-Edits modules', 'wpe-tuo' ), __( 'Every module with its group, whether it is on, the WordPress version it needs and plugins that already do part of its job.', 'wpe-tuo' ), array( self::class, 'list_modules' ), $read, Schemas::list_output() ),
			'wp-edits/get-module-settings'    => $base( __( 'Get WP-Edits module settings', 'wpe-tuo' ), __( 'One module\'s settings. Secrets are never returned; secrets_set names those that have a value.', 'wpe-tuo' ), array( self::class, 'get_module_settings' ), $read, Schemas::module_settings_output(), Schemas::id_input() ),
			'wp-edits/set-module'             => $base( __( 'Turn a WP-Edits module on or off', 'wpe-tuo' ), __( 'Turns one module on or off. Client mode, Agent abilities and modules that need a confirmation are refused. Sends an Admin alert.', 'wpe-tuo' ), array( self::class, 'set_module' ), $change, Schemas::set_output(), Schemas::set_input() ),
			'wp-edits/update-module-settings' => $base( __( 'Change WP-Edits module settings', 'wpe-tuo' ), __( 'Changes one module\'s settings, checked like the settings page. Settings left out keep their values. Sends an Admin alert.', 'wpe-tuo' ), array( self::class, 'update_module_settings' ), $change, Schemas::update_output(), Schemas::update_input() ),
			'wp-edits/run-health-check'       => $base( __( 'Run the WP-Edits hosting checks', 'wpe-tuo' ), __( 'Returns the last hosting check results and starts a fresh check in the background.', 'wpe-tuo' ), array( self::class, 'run_health_check' ), $read, Schemas::health_output() ),
			'wp-edits/get-environment'        => $base( __( 'Get the detected hosting environment', 'wpe-tuo' ), __( 'What WP-Edits detected about the host: CDN, web server, panel, caches, HTTPS.', 'wpe-tuo' ), array( self::class, 'get_environment' ), $read, Schemas::environment_output() ),
			'wp-edits/db-cleanup-preview'     => $base( __( 'Preview a WP-Edits database cleanup', 'wpe-tuo' ), __( 'How many rows Database cleanup would remove with its current settings. Nothing is removed.', 'wpe-tuo' ), array( self::class, 'db_cleanup_preview' ), $read, Schemas::cleanup_output() ),
		);
	}

	/**
	 * @param string $id Module id.
	 * @return list<string>
	 */
	private static function secrets( string $id ): array {
		return ModuleIndex::get( $id )['secrets'] ?? array();
	}

	/**
	 * @param string               $id       Module id.
	 * @param array<string, mixed> $settings Settings.
	 * @return array<string, mixed>
	 */
	private static function without_secrets( string $id, array $settings ): array {
		return array_diff_key( $settings, array_flip( self::secrets( $id ) ) );
	}

	/**
	 * @param string $id Module id.
	 */
	private static function refused( string $id ): \WP_Error {
		return new \WP_Error(
			'wpe_tuo_ability_refused',
			/* translators: %s: module id. */
			sprintf( __( 'Agents cannot change %s. Change it on the WP-Edits settings page.', 'wpe-tuo' ), $id )
		);
	}

	/**
	 * Tell Tuonetti that an agent changed something.
	 *
	 * @param string $ability Ability name.
	 * @param string $id      Module id.
	 */
	private static function alert( string $ability, string $id ): void {
		$user = wp_get_current_user();
		Alerts::notify(
			'ability_change',
			array(
				'user'    => (string) $user->user_login,
				'ability' => $ability,
				'module'  => $id,
			)
		);
	}
}
