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
	}
}
