<?php
/**
 * Saving module settings, export and import.
 *
 * @package WP_Edits_By_Tuonetti
 */

declare(strict_types=1);

namespace Tuonetti\WPEdits;

/**
 * Every change to wpe_tuo_options goes through here: the settings page, WP-CLI,
 * import and agent abilities. Input is checked against the module's catalogue
 * and refused as a whole when any part is wrong.
 */
final class Settings {

	/** Largest import accepted, in bytes. */
	public const IMPORT_MAX_BYTES = 262144;

	/** @var array<string, array<string, mixed>|null> Catalogues read in this request. */
	private static array $catalogues = array();

	/**
	 * A module's catalogue (modules/<id>/module.php), found only through the index.
	 *
	 * @param string $id Module id.
	 * @return array<string, mixed>|null
	 */
	public static function catalogue( string $id ): ?array {
		if ( array_key_exists( $id, self::$catalogues ) ) {
			return self::$catalogues[ $id ];
		}
		$entry = ModuleIndex::get( $id );
		if ( null === $entry ) {
			return null;
		}
		$file    = WPE_TUO_DIR . dirname( (string) $entry['boot'] ) . '/module.php';
		$catalog = is_file( $file ) ? require $file : null;

		self::$catalogues[ $id ] = is_array( $catalog ) ? $catalog : null;
		return self::$catalogues[ $id ];
	}

	/**
	 * Check input for one module. Every key must be a setting of that module.
	 *
	 * @param string       $id    Module id.
	 * @param array<mixed> $input Key => value.
	 * @return array<string, mixed>|\WP_Error Checked values, or the first problem.
	 */
	public static function validate( string $id, array $input ): array|\WP_Error {
		$catalog = self::catalogue( $id );
		if ( null === $catalog ) {
			return self::unknown_module( $id );
		}
		$fields = (array) ( $catalog['settings'] ?? array() );
		$out    = array();
		foreach ( $input as $key => $value ) {
			if ( ! is_string( $key ) || ! isset( $fields[ $key ] ) || ! is_array( $fields[ $key ] ) ) {
				return new \WP_Error(
					'wpe_tuo_unknown_setting',
					/* translators: 1: setting key, 2: module id. */
					sprintf( __( '%1$s is not a setting of %2$s.', 'wpe-tuo' ), sanitize_key( (string) $key ), $id ),
					array(
						'module' => $id,
						'key'    => (string) $key,
					)
				);
			}
			$checked = Types::validate( $fields[ $key ], $value );
			if ( is_wp_error( $checked ) ) {
				return new \WP_Error(
					'wpe_tuo_invalid_setting',
					$checked->get_error_message(),
					array(
						'module' => $id,
						'key'    => $key,
					)
				);
			}
			$out[ $key ] = $checked;
		}
		return $out;
	}

	/**
	 * Turn a module on or off and save its settings.
	 *
	 * @param string       $id        Module id.
	 * @param bool         $on        Whether the module should be on.
	 * @param array<mixed> $input     Settings to change; the rest keep their stored values.
	 * @param int          $actor     User ID making the change; 0 means WP-CLI.
	 * @param bool         $confirmed Whether the user confirmed the module's risk.
	 * @return true|\WP_Error
	 */
	public static function save_module( string $id, bool $on, array $input, int $actor, bool $confirmed = false ): bool|\WP_Error {
		$entry   = ModuleIndex::get( $id );
		$catalog = self::catalogue( $id );
		if ( null === $entry || null === $catalog ) {
			return self::unknown_module( $id );
		}
		if ( ! self::actor_allowed( $actor ) ) {
			return self::forbidden();
		}
		$all    = Options::all();
		$was_on = isset( $all['modules'][ $id ] );
		if ( $on && ! $was_on ) {
			$check = self::may_turn_on( $id, $entry, $catalog, $confirmed );
			if ( is_wp_error( $check ) ) {
				return $check;
			}
		}
		$checked = self::validate( $id, $input );
		if ( is_wp_error( $checked ) ) {
			return $checked;
		}
		$old      = Options::settings( $id );
		$settings = self::normalize( $catalog, array_merge( $old, $checked ), $actor, $on );
		if ( is_wp_error( $settings ) ) {
			return $settings;
		}
		if ( $on ) {
			$all['modules'][ $id ] = true;
		} else {
			unset( $all['modules'][ $id ] );
		}
		$all['settings'][ $id ] = $settings;
		Options::write( $all );
		self::after_change( $id, $entry, $catalog, $was_on, $on, $old, $settings, $actor );
		return true;
	}

