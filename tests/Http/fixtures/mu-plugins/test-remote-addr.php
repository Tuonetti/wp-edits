<?php
/**
 * Test site only (never shipped): lets a test pretend to be a visitor from
 * another address, and shows the address WordPress sees.
 */

if ( isset( $_SERVER['HTTP_X_TEST_REMOTE_ADDR'] ) && filter_var( $_SERVER['HTTP_X_TEST_REMOTE_ADDR'], FILTER_VALIDATE_IP ) ) {
	$_SERVER['REMOTE_ADDR'] = $_SERVER['HTTP_X_TEST_REMOTE_ADDR'];
}

if ( isset( $_GET['wpe_test_echo_ip'] ) ) {
	header( 'Content-Type: text/plain' );
	echo 'REMOTE_ADDR=' . $_SERVER['REMOTE_ADDR'];
	exit;
}
