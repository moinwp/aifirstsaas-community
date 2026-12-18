<?php
/**
 * Bridge to the core aifirstsaas-directory plugin's data.
 *
 * All queries against core plugin tables are isolated here so they can be
 * adjusted if column names or table structure change.
 *
 * FLAG FOR OWNER: Column names assumed to be tool_id, post_id, tool_name,
 * tool_slug, logo_url in wp_aifirst_tool_meta. Verify against the actual
 * core plugin schema and adjust the SELECT aliases below if they differ.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AIFirst_Community_Core_Bridge {

	/**
	 * Get tool data by WordPress post ID.
	 *
	 * @return array{tool_id: int, post_id: int, title: string, logo_url: string}|null
	 */
	public static function get_tool_by_post_id( int $post_id ): ?array {
		global $wpdb;

		if ( ! self::core_table_exists() ) {
			return null;
		}

		$table = $wpdb->prefix . 'aifirst_tool_meta';

		$row = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT tool_id, post_id, tool_name AS title, logo_url
				 FROM {$table}
				 WHERE post_id = %d
				 LIMIT 1",
				$post_id
			),
			ARRAY_A
		);

		return $row ?: null;
	}

	/**
	 * Get tool data by tool slug (used by CSV importer).
	 *
	 * @return array{tool_id: int, post_id: int, title: string, logo_url: string}|null
	 */
	public static function get_tool_by_slug( string $slug ): ?array {
		global $wpdb;

		if ( ! self::core_table_exists() ) {
			return null;
		}

		$table = $wpdb->prefix . 'aifirst_tool_meta';

		$row = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT tool_id, post_id, tool_name AS title, logo_url
				 FROM {$table}
				 WHERE tool_slug = %s
				 LIMIT 1",
				$slug
			),
			ARRAY_A
		);

		return $row ?: null;
	}

	/**
	 * Get the tool_id for a given CPT post ID.
	 */
	public static function get_tool_id( int $post_id ): ?int {
		$tool = self::get_tool_by_post_id( $post_id );
		return $tool ? (int) $tool['tool_id'] : null;
	}

	/**
	 * Check whether a tool_id exists in the core table.
	 */
	public static function tool_exists( int $tool_id ): bool {
		global $wpdb;

		if ( ! self::core_table_exists() ) {
			return false;
		}

		$table = $wpdb->prefix . 'aifirst_tool_meta';

		return (bool) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT 1 FROM {$table} WHERE tool_id = %d LIMIT 1",
				$tool_id
			)
		);
	}

	/**
	 * Check whether the core plugin's tool_meta table exists.
	 */
	public static function core_table_exists(): bool {
		global $wpdb;

		$table = $wpdb->prefix . 'aifirst_tool_meta';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return $wpdb->get_var(
			$wpdb->prepare( 'SHOW TABLES LIKE %s', $table )
		) === $table;
	}

	/**
	 * Check whether the core plugin is effectively active (table exists).
	 */
	public static function is_core_active(): bool {
		return self::core_table_exists();
	}

	/**
	 * Get the core tool_meta table name (for joins in the query class).
	 */
	public static function get_tool_meta_table(): string {
		global $wpdb;
		return $wpdb->prefix . 'aifirst_tool_meta';
	}

	/**
	 * Get tools that have active community links, with link count.
	 *
	 * Used by the /resources/community/ landing page.
	 *
	 * @param int $per_page Results per page.
	 * @param int $offset   Offset for pagination.
	 * @return array<int, array{tool_id: int, post_id: int, title: string, logo_url: string, link_count: int, latest_reviewed: string}>
	 */
	public static function get_tools_with_community_links( int $per_page = 20, int $offset = 0 ): array {
		global $wpdb;

		if ( ! self::core_table_exists() ) {
			return array();
		}

		$core_table      = self::get_tool_meta_table();
		$community_table = $wpdb->prefix . 'aifirst_community_links';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$results = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT tm.tool_id, tm.post_id, tm.tool_name AS title, tm.logo_url,
				        COUNT(cl.link_id) AS link_count,
				        MAX(cl.last_reviewed) AS latest_reviewed
				 FROM {$community_table} cl
				 INNER JOIN {$core_table} tm ON cl.tool_id = tm.tool_id
				 WHERE cl.is_active = 1
				 GROUP BY cl.tool_id
				 ORDER BY latest_reviewed DESC
				 LIMIT %d OFFSET %d",
				$per_page,
				$offset
			),
			ARRAY_A
		);

		return $results ?: array();
	}

	/**
	 * Count distinct tools that have active community links.
	 */
	public static function count_tools_with_community_links(): int {
		global $wpdb;

		if ( ! self::core_table_exists() ) {
			return 0;
		}

		$community_table = $wpdb->prefix . 'aifirst_community_links';

		return (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			"SELECT COUNT(DISTINCT tool_id) FROM {$community_table} WHERE is_active = 1"
		);
	}
}