	/**
	 * Everything needed to copy this site's setup to another site. Secrets are never
	 * included, nor settings that belong to one site (user IDs, the site's address).
	 *
	 * @return array{plugin: string, version: string, modules: array<string, true>, settings: array<string, array<string, mixed>>}
	 */
	public static function export(): array {
		$all = Options::all();
		$out = array(
			'plugin'   => WPE_TUO_SLUG,
			'version'  => WPE_TUO_VERSION,
			'modules'  => array(),
			'settings' => array(),
		);
		foreach ( ModuleIndex::all() as $id => $entry ) {
			if ( isset( $all['modules'][ $id ] ) ) {
				$out['modules'][ $id ] = true;
			}
			$out['settings'][ $id ] = array_diff_key( self::without_secrets( $entry, Options::settings( $id ) ), array_flip( (array) $entry['local'] ) );
		}
		return $out;
	}

	/**
	 * Import from JSON text, refusing anything over IMPORT_MAX_BYTES before it is decoded.
	 *
	 * @param string $json      The export file's contents.
	 * @param int    $actor     User ID; 0 means WP-CLI.
	 * @param bool   $confirmed Whether the user confirmed turning on risky modules.
	 * @return true|\WP_Error
	 */
	public static function import_json( string $json, int $actor, bool $confirmed = false ): bool|\WP_Error {
		if ( strlen( $json ) > self::IMPORT_MAX_BYTES ) {
			return self::too_large();
		}
		try {
			$data = json_decode( $json, true, 64, JSON_THROW_ON_ERROR );
		} catch ( \JsonException $e ) {
			return self::invalid_import();
		}
		if ( ! is_array( $data ) ) {
			return self::invalid_import();
		}
		return self::import( $data, $actor, $confirmed );
	}

	/**
	 * Apply an export: modules listed are on, the rest off; settings listed replace the
	 * current ones, secrets and site-specific settings stay as they are (site-specific
	 * values in the file are left out). Any problem refuses the whole import.
	 *
	 * @param array<mixed> $data      Decoded export.
	 * @param int          $actor     User ID; 0 means WP-CLI.
	 * @param bool         $confirmed Whether the user confirmed turning on risky modules.
	 * @return true|\WP_Error
	 */
	public static function import( array $data, int $actor, bool $confirmed = false ): bool|\WP_Error {
		if ( ! self::actor_allowed( $actor ) ) {
			return self::forbidden();
		}
		$encoded = wp_json_encode( $data );
		if ( false === $encoded || strlen( $encoded ) > self::IMPORT_MAX_BYTES ) {
			return self::too_large();
		}
		$shape = self::check_shape( $data );
		if ( is_wp_error( $shape ) ) {
			return $shape;
		}
		/** @var array<string, true> $modules */
		$modules = $data['modules'];
		/** @var array<string, array<mixed>> $imported */
		$imported = $data['settings'];

		$all     = Options::all();
		$changes = array();
		foreach ( ModuleIndex::all() as $id => $entry ) {
			$catalog = self::catalogue( $id );
			if ( null === $catalog ) {
				continue;
			}
			$was_on  = isset( $all['modules'][ $id ] );
			$on      = isset( $modules[ $id ] );
			$current = Options::settings( $id );
			$secrets = array_flip( (array) $entry['secrets'] );
			$local   = array_flip( (array) $entry['local'] );
			$wanted  = $current;
			if ( isset( $imported[ $id ] ) ) {
				$imported[ $id ] = array_diff_key( $imported[ $id ], $local );
				if ( array() !== array_intersect_key( $imported[ $id ], $secrets ) ) {
					return new \WP_Error(
						'wpe_tuo_secret_in_import',
						/* translators: %s: module id. */
						sprintf( __( 'The import holds a secret for %s. Exports never do; secrets are set on each site.', 'wpe-tuo' ), $id )
					);
				}
				$checked = self::validate( $id, $imported[ $id ] );
				if ( is_wp_error( $checked ) ) {
					return $checked;
				}
				$wanted = array_merge( (array) $entry['defaults'], array_intersect_key( $current, $secrets + $local ), $checked );
			}
			if ( $on === $was_on && $wanted === $current ) {
				continue;
			}
			if ( $on && ! $was_on ) {
				$check = self::may_turn_on( $id, $entry, $catalog, $confirmed );
				if ( is_wp_error( $check ) ) {
					return $check;
				}
			}
			$settings = self::normalize( $catalog, $wanted, $actor, $on );
			if ( is_wp_error( $settings ) ) {
				return $settings;
			}
			$changes[ $id ] = array( $entry, $catalog, $was_on, $on, $current, $settings );
			if ( $on ) {
				$all['modules'][ $id ] = true;
			} else {
				unset( $all['modules'][ $id ] );
			}
			$all['settings'][ $id ] = $settings;
		}
		Options::write( $all );
		foreach ( $changes as $id => [ $entry, $catalog, $was_on, $on, $current, $settings ] ) {
			self::after_change( $id, $entry, $catalog, $was_on, $on, $current, $settings, $actor );
		}
		return true;
	}

