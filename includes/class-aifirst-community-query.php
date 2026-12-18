<?php
/**
 * Query helper for the community_links table.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AIFirst_Community_Query {

	/**
	 * Get the full table name with prefix.
	 */
	private static function table_name(): string {
		global $wpdb;
		return $wpdb->prefix . 'aifirst_community_links';
	}

	/**
	 * Get community links for a tool.
	 *
	 * @param int  $tool_id    The tool_id from wp_aifirst_tool_meta.
	 * @param bool $active_only Whether to return only active links.
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_links_for_tool( int $tool_id, bool $active_only = true ): array {
		global $wpdb;

		$table = self::table_name();
		$where = $wpdb->prepare( 'WHERE tool_id = %d', $tool_id );

		if ( $active_only ) {
			$where .= ' AND is_active = 1';
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$results = $wpdb->get_results(
			"SELECT * FROM {$table} {$where} ORDER BY display_order ASC, created_at ASC",
			ARRAY_A
		);

		return $results ?: array();
	}

	/**
	 * Save community links from the meta box.
	 *
	 * Replaces all manual links for the tool (delete + re-insert).
	 *
	 * @param int   $tool_id The tool_id from wp_aifirst_tool_meta.
	 * @param array $links   Array of link data arrays with keys: platform, url, label, description.
	 */
	public static function save_links_for_tool( int $tool_id, array $links ): void {
		global $wpdb;

		$table = self::table_name();
		$now   = current_time( 'mysql' );

		// Remove existing manual links for this tool.
		$wpdb->delete( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$table,
			array(
				'tool_id'     => $tool_id,
				'source_type' => 'manual',
			),
			array( '%d', '%s' )
		);

		foreach ( $links as $order => $link ) {
			$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$table,
				array(
					'tool_id'       => $tool_id,
					'platform'      => sanitize_key( $link['platform'] ),
					'url'           => esc_url_raw( $link['url'], array( 'https' ) ),
					'label'         => sanitize_text_field( $link['label'] ?? '' ),
					'description'   => sanitize_text_field( $link['description'] ?? '' ),
					'display_order' => (int) $order,
					'is_active'     => 1,
					'last_reviewed' => current_time( 'Y-m-d' ),
					'source_type'   => 'manual',
					'source_metadata' => null,
					'created_at'    => $now,
					'updated_at'    => $now,
				),
				array( '%d', '%s', '%s', '%s', '%s', '%d', '%d', '%s', '%s', '%s', '%s', '%s' )
			);
		}

		self::clear_tool_cache( $tool_id );
	}

	/**
	 * Get the most recent last_reviewed date for a tool's active links.
	 */
	public static function get_latest_review_date( int $tool_id ): ?string {
		global $wpdb;

		$table = self::table_name();

		$date = $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT MAX(last_reviewed) FROM {$table} WHERE tool_id = %d AND is_active = 1",
				$tool_id
			)
		);

		return $date ?: null;
	}

	/**
	 * Get the count of active links for a tool.
	 */
	public static function get_link_count( int $tool_id ): int {
		global $wpdb;

		$table = self::table_name();

		return (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$table} WHERE tool_id = %d AND is_active = 1",
				$tool_id
			)
		);
	}

	/**
	 * Delete transient cache for a tool's community links.
	 */
	public static function clear_tool_cache( int $tool_id ): void {
		delete_transient( 'aifirst_community_links_' . $tool_id );

		if ( AIFirst_Community_Core_Bridge::core_table_exists() ) {
			global $wpdb;
			$core_table = AIFirst_Community_Core_Bridge::get_tool_meta_table();
			$slug       = $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$wpdb->prepare(
					"SELECT tool_slug FROM {$core_table} WHERE tool_id = %d LIMIT 1",
					$tool_id
				)
			);
			if ( $slug ) {
				delete_transient( 'aifirst_community_rest_' . $slug );
			}
		}
	}

	/* ------------------------------------------------------------------ */
	/* All Links admin page — paginated / filtered queries                */
	/* ------------------------------------------------------------------ */

	/**
	 * Get paginated links with tool names for the All Links admin table.
	 *
	 * @param array $args {
	 *     @type string $platform     Filter by platform slug.
	 *     @type string $search       Search tool name.
	 *     @type string $stale_before Filter links last reviewed before this date (Y-m-d).
	 *     @type string $orderby      Column to sort by.
	 *     @type string $order        ASC or DESC.
	 *     @type int    $per_page     Items per page.
	 *     @type int    $offset       Pagination offset.
	 * }
	 */
	public static function get_paginated_links( array $args ): array {
		global $wpdb;

		$table      = self::table_name();
		$core_table = AIFirst_Community_Core_Bridge::get_tool_meta_table();

		$where  = array( '1=1' );
		$values = array();

		if ( ! empty( $args['platform'] ) ) {
			$where[]  = 'cl.platform = %s';
			$values[] = $args['platform'];
		}

		if ( ! empty( $args['search'] ) ) {
			$where[]  = 'tm.tool_name LIKE %s';
			$values[] = '%' . $wpdb->esc_like( $args['search'] ) . '%';
		}

		if ( ! empty( $args['stale_before'] ) ) {
			$where[]  = '(cl.last_reviewed IS NULL OR cl.last_reviewed < %s)';
			$values[] = $args['stale_before'];
		}

		$where_sql = implode( ' AND ', $where );

		$allowed_orderby = array( 'tool_name', 'platform', 'last_reviewed', 'created_at' );
		$orderby         = in_array( $args['orderby'] ?? '', $allowed_orderby, true )
			? $args['orderby']
			: 'cl.last_reviewed';
		if ( 'tool_name' === $orderby ) {
			$orderby = 'tm.tool_name';
		} elseif ( ! str_starts_with( $orderby, 'cl.' ) && ! str_starts_with( $orderby, 'tm.' ) ) {
			$orderby = 'cl.' . $orderby;
		}

		$order    = 'ASC' === strtoupper( $args['order'] ?? '' ) ? 'ASC' : 'DESC';
		$per_page = (int) ( $args['per_page'] ?? 20 );
		$offset   = (int) ( $args['offset'] ?? 0 );

		$values[] = $per_page;
		$values[] = $offset;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$results = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT cl.*, tm.tool_name AS tool_name, tm.post_id AS tool_post_id
				 FROM {$table} cl
				 LEFT JOIN {$core_table} tm ON cl.tool_id = tm.tool_id
				 WHERE {$where_sql}
				 ORDER BY {$orderby} {$order}
				 LIMIT %d OFFSET %d",
				...$values
			),
			ARRAY_A
		);

		return $results ?: array();
	}

	/**
	 * Count links matching the given filters (for pagination).
	 */
	public static function count_filtered_links( array $args ): int {
		global $wpdb;

		$table      = self::table_name();
		$core_table = AIFirst_Community_Core_Bridge::get_tool_meta_table();

		$where  = array( '1=1' );
		$values = array();

		if ( ! empty( $args['platform'] ) ) {
			$where[]  = 'cl.platform = %s';
			$values[] = $args['platform'];
		}

		if ( ! empty( $args['search'] ) ) {
			$where[]  = 'tm.tool_name LIKE %s';
			$values[] = '%' . $wpdb->esc_like( $args['search'] ) . '%';
		}

		if ( ! empty( $args['stale_before'] ) ) {
			$where[]  = '(cl.last_reviewed IS NULL OR cl.last_reviewed < %s)';
			$values[] = $args['stale_before'];
		}

		$where_sql = implode( ' AND ', $where );

		if ( empty( $values ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			return (int) $wpdb->get_var(
				"SELECT COUNT(*) FROM {$table} cl LEFT JOIN {$core_table} tm ON cl.tool_id = tm.tool_id WHERE {$where_sql}"
			);
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$table} cl LEFT JOIN {$core_table} tm ON cl.tool_id = tm.tool_id WHERE {$where_sql}",
				...$values
			)
		);
	}

	/* ------------------------------------------------------------------ */
	/* Bulk operations                                                    */
	/* ------------------------------------------------------------------ */

	/**
	 * Mark multiple links as reviewed today.
	 *
	 * @param int[] $link_ids Array of link_id values.
	 * @return int Number of rows updated.
	 */
	public static function bulk_mark_reviewed( array $link_ids ): int {
		global $wpdb;

		if ( empty( $link_ids ) ) {
			return 0;
		}

		$table       = self::table_name();
		$ids         = array_map( 'absint', $link_ids );
		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$today        = current_time( 'Y-m-d' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE {$table} SET last_reviewed = %s, updated_at = %s WHERE link_id IN ({$placeholders})",
				$today,
				current_time( 'mysql' ),
				...$ids
			)
		);

		return (int) $wpdb->rows_affected;
	}

	/**
	 * Deactivate multiple links (soft-delete).
	 *
	 * @param int[] $link_ids Array of link_id values.
	 * @return int Number of rows updated.
	 */
	public static function bulk_deactivate( array $link_ids ): int {
		global $wpdb;

		if ( empty( $link_ids ) ) {
			return 0;
		}

		$table        = self::table_name();
		$ids          = array_map( 'absint', $link_ids );
		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE {$table} SET is_active = 0, updated_at = %s WHERE link_id IN ({$placeholders})",
				current_time( 'mysql' ),
				...$ids
			)
		);

		return (int) $wpdb->rows_affected;
	}

	/**
	 * Permanently delete multiple links.
	 *
	 * @param int[] $link_ids Array of link_id values.
	 * @return int Number of rows deleted.
	 */
	public static function bulk_delete( array $link_ids ): int {
		global $wpdb;

		if ( empty( $link_ids ) ) {
			return 0;
		}

		$table        = self::table_name();
		$ids          = array_map( 'absint', $link_ids );
		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$table} WHERE link_id IN ({$placeholders})",
				...$ids
			)
		);

		return (int) $wpdb->rows_affected;
	}

	/**
	 * Delete a single link by ID.
	 */
	public static function delete_link( int $link_id ): bool {
		global $wpdb;

		return (bool) $wpdb->delete( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			self::table_name(),
			array( 'link_id' => $link_id ),
			array( '%d' )
		);
	}

	/* ------------------------------------------------------------------ */
	/* Dashboard widget                                                   */
	/* ------------------------------------------------------------------ */

	/**
	 * Count links not reviewed in the given number of days.
	 */
	public static function count_stale_links( int $days = 90 ): int {
		global $wpdb;

		$table     = self::table_name();
		$threshold = gmdate( 'Y-m-d', strtotime( "-{$days} days" ) );

		return (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$table} WHERE is_active = 1 AND (last_reviewed IS NULL OR last_reviewed < %s)",
				$threshold
			)
		);
	}
}
