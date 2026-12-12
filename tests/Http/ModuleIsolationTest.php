<?php
declare(strict_types=1);

namespace Tuonetti\WPEdits\Tests\Http;

/**
 * With one module on, a visitor's page loads only that module's code on top
 * of the all-off baseline. New modules are picked up from the index.
 */
final class ModuleIsolationTest extends HttpTestCase {

	/**
	 * Settings some modules need before they can run on the test site.
	 *
	 * @return array<string, mixed>
	 */
	private static function settings_for( string $id ): array {
		return match ( $id ) {
			// Every tick, so all of the module's code paths run.
			'frontend_cleanup' => array_fill_keys( array( 'emojis', 'embeds', 'rsd', 'wlw', 'shortlink', 'rest_link', 'feed_links', 'adjacent_posts', 'generators', 'jquery_migrate', 'dashicons', 'global_styles', 'self_pingbacks' ), true ) + array( 'block_css' => 'remove' ),
			'heartbeat_autosave' => array(
				'heartbeat_front' => 'off',
				'autosave'        => 120,
				'revisions'       => 5,
			),
			default            => array(),
		};
	}

	/**
	 * Real modules from the committed index, or one placeholder that skips while there are none.
	 *
	 * @return array<string, array{string}>
	 */
	public static function modules(): array {
		if ( ! class_exists( \Tuonetti\WPEdits\ModuleIndex::class, false ) ) {
			require_once dirname( __DIR__, 2 ) . '/src/ModuleIndex.php';
		}
		$out = array();
		foreach ( array_keys( \Tuonetti\WPEdits\ModuleIndex::all() ) as $id ) {
			$out[ $id ] = array( $id );
		}
		return array() === $out ? array( 'no modules yet' => array( '' ) ) : $out;
	}

	/**
	 * What the plugin cost a visitor's page view, from the probe mu-plugin.
	 *
	 * @return array{files: list<string>, hooks: list<string>, assets: list<string>}
	 */
	private function probe( string $path = '/' ): array {
		$body = $this->get( $path, array( 'X-WPE-Probe' => '1' ) )->body;
		$this->assertSame( 1, preg_match( '/<!--wpe-probe:(\{.*\})-->/s', $body, $m ), 'probe output missing' );
		return json_decode( $m[1], true );
	}

	private function turn_on( string $id ): void {
		if ( '' === $id ) {
			$this->markTestSkipped( 'No modules in the index yet.' );
		}
		$this->set_modules( array( $id ), array( $id => self::settings_for( $id ) ) );
		$this->wp( 'option', 'update', 'wpe_tuo_db_version', $this->wp( 'eval', 'echo WPE_TUO_VERSION;' ) );
	}

	protected function tearDown(): void {
		$this->set_modules( array() );
		parent::tearDown();
	}

	/**
	 * @dataProvider modules
	 */
	public function test_only_this_modules_files_load( string $id ): void {
		$this->turn_on( $id );
		$baseline = json_decode( (string) file_get_contents( __DIR__ . '/baselines/zero-cost.json' ), true );
		foreach ( $this->probe()['files'] as $file ) {
			if ( in_array( $file, $baseline['files'], true ) || str_starts_with( $file, "modules/{$id}/" ) || str_starts_with( $file, 'src/' ) ) {
				continue;
			}
			$this->fail( "{$id} loaded {$file} for a visitor" );
		}
		$this->addToAssertionCount( 1 );
	}

	/**
	 * @dataProvider modules
	 */
	public function test_no_plugin_assets_for_visitors_unless_module_declares_front_assets( string $id ): void {
		$this->turn_on( $id );
		$declares = '1' === $this->wp( 'eval', 'echo empty( \Tuonetti\WPEdits\Settings::catalogue( ' . var_export( $id, true ) . ' )["front_assets"] ) ? "0" : "1";' );
		if ( $declares ) {
			$this->markTestSkipped( "{$id} declares front-end assets." );
		}
		$this->assertSame( array(), $this->probe()['assets'] );
	}
}
