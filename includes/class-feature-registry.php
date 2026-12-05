<?php
/**
 * Feature registry: each file in features/ registers one feature.
 *
 * @package WP_Edits_By_Tuonetti
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keeps the list of features and reads their stored settings.
 */
class WPE_Tuo_Features {
	/** @var array<string,array> */
	private static $registry = [];

	/** Single option key for all plugin data */
	const OPTION_KEY = 'wpe_tuo_options';

	/**
	 * Register a feature.
	 *
	 * $args keys:
	 *   id (string)        — unique slug
	 *   title (string)
	 *   description (string)
	 *   default (bool)     — whether enabled by default
	 *   callback (callable) — receives $settings array
	 *   fields (array)     — optional extra settings:
	 *     [ 'id', 'label', 'type' (text|textarea|number|select|checkbox),
	 *       'default', 'help', 'options' (for select),
	 *       'min', 'max' (for number),
	 *       'sanitize' (text|url|html — controls how the value is stored) ]
	 */
	public static function register( array $args ) {
		if ( empty( $args['id'] ) || empty( $args['title'] ) || empty( $args['callback'] ) ) {
			return;
		}
		$id                  = sanitize_key( $args['id'] );
		$args['default']     = isset( $args['default'] ) ? (bool) $args['default'] : false;
		$args['description'] = isset( $args['description'] ) ? (string) $args['description'] : '';
		$args['fields']      = isset( $args['fields'] ) && is_array( $args['fields'] ) ? $args['fields'] : [];
		self::$registry[ $id ] = $args;
	}

	/** @return array<string,array> */
	public static function all(): array {
		return self::$registry;
	}

	/** Get the full stored options array */
	public static function get_options(): array {
		$opts = get_option( self::OPTION_KEY, [] );
		return wp_parse_args( is_array( $opts ) ? $opts : [], [
			'features'         => [],
			'feature_settings' => [],
		] );
	}

	/** Return true if a feature is enabled */
	public static function is_enabled( string $feature_id ): bool {
		$opts = self::get_options();
		return ! empty( $opts['features'][ $feature_id ] );
	}

	/** Get stored settings for a feature */
	public static function get_feature_settings( string $feature_id ): array {
		$opts = self::get_options();
		return isset( $opts['feature_settings'][ $feature_id ] ) && is_array( $opts['feature_settings'][ $feature_id ] )
			? $opts['feature_settings'][ $feature_id ]
			: [];
	}

	/** Execute callbacks for all enabled features */
	public static function run_enabled_features() {
		foreach ( self::all() as $id => $def ) {
			if ( ! self::is_enabled( $id ) ) {
				continue;
			}
			$settings = self::get_feature_settings( $id );
			// Fill in declared field defaults for any missing keys
			foreach ( $def['fields'] as $field ) {
				$fid = isset( $field['id'] ) ? sanitize_key( $field['id'] ) : '';
				if ( $fid && ! isset( $settings[ $fid ] ) && array_key_exists( 'default', $field ) ) {
					$settings[ $fid ] = $field['default'];
				}
			}
			call_user_func( $def['callback'], $settings );
		}
	}
}

if ( ! function_exists( 'wpe_register_feature' ) ) {
	function wpe_register_feature( array $args ) {
		WPE_Tuo_Features::register( $args );
	}
}
