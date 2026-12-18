<?php
/**
 * Uninstall handler for AI First SaaS Community.
 *
 * Default behaviour: PRESERVE DATA.
 * Tables and options are only removed when the site owner has explicitly
 * enabled "Delete plugin data on uninstall" in the plugin settings.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$delete_data = get_option( 'aifirst_community_delete_data', false );

if ( $delete_data ) {
	global $wpdb;

	// Drop plugin tables.
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}aifirst_community_links" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

	// Remove options.
	delete_option( 'aifirst_community_version' );
	delete_option( 'aifirst_community_settings' );
	delete_option( 'aifirst_community_delete_data' );

	// Remove transients.
	$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		"DELETE FROM {$wpdb->options}
		 WHERE option_name LIKE '_transient_aifirst_community_%'
		    OR option_name LIKE '_transient_timeout_aifirst_community_%'"
	);
}
