<?php
declare(strict_types=1);

namespace Tuonetti\WPEdits\Tests\Core;

use Tuonetti\WPEdits\Loader;
use Tuonetti\WPEdits\Tests\TestCase;

final class LoaderTest extends TestCase {

	private string $log_file;
	private string $old_log;

	public function set_up(): void {
		parent::set_up();
		$GLOBALS['wpe_fixture_boots'] = array();
		$this->log_file               = (string) tempnam( sys_get_temp_dir(), 'wpe-log' );
		$this->old_log                = (string) ini_get( 'error_log' );
		ini_set( 'error_log', $this->log_file );
	}

	public function tear_down(): void {
		ini_set( 'error_log', $this->old_log );
		unlink( $this->log_file );
		parent::tear_down();
	}

	/** @return array<string, array<string, mixed>> */
	private function index( array $overrides = array() ): array {
		$index = array(
			'alpha' => array(
				'group'      => 'speed',
				'min_wp'     => '6.6',
				'default_on' => false,
				'boot'       => 'tests/fixtures/modules/alpha/boot.php',
				'defaults'   => array( 'x' => 1, 'y' => 3 ),
				'secrets'    => array(),
			),
			'beta'  => array(
				'group'      => 'security',
				'min_wp'     => '6.6',
				'default_on' => true,
				'boot'       => 'tests/fixtures/modules/beta/boot.php',
				'defaults'   => array( 'secret_key' => '', 'z' => false ),
				'secrets'    => array( 'secret_key' ),
			),
		);
		return array_replace_recursive( $index, $overrides );
	}

	private function options( array $modules, array $settings = array() ): array {
		return array( 'modules' => $modules, 'settings' => $settings );
	}

	private function booted_files(): array {
		return array_values( array_filter( get_included_files(), static fn( $f ) => str_contains( $f, 'tests/fixtures/modules/beta/boot.php' ) ) );
	}

	public function test_boots_only_ticked_modules(): void {
		$before = $this->booted_files();
		$loader = new Loader( $this->options( array( 'alpha' => true, 'beta' => false ) ), '7.1', $this->index() );
		$this->assertSame( array( 'alpha' ), $loader->load() );
		$this->assertSame( $before, $this->booted_files(), 'beta boot file must not be included' );
		$this->assertSame( array( 'alpha' ), array_column( $GLOBALS['wpe_fixture_boots'], 0 ) );
	}

	public function test_unknown_id_is_ignored_and_logged_once(): void {
		$options = $this->options( array( 'ghost' => true ) );
		$this->assertSame( array(), ( new Loader( $options, '7.1', $this->index() ) )->load() );
		$this->assertSame( array(), ( new Loader( $options, '7.1', $this->index() ) )->load() );
		$log = (string) file_get_contents( $this->log_file );
		$this->assertSame( 1, substr_count( $log, 'WP-Edits: unknown module id ignored: ghost' ) );
	}

	public function test_path_like_id_never_included(): void {
		$before  = array_filter( get_included_files(), static fn( $f ) => str_starts_with( $f, WPE_TUO_DIR ) && ! str_starts_with( $f, WPE_TUO_DIR . 'vendor/' ) );
		$options = $this->options( array( '../../wp-config' => true, 'alpha/../beta' => true, 'tests/fixtures/modules/beta/boot.php' => true ) );
		$this->assertSame( array(), ( new Loader( $options, '7.1', $this->index() ) )->load() );
		$this->assertSame( $before, array_filter( get_included_files(), static fn( $f ) => str_starts_with( $f, WPE_TUO_DIR ) && ! str_starts_with( $f, WPE_TUO_DIR . 'vendor/' ) ) );
		$this->assertSame( array(), $GLOBALS['wpe_fixture_boots'] );
	}

	public function test_module_needing_newer_wordpress_stays_off(): void {
		$index  = $this->index( array( 'alpha' => array( 'min_wp' => '99.0' ) ) );
		$loader = new Loader( $this->options( array( 'alpha' => true ) ), '7.1', $index );
		$this->assertSame( array(), $loader->load() );
	}

	public function test_kill_switch_all_and_list(): void {
		$options = $this->options( array( 'alpha' => true, 'beta' => true ) );
		$this->assertSame( array(), ( new Loader( $options, '7.1', $this->index(), 'all' ) )->load() );
		$this->assertSame( array( 'beta' ), ( new Loader( $options, '7.1', $this->index(), 'alpha' ) )->load() );
		$this->assertSame( array(), ( new Loader( $options, '7.1', $this->index(), 'beta, alpha' ) )->load() );
		$this->assertSame( array( 'alpha', 'beta' ), ( new Loader( $options, '7.1', $this->index(), '' ) )->load() );
	}

	public function test_module_receives_defaults_merged(): void {
		$loader = new Loader( $this->options( array( 'alpha' => true ), array( 'alpha' => array( 'x' => 2 ) ) ), '7.1', $this->index() );
		$loader->load();
		$this->assertSame( array( 'alpha', array( 'x' => 2, 'y' => 3 ) ), $GLOBALS['wpe_fixture_boots'][0] );
	}

	public function test_module_receives_only_its_own_settings(): void {
		$settings = array(
			'alpha' => array( 'x' => 2, 'z' => true, 'stray' => 'no' ),
			'beta'  => array( 'z' => true ),
		);
		( new Loader( $this->options( array( 'alpha' => true ), $settings ), '7.1', $this->index() ) )->load();
		$this->assertSame( array( 'x' => 2, 'y' => 3 ), $GLOBALS['wpe_fixture_boots'][0][1] );
	}

	public function test_odd_stored_shapes_boot_nothing(): void {
		foreach ( array( array(), array( 'modules' => 'alpha' ), array( 'modules' => array( 'alpha' ) ), array( 'features' => array( 'alpha' => true ) ) ) as $options ) {
			$this->assertSame( array(), ( new Loader( $options, '7.1', $this->index() ) )->load() );
		}
	}

	public function test_build_index_from_fixture_catalogues(): void {
		$out = (string) tempnam( sys_get_temp_dir(), 'wpe-index' );
		$cmd = sprintf( '%s %s --modules-dir=tests/fixtures/modules --out=%s 2>&1', PHP_BINARY, escapeshellarg( WPE_TUO_DIR . 'scripts/build-index.php' ), escapeshellarg( $out ) );
		exec( 'cd ' . escapeshellarg( WPE_TUO_DIR ) . ' && ' . $cmd, $lines, $code );
		$this->assertSame( 0, $code, implode( "\n", $lines ) );
		$code_text = (string) file_get_contents( $out );
		unlink( $out );
		$this->assertStringContainsString( "'boot' => 'tests/fixtures/modules/alpha/boot.php'", $code_text );
		$this->assertStringContainsString( "'secret_key'", $code_text );
		$this->assertMatchesRegularExpression( "/'secrets' =>\s*array \(\s*0 => 'secret_key'/", $code_text );
	}
}
