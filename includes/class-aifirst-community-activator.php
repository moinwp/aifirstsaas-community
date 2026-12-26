<?php
/**
 * Plugin activation handler.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AIFirst_Community_Activator {

	public static function activate(): void {
		self::create_tables();
		self::maybe_migrate();
		update_option( 'aifirst_community_version', AIFIRST_COMMUNITY_VERSION );
		update_option( 'aifirst_community_flush_rewrite', true );
		AIFirst_Community_Sync::schedule();
	}

	/**
	 * Phase 1 table: wp_aifirst_community_links.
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

	/**
	 * Versioned migration: adds Phase 2 tables when upgrading past 1.1.0.
	 */
	private static function maybe_migrate(): void {
		$installed = get_option( 'aifirst_community_version', '0.0.0' );

		if ( version_compare( $installed, '1.1.0', '<' ) ) {
			self::create_phase2_tables();
		}
		if ( version_compare( $installed, '1.5.0', '<' ) ) {
			self::add_editor_pick_column();
		}
	}

	/**
	 * Phase 2 tables: posts, post_features, post_tools, sync_log.
	 */
	private static function create_phase2_tables(): void {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset_collate = $wpdb->get_charset_collate();

		$posts_table = $wpdb->prefix . 'aifirst_community_posts';
		dbDelta( "CREATE TABLE {$posts_table} (
			post_id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			uid char(40) NOT NULL,
			platform varchar(50) NOT NULL,
			site_name varchar(100) DEFAULT NULL,
			source_type varchar(20) NOT NULL,
			post_url varchar(2048) NOT NULL,
			canonical_url varchar(2048) NOT NULL,
			linked_url varchar(2048) DEFAULT NULL,
			title varchar(300) NOT NULL DEFAULT '',
			snippet varchar(255) NOT NULL DEFAULT '',
			author_name varchar(150) NOT NULL DEFAULT '',
			author_handle varchar(150) NOT NULL DEFAULT '',
			author_url varchar(2048) NOT NULL DEFAULT '',
			author_tier char(1) NOT NULL DEFAULT 'C',
			author_kind varchar(20) NOT NULL DEFAULT 'person',
			posted_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			eng_primary bigint(20) DEFAULT NULL,
			eng_comments int(11) DEFAULT NULL,
			eng_likes int(11) DEFAULT NULL,
			eng_shares int(11) DEFAULT NULL,
			eng_views bigint(20) DEFAULT NULL,
			engagement_pct decimal(5,4) DEFAULT NULL,
			rank_score decimal(12,6) NOT NULL DEFAULT 0,
			status varchar(20) NOT NULL DEFAULT 'published',
			is_pinned tinyint(1) NOT NULL DEFAULT 0,
			is_edited tinyint(1) NOT NULL DEFAULT 0,
			is_editor_pick tinyint(1) NOT NULL DEFAULT 0,
			duplicate_of bigint(20) unsigned DEFAULT NULL,
			source_metadata longtext DEFAULT NULL,
			first_seen_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			last_seen_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			reviewed_by bigint(20) unsigned DEFAULT NULL,
			reviewed_at datetime DEFAULT NULL,
			created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			updated_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			PRIMARY KEY  (post_id),
			UNIQUE KEY uid (uid),
			KEY platform (platform),
			KEY status_posted (status, posted_at),
			KEY rank_score (rank_score),
			KEY linked_url (linked_url(191))
		) {$charset_collate};" );

		$features_table = $wpdb->prefix . 'aifirst_community_post_features';
		dbDelta( "CREATE TABLE {$features_table} (
			post_id bigint(20) unsigned NOT NULL,
			term_id bigint(20) unsigned NOT NULL,
			PRIMARY KEY  (post_id, term_id)
		) {$charset_collate};" );

		$tools_table = $wpdb->prefix . 'aifirst_community_post_tools';
		dbDelta( "CREATE TABLE {$tools_table} (
			post_id bigint(20) unsigned NOT NULL,
			tool_id bigint(20) unsigned NOT NULL,
			match_type varchar(20) NOT NULL DEFAULT 'auto',
			PRIMARY KEY  (post_id, tool_id)
		) {$charset_collate};" );

		$sync_table = $wpdb->prefix . 'aifirst_community_sync_log';
		dbDelta( "CREATE TABLE {$sync_table} (
			run_id varchar(100) NOT NULL,
			started_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			finished_at datetime DEFAULT NULL,
			status varchar(20) NOT NULL DEFAULT 'running',
			fetched int(11) NOT NULL DEFAULT 0,
			added int(11) NOT NULL DEFAULT 0,
			updated int(11) NOT NULL DEFAULT 0,
			duplicates int(11) NOT NULL DEFAULT 0,
			skipped int(11) NOT NULL DEFAULT 0,
			error text DEFAULT NULL,
			PRIMARY KEY  (run_id),
			KEY started_at (started_at)
		) {$charset_collate};" );
	}

	private static function add_editor_pick_column(): void {
		global $wpdb;
		$table = $wpdb->prefix . 'aifirst_community_posts';
		$col   = $wpdb->get_var( "SHOW COLUMNS FROM {$table} LIKE 'is_editor_pick'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( ! $col ) {
			$wpdb->query( "ALTER TABLE {$table} ADD COLUMN is_editor_pick tinyint(1) NOT NULL DEFAULT 0 AFTER is_edited" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
	}
}
