<?php
/**
 * The plugin's stored settings.
 *
 * @package WP_Edits_By_Tuonetti
 */

declare(strict_types=1);

namespace Tuonetti\WPEdits;

/**
 * Reads and writes the one autoloaded option, wpe_tuo_options:
 * array( 'modules' => array( id => true ), 'settings' => array( id => array() ) ).
 */
final class Options {

	public const KEY = 'wpe_tuo_options';

	/**
	 * The whole stored option, always in the expected shape.
	 *
	 * @return array{modules: array<string, bool>, settings: array<string, array<string, mixed>>}
	 */
	public static function all(): array {
		return self::normalise( get_option( self::KEY, array() ) );
	}

	/**
	 * One module's stored settings, without defaults.
	 *
	 * @param string $id Module id.
	 * @return array<string, mixed>
	 */
	public static function stored( string $id ): array {
		$all = self::all();
		return $all['settings'][ $id ] ?? array();
	}

	/**
	 * Whether a module is ticked. Says nothing about whether it can run here.
	 *
	 * @param string $id Module id.
	 */
	public static function is_on( string $id ): bool {
		return isset( self::all()['modules'][ $id ] );
	}

	/**
	 * One module's settings: index defaults, with each stored value of the same type laid over them.
	 *
	 * @param string $id Module id.
	 * @return array<string, mixed>
	 */
	public static function settings( string $id ): array {
		$entry = ModuleIndex::get( $id );
		return self::merge( null === $entry ? array() : (array) $entry['defaults'], self::stored( $id ) );
	}

	/**
	 * Lay stored values over defaults. Unknown keys and values of another type
	 * than the default (a number stored as text, a list stored as a string) are dropped.
	 *
	 * @param array<string, mixed> $defaults Defaults from the index.
	 * @param array<mixed>         $stored   Stored settings, any shape.
	 * @return array<string, mixed>
	 */
	public static function merge( array $defaults, array $stored ): array {
		$out = $defaults;
		foreach ( $defaults as $key => $default ) {
			if ( array_key_exists( $key, $stored ) && get_debug_type( $stored[ $key ] ) === get_debug_type( $default ) ) {
				$out[ $key ] = $stored[ $key ];
			}
		}
		return $out;
	}

	/**
	 * Replace the whole option. Callers validate first; this only fixes the shape.
	 *
	 * @param array<mixed> $all The new option.
	 */
	public static function write( array $all ): void {
		update_option( self::KEY, self::normalise( $all ), true );
	}

	/**
	 * Whether the kill switch WPE_TUO_DISABLE_MODULES (ids, comma-separated, or "all") names a module.
	 *
	 * @param string $id Module id.
	 */
	public static function killed( string $id ): bool {
		if ( ! defined( 'WPE_TUO_DISABLE_MODULES' ) ) {
			return false;
		}
		$list = array_map( 'trim', explode( ',', strtolower( (string) constant( 'WPE_TUO_DISABLE_MODULES' ) ) ) );
		return in_array( 'all', $list, true ) || in_array( $id, $list, true );
	}

	/**
	 * Put any stored value into the expected shape. Anything else is dropped.
	 *
	 * @param mixed $value Stored value.
	 * @return array{modules: array<string, bool>, settings: array<string, array<string, mixed>>}
	 */
	public static function normalise( mixed $value ): array {
		$out = array(
			'modules'  => array(),
			'settings' => array(),
		);
		if ( ! is_array( $value ) ) {
			return $out;
		}
		if ( isset( $value['modules'] ) && is_array( $value['modules'] ) ) {
			foreach ( $value['modules'] as $id => $on ) {
				if ( is_string( $id ) && true === $on ) {
					$out['modules'][ $id ] = true;
				}
			}
		}
		if ( isset( $value['settings'] ) && is_array( $value['settings'] ) ) {
			foreach ( $value['settings'] as $id => $settings ) {
				if ( is_string( $id ) && is_array( $settings ) ) {
					$out['settings'][ $id ] = $settings;
				}
			}
		}
		return $out;
	}
}
