<?php
declare(strict_types=1);

namespace Tuonetti\WPEdits\Tests;

/**
 * Base for tests that run inside WordPress. Hooks and the database are
 * restored after each test by the WordPress test library.
 */
abstract class TestCase extends \WP_UnitTestCase {

	/**
	 * An admin screen set by one test must not make is_admin() true in the next.
	 */
	/**
	 * Request globals that tests change; restored after each test so one test's
	 * admin screen or login page never leaks into the next.
	 */
	private string $pagenow_before = '';

	public function set_up(): void {
		parent::set_up();
		$this->pagenow_before = (string) ( $GLOBALS['pagenow'] ?? '' );
	}

	public function tear_down(): void {
		unset( $GLOBALS['current_screen'] );
		$GLOBALS['pagenow'] = $this->pagenow_before;
		parent::tear_down();
	}

	/**
	 * Store which modules are on and their settings.
	 *
	 * @param list<string>                        $on       Module ids to turn on.
	 * @param array<string, array<string, mixed>> $settings Settings per module id.
	 */
	protected function set_modules( array $on, array $settings = array() ): void {
		update_option(
			'wpe_tuo_options',
			array(
				'modules'  => array_fill_keys( $on, true ),
				'settings' => $settings,
			)
		);
	}

	/**
	 * Run one module's boot closure with its stored settings, as the loader would.
	 *
	 * @param string $id Module id from the index.
	 */
	protected function boot( string $id ): void {
		$loader = new \Tuonetti\WPEdits\Loader( \Tuonetti\WPEdits\Options::all(), $GLOBALS['wp_version'], \Tuonetti\WPEdits\ModuleIndex::all() );
		$this->assertTrue( $loader->boot_one( $id, \Tuonetti\WPEdits\Options::settings( $id ) ), "Module {$id} did not boot" );
	}

	/**
	 * Run a handler that ends in a redirect and return where it went.
	 *
	 * @param callable $handler The handler.
	 */
	protected function redirect_of( callable $handler ): string {
		add_filter(
			'wp_redirect',
			static function ( $location ) {
				throw new Redirected( (string) $location );
			}
		);
		try {
			$handler();
		} catch ( Redirected $redirect ) {
			return $redirect->location;
		}
		$this->fail( 'The handler did not redirect' );
	}
}