	/**
	 * WP-CLI (actor 0) has server access; everyone else needs Access::can_manage().
	 *
	 * @param int $actor User ID, or 0 for WP-CLI.
	 */
	private static function actor_allowed( int $actor ): bool {
		if ( 0 === $actor ) {
			return defined( 'WP_CLI' ) && WP_CLI;
		}
		return Access::can_manage( $actor );
	}

	/**
	 * @param string               $id        Module id.
	 * @param array<string, mixed> $entry     Index entry.
	 * @param array<string, mixed> $catalog   Catalogue.
	 * @param bool                 $confirmed Whether the risk was confirmed.
	 * @return true|\WP_Error
	 */
	private static function may_turn_on( string $id, array $entry, array $catalog, bool $confirmed ): bool|\WP_Error {
		if ( version_compare( (string) $GLOBALS['wp_version'], (string) $entry['min_wp'], '<' ) ) {
			return new \WP_Error(
				'wpe_tuo_needs_newer_wp',
				/* translators: 1: module id, 2: WordPress version. */
				sprintf( __( '%1$s needs WordPress %2$s or newer.', 'wpe-tuo' ), $id, (string) $entry['min_wp'] )
			);
		}
		if ( ! empty( $catalog['risk'] ) && ! $confirmed ) {
			return new \WP_Error(
				'wpe_tuo_needs_confirmation',
				/* translators: %s: module id. */
				sprintf( __( 'Turning on %s needs a confirmation.', 'wpe-tuo' ), $id ),
				array( 'risk' => (string) $catalog['risk'] )
			);
		}
		return true;
	}

	/**
	 * Run the module's own normalize callback, if it has one, and keep only its known keys.
	 *
	 * @param array<string, mixed> $catalog  Catalogue.
	 * @param array<string, mixed> $settings Settings to store.
	 * @param int                  $actor    User ID, or 0 for WP-CLI.
	 * @param bool                 $on       Whether the module will be on.
	 * @return array<string, mixed>|\WP_Error
	 */
	private static function normalize( array $catalog, array $settings, int $actor, bool $on ): array|\WP_Error {
		if ( isset( $catalog['normalize'] ) && is_callable( $catalog['normalize'] ) ) {
			$result = call_user_func( $catalog['normalize'], $settings, $actor, $on );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
			if ( ! is_array( $result ) ) {
				return new \WP_Error( 'wpe_tuo_invalid_setting', __( 'The module could not prepare its settings.', 'wpe-tuo' ) );
			}
			$settings = array_intersect_key( $result, $settings );
		}
		return $settings;
	}

