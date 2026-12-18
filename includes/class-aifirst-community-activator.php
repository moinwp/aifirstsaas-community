<?php
/**
 * Plugin activation handler.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AIFirst_Community_Activator {

	/**
	 * Run on plugin activation.
	 */
	public static function activate(): void {
		self::create_tables();
		update_option( 'aifirst_community_version', AIFIRST_COMMUNITY_VERSION );
		update_option( 'aifirst_community_flush_rewrite', true );
	}

	/**
	 * Create the community_links table.
	 *
	 * Schema includes source_type and source_metadata columns for Phase 2
	 * extensibility — they stay at 'manual' / NULL in Phase 1.
	 */
	private static function create_tables(): void {
		global $wpdb;

		$table_name      = $wpdb->prefix . 'aifirst_community_links';
		$charset_collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table_name} (
			link_id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			tool_id bigint(20) unsigned NOT NULL,
			platform varchar(50) NOT NULL,
			url varchar(2048) NOT NULL,
			label varchar(100) NOT NULL DEFAULT '',
			description varchar(255) NOT NULL DEFAULT '',
			display_order int(11) NOT NULL DEFAULT 0,
			is_active tinyint(1) NOT NULL DEFAULT 1,
			last_reviewed date DEFAULT NULL,
			source_type varchar(20) NOT NULL DEFAULT 'manual',
			source_metadata longtext DEFAULT NULL,
			created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			updated_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			PRIMARY KEY  (link_id),
			KEY tool_id (tool_id),
			KEY platform (platform),
			KEY source_type (source_type)
		) {$charset_collate};";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );
	}
}
