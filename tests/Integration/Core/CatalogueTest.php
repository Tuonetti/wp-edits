<?php
declare(strict_types=1);

namespace Tuonetti\WPEdits\Tests\Core;

use Tuonetti\WPEdits\ModuleIndex;
use Tuonetti\WPEdits\Overlaps;
use Tuonetti\WPEdits\Settings;
use Tuonetti\WPEdits\Tests\TestCase;

/**
 * Checks every real module (not the test fixtures) against the settings
 * contract and the catalogue rules. New modules are picked up from the index.
 */
final class CatalogueTest extends TestCase {

	/** Catalogue keys a module may have. */
	private const KEYS = array( 'id', 'group', 'title', 'description', 'min_wp', 'default_on', 'settings', 'risk', 'overlaps', 'install', 'uninstall', 'normalize', 'front_assets', 'overlap_notes', 'info' );

	/** Field keys a setting may have. */
	private const FIELD_KEYS = array( 'type', 'default', 'label', 'help', 'min', 'max', 'choices', 'choice_labels', 'pattern', 'max_length', 'secret', 'local', 'allow_http' );

	/** Field keys whose value the contract pins when it gives them. */
	private const PINNED = array( 'type', 'default', 'min', 'max', 'choices', 'max_length', 'secret', 'local', 'allow_http' );

	/** @var array<string, array<string, mixed>>|null */
	private static ?array $contract = null;

	/** @return array<string, array<string, mixed>> */
	private static function contract(): array {
		if ( null === self::$contract ) {
			self::$contract = require dirname( __DIR__, 2 ) . '/fixtures/contract.php';
		}
		return self::$contract;
	}

	/**
	 * Real modules from the index, or one placeholder that skips while there are none.
	 *
	 * @return array<string, array{string}>
	 */
	public static function modules(): array {
		$out = array();
		foreach ( ModuleIndex::all() as $id => $entry ) {
			if ( str_starts_with( $entry['boot'], 'modules/' ) ) {
				$out[ $id ] = array( $id );
			}
		}
		return array() === $out ? array( 'no modules yet' => array( '' ) ) : $out;
	}

	private function need_module( string $id ): void {
		if ( '' === $id ) {
			$this->markTestSkipped( 'No modules in the index yet.' );
		}
	}

	/**
	 * Some modules cannot be turned on with their defaults alone.
	 *
	 * @return array<string, mixed>
	 */
	private function input_for( string $id, int $admin ): array {
		return match ( $id ) {
			'client_mode' => array( 'users' => array( $admin ) ),
			default       => array(),
		};
	}

	public function test_every_real_module_is_in_the_contract(): void {
		foreach ( array_filter( array_keys( self::modules() ) ) as $id ) {
			if ( 'no modules yet' !== $id ) {
				$this->assertArrayHasKey( $id, self::contract(), "{$id} is not in the settings contract" );
			}
		}
		$this->assertCount( 32, self::contract() );
	}

	/**
	 * @dataProvider modules
	 */
	public function test_catalogue_is_complete( string $id ): void {
		$this->need_module( $id );
		$catalog  = Settings::catalogue( $id );
		$contract = self::contract()[ $id ];
		$this->assertIsArray( $catalog );
		$this->assertSame( array(), array_diff( array_keys( $catalog ), self::KEYS ), 'Unknown catalogue keys' );
		$this->assertSame( $id, $catalog['id'] );
		$this->assertSame( $contract['group'], $catalog['group'] );
		$this->assertSame( $contract['min_wp'], $catalog['min_wp'] );
		$this->assertSame( $contract['default_on'], $catalog['default_on'] );
		foreach ( array( 'title', 'description' ) as $key ) {
			$this->assertIsString( $catalog[ $key ] );
			$this->assertNotSame( '', trim( $catalog[ $key ] ), $key );
		}
		$source = (string) file_get_contents( WPE_TUO_DIR . 'modules/' . $id . '/module.php' );
		$this->assertMatchesRegularExpression( "/'title'\s*=>\s*__\(\s*'(?:[^'\\\\]|\\\\.)+',\s*'wpe-tuo'\s*\)/", $source, 'Title must be translatable' );
		$this->assertMatchesRegularExpression( "/'description'\s*=>\s*__\(\s*'(?:[^'\\\\]|\\\\.)+',\s*'wpe-tuo'\s*\)/", $source, 'Description must be translatable' );

		$this->assertSame( array_keys( $contract['settings'] ), array_keys( $catalog['settings'] ), 'Setting keys and order' );
		foreach ( $catalog['settings'] as $key => $field ) {
			$this->assertSame( array(), array_diff( array_keys( $field ), self::FIELD_KEYS ), "{$key}: unknown field keys" );
			$this->assertArrayHasKey( 'default', $field, $key );
			$this->assertIsString( $field['label'] ?? null, "{$key}: label" );
			foreach ( self::PINNED as $pinned ) {
				if ( array_key_exists( $pinned, $contract['settings'][ $key ] ) ) {
					$this->assertSame( $contract['settings'][ $key ][ $pinned ], $field[ $pinned ] ?? null, "{$key}: {$pinned}" );
				}
			}
			if ( in_array( $field['type'] ?? null, array( 'int', 'int_map' ), true ) ) {
				$this->assertTrue( isset( $field['min'], $field['max'] ), "{$key}: every number field has a range (1.1.0 audit W9)" );
			}
			if ( ! array_key_exists( 'secret', $contract['settings'][ $key ] ) ) {
				$this->assertEmpty( $field['secret'] ?? false, "{$key} is not a secret in the contract" );
			}
			if ( ! array_key_exists( 'local', $contract['settings'][ $key ] ) ) {
				$this->assertEmpty( $field['local'] ?? false, "{$key} is not site-specific in the contract" );
			}
			if ( 'users' === ( $field['type'] ?? null ) ) {
				$this->assertTrue( $field['local'] ?? false, "{$key}: user IDs belong to one site, so the field is local" );
			}
		}

		if ( isset( $catalog['risk'] ) ) {
			$this->assertIsString( $catalog['risk'] );
		}
		if ( isset( $catalog['front_assets'] ) ) {
			$this->assertIsBool( $catalog['front_assets'] );
		}
		$this->assertSame( array(), array_diff( (array) ( $catalog['overlaps'] ?? array() ), Overlaps::categories() ), 'Unknown overlap category' );
		$this->assertSame( array(), array_diff( array_keys( (array) ( $catalog['overlap_notes'] ?? array() ) ), (array) ( $catalog['overlaps'] ?? array() ) ), 'A note for a category the module does not list' );
		foreach ( array( 'install', 'uninstall', 'normalize', 'info' ) as $hook ) {
			if ( isset( $catalog[ $hook ] ) ) {
				$this->assertTrue( is_string( $catalog[ $hook ] ) && is_callable( $catalog[ $hook ] ), "{$hook} must be a callable string" );
			}
		}
	}

