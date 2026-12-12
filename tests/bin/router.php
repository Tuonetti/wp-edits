<?php
/**
 * Router for `php -S`: real files and folders as they are, everything else
 * through WordPress's index.php (pretty permalinks, /wp-json/).
 */

$wpe_root = $_SERVER['DOCUMENT_ROOT'];
$wpe_path = (string) parse_url( $_SERVER['REQUEST_URI'], PHP_URL_PATH );

if ( '/' !== $wpe_path && file_exists( $wpe_root . $wpe_path ) ) {
	return false;
}

$_SERVER['SCRIPT_NAME']     = '/index.php';
$_SERVER['SCRIPT_FILENAME'] = $wpe_root . '/index.php';
$_SERVER['PHP_SELF']        = '/index.php';
chdir( $wpe_root );
require $wpe_root . '/index.php';
