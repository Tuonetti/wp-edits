<?php
/**
 * Test bootstrap. The integration suite runs inside WordPress through the
 * WordPress test library; the HTTP suite talks to a site served by `php -S`.
 * Set both up first: bash tests/bin/install-wp.sh [version]
 */

declare(strict_types=1);

$wpe_env_file = __DIR__ . '/tmp/env.php';
if ( ! is_readable( $wpe_env_file ) ) {
	fwrite( STDERR, "Run bash tests/bin/install-wp.sh first.\n" );
	exit( 1 );
}

$wpe_suite = '';
foreach ( $GLOBALS['argv'] ?? array() as $i => $arg ) {
	if ( '--testsuite' === $arg ) {
		$wpe_suite = (string) ( $GLOBALS['argv'][ $i + 1 ] ?? '' );
	} elseif ( str_starts_with( (string) $arg, '--testsuite=' ) ) {
		$wpe_suite = substr( (string) $arg, 12 );
	}
}

require dirname( __DIR__ ) . '/vendor/autoload.php';

if ( 'http' === $wpe_suite ) {
	require __DIR__ . '/Http/bootstrap.php';
	return;
}

if ( '' === $wpe_suite ) {
	fwrite( STDERR, "Choose a suite: --testsuite integration or --testsuite http (composer test runs both).\n" );
	exit( 1 );
}

require __DIR__ . '/Integration/bootstrap.php';