	/**
	 * @dataProvider modules
	 */
	public function test_defaults_validate( string $id ): void {
		$this->need_module( $id );
		$checked = Settings::validate( $id, ModuleIndex::get( $id )['defaults'] );
		$this->assertNotWPError( $checked );
	}

	/**
	 * @dataProvider modules
	 */
	public function test_catalogue_has_no_side_effects( string $id ): void {
		$this->need_module( $id );
		$hooks = count( $GLOBALS['wp_filter'], COUNT_RECURSIVE );
		ob_start();
		$catalog = require WPE_TUO_DIR . 'modules/' . $id . '/module.php';
		$this->assertSame( '', ob_get_clean() );
		$this->assertIsArray( $catalog );
		$this->assertSame( $hooks, count( $GLOBALS['wp_filter'], COUNT_RECURSIVE ) );
	}

	/**
	 * @dataProvider modules
	 */
	public function test_on_then_off_leaves_no_hooks( string $id ): void {
		$this->need_module( $id );
		if ( version_compare( $GLOBALS['wp_version'], ModuleIndex::get( $id )['min_wp'], '<' ) ) {
			$this->markTestSkipped( "{$id} needs a newer WordPress." );
		}
		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin );
		$this->set_modules( array() );
		$cron_before = $this->plugin_cron_hooks();

		$this->assertTrue( Settings::save_module( $id, true, $this->input_for( $id, $admin ), $admin, true ) );
		$this->boot( $id );
		$this->assertTrue( Settings::save_module( $id, false, array(), $admin ) );
		$this->assertSame( $cron_before, $this->plugin_cron_hooks(), 'Cron events left after turning off' );

		$this->_restore_hooks();
		$this->assertSame( array(), $this->module_callbacks( $id ), 'Callbacks left after the hooks were restored' );
		$this->_backup_hooks();
	}

	/** @return list<string> Scheduled hooks that belong to the plugin. */
	private function plugin_cron_hooks(): array {
		$hooks = array();
		foreach ( (array) _get_cron_array() as $events ) {
			foreach ( array_keys( (array) $events ) as $hook ) {
				if ( str_starts_with( (string) $hook, 'wpe_tuo_' ) ) {
					$hooks[] = (string) $hook;
				}
			}
		}
		sort( $hooks );
		return $hooks;
	}

	/** @return list<string> Hook callbacks defined in the module's folder. */
	private function module_callbacks( string $id ): array {
		$dir   = realpath( WPE_TUO_DIR . 'modules/' . $id ) . '/';
		$found = array();
		foreach ( $GLOBALS['wp_filter'] as $hook => $wp_hook ) {
			foreach ( $wp_hook->callbacks as $callbacks ) {
				foreach ( $callbacks as $callback ) {
					$fn = $callback['function'];
					try {
						$ref = is_array( $fn ) ? new \ReflectionMethod( $fn[0], $fn[1] ) : ( $fn instanceof \Closure ? new \ReflectionFunction( $fn ) : null );
					} catch ( \ReflectionException $e ) {
						continue;
					}
					if ( null !== $ref && str_starts_with( (string) realpath( (string) $ref->getFileName() ), $dir ) ) {
						$found[] = (string) $hook;
					}
				}
			}
		}
		return $found;
	}
}
