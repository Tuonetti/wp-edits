<?php
/**
 * Loads WordPress with this plugin active, through the WordPress test library.
 */

declare(strict_types=1);

$wpe_env = require dirname( __DIR__ ) . '/tmp/env.php';

define( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH', dirname( __DIR__, 2 ) . '/vendor/yoast/phpunit-polyfills' );
define( 'WPE_TUO_TESTS', true );

require $wpe_env['tests_dir'] . '/includes/functions.php';

// Tests see the real modules plus the fixture modules. Build that index and load
// it before the plugin, so the plugin's autoloader never loads src/ModuleIndex.php.
$wpe_root = dirname( __DIR__, 2 );
exec(
	'cd ' . escapeshellarg( $wpe_root ) . ' && ' . escapeshellarg( PHP_BINARY ) . ' scripts/build-index.php'
	. ' --modules-dir=modules --modules-dir=tests/fixtures/modules --out=tests/tmp/ModuleIndex-tests.php 2>&1',
	$wpe_lines,
	$wpe_code
);
if ( 0 !== $wpe_code ) {
	fwrite( STDERR, implode( "\n", $wpe_lines ) . "\n" );
	exit( 1 );
}
require $wpe_root . '/tests/tmp/ModuleIndex-tests.php';
require $wpe_root . '/tests/fixtures/modules/gamma/GammaHooks.php';

// WordPress loads the plugin itself, from wp-content/plugins, as on a real site.
tests_add_filter(
	'pre_option_active_plugins',
	static function () {
		return array( 'wp-edits-by-tuonetti/wp-edits-by-tuonetti.php' );
	}
);

// Tests start with every module off. A fresh install turns on the default modules
// (UpgradeTest covers that); here that would boot them for the whole run.
tests_add_filter(
	'plugins_loaded',
	static function () {
		if ( false === get_option( 'wpe_tuo_db_version' ) ) {
			update_option(
				'wpe_tuo_options',
				array(
					'modules'  => array(),
					'settings' => array(),
				)
			);
			update_option( 'wpe_tuo_db_version', WPE_TUO_VERSION );
		}
	},
	0
);

require $wpe_env['tests_dir'] . '/includes/bootstrap.php';
