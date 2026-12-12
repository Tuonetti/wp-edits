<?php
/**
 * Agent abilities: input and output schemas.
 *
 * @package WP_Edits_By_Tuonetti
 */

declare(strict_types=1);

namespace Tuonetti\WPEdits\Modules\AgentAbilities;

use Tuonetti\WPEdits\ModuleIndex;
use Tuonetti\WPEdits\Modules\SiteHealth\Result;
use Tuonetti\WPEdits\Settings;

/**
 * JSON Schemas that WordPress checks before and after every call. Every object
 * closes its properties; the only open shape is a setting that maps names to integers.
 */
final class Schemas {

	/** Database cleanup items, as Cleaner counts them. */
	private const CLEANUP_ITEMS = array( 'revisions', 'auto_drafts', 'trash', 'transients', 'orphan_meta' );

	/**
	 * @return array<string, mixed>
	 */
	public static function module_id(): array {
		return array(
			'type'        => 'string',
			'enum'        => array_keys( ModuleIndex::all() ),
			'description' => __( 'Module id, as wp-edits/list-modules lists them.', 'wpe-tuo' ),
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function id_input(): array {
		return self::closed( array( 'id' => self::module_id() ), array( 'id' ) );
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function set_input(): array {
		return self::closed(
			array(
				'id' => self::module_id(),
				'on' => array(
					'type'        => 'boolean',
					'description' => __( 'True to turn the module on, false to turn it off.', 'wpe-tuo' ),
				),
			),
			array( 'id', 'on' )
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function update_input(): array {
		return self::closed(
			array(
				'id'       => self::module_id(),
				'settings' => self::settings(),
			),
			array( 'id', 'settings' )
		);
	}

	/**
	 * Every module's settings in one closed object, secrets left out; Settings::validate()
	 * then refuses keys that belong to another module and values out of range.
	 *
	 * @return array<string, mixed>
	 */
	public static function settings(): array {
		$properties = array();
		foreach ( array_keys( ModuleIndex::all() ) as $id ) {
			foreach ( (array) ( Settings::catalogue( $id )['settings'] ?? array() ) as $key => $field ) {
				if ( ! is_string( $key ) || ! is_array( $field ) || ! empty( $field['secret'] ) ) {
					continue;
				}
				$schema             = self::field( (string) ( $field['type'] ?? 'text' ) );
				$properties[ $key ] = isset( $properties[ $key ] ) && $properties[ $key ] !== $schema
					? array( 'type' => array_values( array_unique( array_merge( (array) $properties[ $key ]['type'], (array) $schema['type'] ) ) ) )
					: $schema;
			}
		}
		ksort( $properties );
		return array(
			'type'                 => 'object',
			'properties'           => $properties,
			'additionalProperties' => false,
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function list_output(): array {
		return self::closed(
			array(
				'modules' => array(
					'type'  => 'array',
					'items' => self::closed(
						array(
							'id'        => array( 'type' => 'string' ),
							'group'     => array( 'type' => 'string' ),
							'on'        => array( 'type' => 'boolean' ),
							'min_wp'    => array( 'type' => 'string' ),
							'available' => array( 'type' => 'boolean' ),
							'overlaps'  => self::strings(),
						)
					),
				),
			)
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function module_settings_output(): array {
		return self::closed(
			array(
				'id'          => array( 'type' => 'string' ),
				'settings'    => self::settings(),
				'secrets_set' => self::strings(),
			)
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function set_output(): array {
		return self::closed(
			array(
				'id' => array( 'type' => 'string' ),
				'on' => array( 'type' => 'boolean' ),
			)
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function update_output(): array {
		return self::closed(
			array(
				'id'       => array( 'type' => 'string' ),
				'settings' => self::settings(),
			)
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function health_output(): array {
		return self::closed(
			array(
				'checked_at' => array( 'type' => 'integer' ),
				'scheduled'  => array( 'type' => 'boolean' ),
				'results'    => array(
					'type'  => 'array',
					'items' => self::closed(
						array(
							'id'          => array( 'type' => 'string' ),
							'status'      => array(
								'type' => 'string',
								'enum' => Result::STATUSES,
							),
							'label'       => array( 'type' => 'string' ),
							'description' => array( 'type' => 'string' ),
							'actions'     => array( 'type' => 'string' ),
							'host_level'  => array( 'type' => 'boolean' ),
						)
					),
				),
			)
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function environment_output(): array {
		$text = array( 'type' => array( 'string', 'null' ) );
		return self::closed(
			array(
				'cdn'             => $text,
				'local_proxy'     => array( 'type' => 'boolean' ),
				'server'          => array( 'type' => 'string' ),
				'sapi'            => array( 'type' => 'string' ),
				'panel'           => $text,
				'managed'         => $text,
				'loopback'        => $text,
				'headers_present' => array(
					'type'  => array( 'array', 'null' ),
					'items' => array( 'type' => 'string' ),
				),
				'page_cache'      => array( 'type' => array( 'boolean', 'null' ) ),
				'object_cache'    => array( 'type' => 'boolean' ),
				'opcache'         => array( 'type' => 'boolean' ),
				'https'           => array( 'type' => 'boolean' ),
				'checked_at'      => array( 'type' => 'integer' ),
			)
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function cleanup_output(): array {
		return self::closed(
			array(
				'counts' => self::closed( array_fill_keys( self::CLEANUP_ITEMS, array( 'type' => 'integer' ) ) ),
			)
		);
	}

	/**
	 * JSON Schema for one setting type.
	 *
	 * @param string $type Setting type from the catalogue.
	 * @return array<string, mixed>
	 */
	private static function field( string $type ): array {
		switch ( $type ) {
			case 'bool':
				return array( 'type' => 'boolean' );
			case 'int':
				return array( 'type' => 'integer' );
			case 'email_list':
			case 'strings':
			case 'roles':
				return self::strings();
			case 'users':
				return array(
					'type'  => 'array',
					'items' => array( 'type' => array( 'integer', 'string' ) ),
				);
			case 'int_map':
				return array(
					'type'                 => 'object',
					'additionalProperties' => array( 'type' => 'integer' ),
				);
		}
		return array( 'type' => 'string' );
	}

	/**
	 * @return array<string, mixed>
	 */
	private static function strings(): array {
		return array(
			'type'  => 'array',
			'items' => array( 'type' => 'string' ),
		);
	}

	/**
	 * An object that allows only the given properties.
	 *
	 * @param array<string, array<string, mixed>> $properties Properties.
	 * @param list<string>                        $required   Required property names.
	 * @return array<string, mixed>
	 */
	private static function closed( array $properties, array $required = array() ): array {
		$schema = array(
			'type'                 => 'object',
			'properties'           => $properties,
			'additionalProperties' => false,
		);
		if ( array() !== $required ) {
			$schema['required'] = $required;
		}
		return $schema;
	}
}
