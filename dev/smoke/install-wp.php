<?php
/**
 * Headless WordPress install + configure for smoke tests.
 *
 * Usage: php install-wp.php <wp-root>
 */

if ( $argc < 2 ) {
	fwrite( STDERR, "Usage: php install-wp.php <wp-root>\n" );
	exit( 1 );
}

$wp_root = rtrim( $argv[1], '/' );

define( 'ABSPATH', $wp_root . '/' );
define( 'WP_INSTALLING', true );

// Load WordPress.
require_once ABSPATH . 'wp-load.php';
require_once ABSPATH . 'wp-admin/includes/upgrade.php';

// Install.
$result = wp_install(
	'AI First SaaS Smoke Test',
	'admin',
	'admin@example.com',
	true,
	'',
	'admin123'
);

if ( is_wp_error( $result ) ) {
	fwrite( STDERR, 'Install failed: ' . $result->get_error_message() . "\n" );
	exit( 1 );
}

echo "WordPress installed. User: admin / admin123\n";

// Set permalink structure.
global $wp_rewrite;
$wp_rewrite->set_permalink_structure( '/%postname%/' );
$wp_rewrite->flush_rules( true );

echo "Permalinks set to /%postname%/\n";

// Activate twentytwentyone.
$theme = wp_get_theme( 'twentytwentyone' );
if ( $theme->exists() ) {
	switch_theme( 'twentytwentyone' );
	echo "Theme: twentytwentyone activated\n";
} else {
	echo "WARN: twentytwentyone not found, using default\n";
}

echo "Install complete.\n";
