<?php
/**
 * Router for php -S built-in server.
 * Serves static files directly; routes everything else to index.php.
 */
$path = parse_url( $_SERVER['REQUEST_URI'], PHP_URL_PATH );
$file = $_SERVER['DOCUMENT_ROOT'] . $path;

if ( is_file( $file ) ) {
	return false; // Let the built-in server handle static files.
}

// Route to WordPress.
$_SERVER['PATH_INFO']       = $path;
$_SERVER['SCRIPT_NAME']     = '/index.php';
$_SERVER['SCRIPT_FILENAME'] = $_SERVER['DOCUMENT_ROOT'] . '/index.php';
$_SERVER['PHP_SELF']        = '/index.php';

require $_SERVER['DOCUMENT_ROOT'] . '/index.php';