	/**
	 * Install or uninstall as the state changed, then announce the change (without secrets).
	 *
	 * @param string               $id       Module id.
	 * @param array<string, mixed> $entry    Index entry.
	 * @param array<string, mixed> $catalog  Catalogue.
	 * @param bool                 $was_on   State before.
	 * @param bool                 $on       State after.
	 * @param array<string, mixed> $old      Settings before.
	 * @param array<string, mixed> $settings Settings after.
	 * @param int                  $actor    User ID, or 0 for WP-CLI.
	 */
	private static function after_change( string $id, array $entry, array $catalog, bool $was_on, bool $on, array $old, array $settings, int $actor ): void {
		$hook = null;
		if ( $on && ! $was_on ) {
			$hook = $catalog['install'] ?? null;
		} elseif ( ! $on && $was_on ) {
			$hook = $catalog['uninstall'] ?? null;
		}
		if ( null !== $hook && is_callable( $hook ) ) {
			call_user_func( $hook, $settings );
		}
		/**
		 * After a module's state or settings were saved. Secrets are left out.
		 *
		 * @param string $id    Module id.
		 * @param array  $old   array( 'on' => bool, 'settings' => array ) before.
		 * @param array  $new   The same after.
		 * @param int    $actor User ID, or 0 for WP-CLI.
		 */
		do_action(
			'wpe_tuo_settings_changed',
			$id,
			array(
				'on'       => $was_on,
				'settings' => self::without_secrets( $entry, $old ),
			),
			array(
				'on'       => $on,
				'settings' => self::without_secrets( $entry, $settings ),
			),
			$actor
		);
	}

	/**
	 * @param array<mixed> $data Decoded import.
	 * @return true|\WP_Error
	 */
	private static function check_shape( array $data ): bool|\WP_Error {
		$extra = array_diff_key( $data, array_flip( array( 'plugin', 'version', 'modules', 'settings' ) ) );
		if ( WPE_TUO_SLUG !== ( $data['plugin'] ?? null ) || array() !== $extra
			|| ! isset( $data['modules'], $data['settings'] ) || ! is_array( $data['modules'] ) || ! is_array( $data['settings'] )
			|| ( isset( $data['version'] ) && ! is_string( $data['version'] ) ) ) {
			return self::invalid_import();
		}
		foreach ( $data['modules'] as $id => $on ) {
			if ( ! is_string( $id ) || true !== $on ) {
				return self::invalid_import();
			}
			if ( null === ModuleIndex::get( $id ) ) {
				return self::unknown_module( $id );
			}
		}
		foreach ( $data['settings'] as $id => $settings ) {
			if ( ! is_string( $id ) || ! is_array( $settings ) ) {
				return self::invalid_import();
			}
			if ( null === ModuleIndex::get( $id ) ) {
				return self::unknown_module( $id );
			}
		}
		return true;
	}

	/**
	 * @param array<string, mixed> $entry    Index entry.
	 * @param array<string, mixed> $settings Settings.
	 * @return array<string, mixed>
	 */
	private static function without_secrets( array $entry, array $settings ): array {
		return array_diff_key( $settings, array_flip( (array) $entry['secrets'] ) );
	}

	/**
	 * @param string $id Module id as given.
	 */
	private static function unknown_module( string $id ): \WP_Error {
		/* translators: %s: module id. */
		return new \WP_Error( 'wpe_tuo_unknown_module', sprintf( __( 'There is no module called %s.', 'wpe-tuo' ), sanitize_key( $id ) ) );
	}

	private static function forbidden(): \WP_Error {
		return new \WP_Error( 'wpe_tuo_forbidden', __( 'You are not allowed to change WP-Edits.', 'wpe-tuo' ) );
	}

	private static function too_large(): \WP_Error {
		return new \WP_Error( 'wpe_tuo_import_too_large', __( 'The import file is larger than 256 KB.', 'wpe-tuo' ) );
	}

	private static function invalid_import(): \WP_Error {
		return new \WP_Error( 'wpe_tuo_import_invalid', __( 'This is not a WP-Edits export file.', 'wpe-tuo' ) );
	}
}
