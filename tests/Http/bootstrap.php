<?php
/**
 * Starts the test site under `php -S` for the HTTP suite and stops it afterwards.
 */

declare(strict_types=1);

$wpe_env = require dirname( __DIR__ ) . '/tmp/env.php';

$wpe_server = proc_open(
	array( PHP_BINARY, '-S', '127.0.0.1:' . $wpe_env['port'], '-t', $wpe_env['site_dir'], dirname( __DIR__ ) . '/bin/router.php' ),
	array(
		0 => array( 'file', '/dev/null', 'r' ),
		1 => array( 'file', dirname( __DIR__ ) . '/tmp/php-server.log', 'a' ),
		2 => array( 'file', dirname( __DIR__ ) . '/tmp/php-server.log', 'a' ),
	),
	$wpe_pipes
);
if ( ! is_resource( $wpe_server ) ) {
	fwrite( STDERR, "Could not start php -S.\n" );
	exit( 1 );
}
register_shutdown_function(
	static function () use ( $wpe_server ): void {
		proc_terminate( $wpe_server );
	}
);

$wpe_ready = false;
for ( $i = 0; $i < 50; $i++ ) {
	$socket = @fsockopen( '127.0.0.1', (int) $wpe_env['port'], $errno, $errstr, 0.2 );
	if ( $socket ) {
		fclose( $socket );
		$wpe_ready = true;
		break;
	}
	usleep( 100000 );
}
if ( ! $wpe_ready ) {
	fwrite( STDERR, "php -S did not start on port {$wpe_env['port']}.\n" );
	exit( 1 );
}
