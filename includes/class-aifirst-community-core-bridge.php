<?php
/**
 * Bridge to the core aifirstsaas-directory plugin's data.
 *
 * All knowledge of the core schema lives here. Matched against
 * aifirstsaas-directory 0.12.0 ({prefix}aifirst_tool_meta):
 *
 *   meta_id   BIGINT, primary key (not used here)
 *   tool_id   VARCHAR(191), the tool's SLUG, e.g. "grammarly"
 *   post_id   BIGINT, unique, the aifirst_tool post
 *   logo_url  VARCHAR(500), usually empty (logos resolve via AIFirst_Logo)
 *
 * The core table has no name or slug column: the display name is
 * wp_posts.post_title and the slug is tool_id.
 *
 * In THIS plugin "tool_id" is always the numeric aifirst_tool post ID,
 * which is what the BIGINT tool_id columns in community_links and
 * community_post_tools hold. Join them with tm.post_id, never tm.tool_id.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AIFirst_Community_Core_Bridge {

	/**
	 * Get tool data by WordPress post ID.
	 *
	 * @return array{tool_id: int, post_id: int, title: string, tool_slug: string, logo_url: string, post_status: string}|null
	 */
	public static function get_tool_by_post_id( int $post_id ): ?array {
		return self::get_tool_where( 'tm.post_id = %d', $post_id );
	}

	/**
	 * Get tool data by tool slug.
	 *
	 * @return array{tool_id: int, post_id: int, title: string, tool_slug: string, logo_url: string, post_status: string}|null
	 */
	public static function get_tool_by_slug( string $slug ): ?array {
		return '' === $slug ? null : self::get_tool_where( 'tm.tool_id = %s', $slug );
	}

	/**
	 * @param string     $where Hardcoded condition with one placeholder.
	 * @param int|string $value Value for the placeholder.
	 */
	private static function get_tool_where( string $where, $value ): ?array {
		global $wpdb;

		if ( ! self::core_table_exists() ) {
			return null;
		}

		$table = self::get_tool_meta_table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT tm.post_id AS tool_id, tm.post_id, p.post_title AS title,
				        tm.tool_id AS tool_slug, tm.logo_url, p.post_status
				 FROM {$table} tm
				 INNER JOIN {$wpdb->posts} p ON p.ID = tm.post_id
				 WHERE {$where}
				 LIMIT 1",
				$value
			),
			ARRAY_A
		);

		return $row ? self::normalize( $row ) : null;
	}

	/**
	 * Cast IDs and decode entities WordPress stores in post titles.
	 */
	private static function normalize( array $row ): array {
		$row['tool_id'] = (int) $row['tool_id'];
		$row['title']   = html_entity_decode( (string) $row['title'], ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		if ( isset( $row['post_id'] ) ) {
			$row['post_id'] = (int) $row['post_id'];
		}
		return $row;
	}

	/**
	 * Get every published tool (used by the text matcher), longest name first.
	 *
	 * @return array<int, array{tool_id: int, title: string}>
	 */
	public static function get_published_tools(): array {
		global $wpdb;

		if ( ! self::core_table_exists() ) {
			return array();
		}

		$table = self::get_tool_meta_table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$rows = $wpdb->get_results(
			"SELECT tm.post_id AS tool_id, p.post_title AS title
			 FROM {$table} tm
			 INNER JOIN {$wpdb->posts} p ON p.ID = tm.post_id
			 WHERE p.post_status = 'publish'
			 ORDER BY CHAR_LENGTH(p.post_title) DESC",
			ARRAY_A
		);

		return array_map( array( self::class, 'normalize' ), $rows ?: array() );
	}

	/**
	 * Get the numeric tool ID (the post ID) for a tool post, or null when
	 * the post has no row in the core table.
	 */
	public static function get_tool_id( int $post_id ): ?int {
		$tool = self::get_tool_by_post_id( $post_id );
		return $tool ? $tool['tool_id'] : null;
	}

	/**
	 * Check whether a tool exists in the core table.
	 */
	public static function tool_exists( int $tool_id ): bool {
		return null !== self::get_tool_by_post_id( $tool_id );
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
	 * Used by the /pulse/ landing page.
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
				"SELECT tm.post_id AS tool_id, tm.post_id, p.post_title AS title, tm.logo_url,
				        COUNT(cl.link_id) AS link_count,
				        MAX(cl.last_reviewed) AS latest_reviewed
				 FROM {$community_table} cl
				 INNER JOIN {$core_table} tm ON cl.tool_id = tm.post_id
				 INNER JOIN {$wpdb->posts} p ON p.ID = tm.post_id AND p.post_status = 'publish'
				 WHERE cl.is_active = 1
				 GROUP BY tm.post_id, p.post_title, tm.logo_url
				 ORDER BY latest_reviewed DESC
				 LIMIT %d OFFSET %d",
				$per_page,
				$offset
			),
			ARRAY_A
		);

		return array_map( array( self::class, 'normalize' ), $results ?: array() );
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
			"SELECT COUNT(DISTINCT cl.tool_id) FROM {$community_table} cl
			 INNER JOIN {$wpdb->posts} p ON p.ID = cl.tool_id AND p.post_status = 'publish'
			 WHERE cl.is_active = 1"
		);
	}
}
