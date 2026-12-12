<?php
declare(strict_types=1);

namespace Tuonetti\WPEdits\Tests\Http;

/**
 * The `wp wp-edits` commands, run against the test site with the fixture
 * modules loaded through WP-CLI's --require.
 */
final class CliTest extends HttpTestCase {

	private const SECRET = 'https://hooks.example.com/s3cr3t-path';

	public static function setUpBeforeClass(): void {
		parent::setUpBeforeClass();
		$root = dirname( __DIR__, 2 );
		exec(
			'cd ' . escapeshellarg( $root ) . ' && ' . escapeshellarg( PHP_BINARY ) . ' scripts/build-index.php'
			. ' --modules-dir=modules --modules-dir=tests/fixtures/modules --out=tests/tmp/ModuleIndex-tests.php 2>&1',
			$lines,
			$code
		);
		if ( 0 !== $code ) {
			throw new \RuntimeException( implode( "\n", $lines ) );
		}
	}

	protected function setUp(): void {
		parent::setUp();
		$this->wp_result( 'option', 'delete', 'wpe_tuo_options' );
	}

	protected function tearDown(): void {
		$this->wp_result( 'option', 'delete', 'wpe_tuo_options' );
		parent::tearDown();
	}

	/**
	 * Run `wp wp-edits ...` with the fixture modules.
	 *
	 * @return array{code:int, out:string, err:string}
	 */
	private function cli( string ...$args ): array {
		$root = dirname( __DIR__, 2 );
		return $this->wp_result(
			'--require=' . $root . '/tests/tmp/ModuleIndex-tests.php',
			'--require=' . $root . '/tests/fixtures/modules/gamma/GammaHooks.php',
			'wp-edits',
			...$args
		);
	}

	private function ok( string ...$args ): string {
		$r = $this->cli( ...$args );
		$this->assertSame( 0, $r['code'], 'wp wp-edits ' . implode( ' ', $args ) . " failed:\n" . $r['err'] . $r['out'] );
		return $r['out'];
	}

	/** @return array<string, mixed> */
	private function gamma_settings(): array {
		return json_decode( $this->ok( 'settings', 'get', 'gamma', '--format=json' ), true );
	}

	private function gamma_status(): string {
		foreach ( json_decode( $this->ok( 'module', 'list', '--format=json' ), true ) as $row ) {
			if ( 'gamma' === $row['id'] ) {
				return $row['status'];
			}
		}
		$this->fail( 'gamma missing from module list' );
	}

	public function test_module_on_off_round_trip(): void {
		$this->assertSame( 'off', $this->gamma_status() );
		$this->ok( 'module', 'on', 'gamma', '--place=there', '--count=120', '--yes' );
		$this->assertSame( 'on', $this->gamma_status() );
		$settings = $this->gamma_settings();
		$this->assertSame( 'there', $settings['place'] );
		$this->assertSame( 120, $settings['count'] );
		$this->assertSame( '', $settings['hook_url'] );
		$this->ok( 'module', 'off', 'gamma' );
		$this->assertSame( 'off', $this->gamma_status() );
		$this->assertSame( 'there', $this->gamma_settings()['place'], 'Settings are kept when a module is turned off' );
	}

	public function test_invalid_value_exits_with_error_and_changes_nothing(): void {
		$r = $this->cli( 'module', 'on', 'gamma', '--place=gone', '--yes' );
		$this->assertNotSame( 0, $r['code'] );
		$this->assertStringContainsString( 'Error:', $r['err'] );
		$this->assertSame( 'off', $this->gamma_status() );
		$this->assertSame( 'here', $this->gamma_settings()['place'] );
		$this->assertNotSame( 0, $this->cli( 'module', 'on', 'gamma', '--nonsense=1', '--yes' )['code'], 'Unknown setting key' );
		$this->assertNotSame( 0, $this->cli( 'settings', 'set', 'gamma', 'count', 'many' )['code'] );
		$this->assertSame( 60, $this->gamma_settings()['count'] );
	}

	public function test_unknown_module_refused(): void {
		foreach ( array( array( 'module', 'on', 'nope' ), array( 'module', 'off', 'nope' ), array( 'settings', 'get', 'nope' ), array( 'settings', 'set', 'nope', 'a', 'b' ) ) as $args ) {
			$r = $this->cli( ...$args );
			$this->assertNotSame( 0, $r['code'], implode( ' ', $args ) );
			$this->assertStringContainsString( 'nope', $r['err'] );
		}
	}

	public function test_risky_module_needs_yes(): void {
		$r = $this->cli( 'module', 'on', 'gamma' );
		$this->assertNotSame( 0, $r['code'] );
		$this->assertStringContainsString( '--yes', $r['err'] );
		$this->assertStringContainsString( 'Fixture risk text.', $r['err'] );
		$this->assertSame( 'off', $this->gamma_status() );
	}

	public function test_secrets_masked_in_get_and_export(): void {
		$this->ok( 'settings', 'set', 'gamma', 'hook_url', self::SECRET );
		$this->assertSame( '(set)', $this->gamma_settings()['hook_url'] );
		$table = $this->ok( 'settings', 'get', 'gamma' );
		$this->assertStringContainsString( '(set)', $table );
		$this->assertStringNotContainsString( 's3cr3t', $table );
		$this->assertStringNotContainsString( 's3cr3t', $this->ok( 'settings', 'export' ) );
		$this->assertStringContainsString( 's3cr3t', $this->wp( 'option', 'get', 'wpe_tuo_options', '--format=json' ), 'The secret itself is stored' );
	}

	public function test_list_values_from_commas_or_json(): void {
		$this->ok( 'settings', 'set', 'gamma', 'paths', '/a, /b' );
		$this->assertSame( array( '/a', '/b' ), $this->gamma_settings()['paths'] );
		$this->ok( 'settings', 'set', 'gamma', 'paths', '["/c"]' );
		$this->assertSame( array( '/c' ), $this->gamma_settings()['paths'] );
		$this->ok( 'settings', 'set', 'gamma', 'who', 'administrator,editor' );
		$this->assertSame( array( 'administrator', 'editor' ), $this->gamma_settings()['who'] );
		$this->assertNotSame( 0, $this->cli( 'settings', 'set', 'gamma', 'paths', 'no-slash' )['code'] );
	}

	public function test_export_import_round_trip(): void {
		$file = sys_get_temp_dir() . '/wpe-cli-export-' . getmypid() . '.json';
		$this->ok( 'module', 'on', 'gamma', '--place=there', '--yes' );
		$this->ok( 'settings', 'export', '--file=' . $file );
		$export = json_decode( (string) file_get_contents( $file ), true );
		$this->assertSame( array( 'gamma' => true ), $export['modules'] );
		$this->wp( 'option', 'delete', 'wpe_tuo_options' );
		$this->assertSame( 'off', $this->gamma_status() );
		$r = $this->cli( 'settings', 'import', $file );
		$this->assertNotSame( 0, $r['code'], 'A risky module in the import needs --yes' );
		$this->assertStringContainsString( '--yes', $r['err'] );
		$this->ok( 'settings', 'import', $file, '--yes' );
		$this->assertSame( 'on', $this->gamma_status() );
		$this->assertSame( 'there', $this->gamma_settings()['place'] );
		$this->assertNotSame( 0, $this->cli( 'settings', 'import', $file . '.missing' )['code'] );
		unlink( $file );
	}
}
