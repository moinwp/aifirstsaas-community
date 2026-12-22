<?php
/**
 * Query helper for the community_posts table (Phase 2 social feed).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AIFirst_Community_Posts_Query {

	private static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'aifirst_community_posts';
	}

	/* ------------------------------------------------------------------ */
	/* Single post operations                                             */
	/* ------------------------------------------------------------------ */

	public static function get_by_uid( string $uid ): ?array {
		global $wpdb;
		$row = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare( "SELECT * FROM " . self::table() . " WHERE uid = %s LIMIT 1", $uid ),
			ARRAY_A
		);
		return $row ?: null;
	}

	public static function get_by_id( int $post_id ): ?array {
		global $wpdb;
		$row = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare( "SELECT * FROM " . self::table() . " WHERE post_id = %d LIMIT 1", $post_id ),
			ARRAY_A
		);
		return $row ?: null;
	}

	public static function get_by_canonical_url( string $canonical_url ): ?array {
		$uid = sha1( $canonical_url );
		return self::get_by_uid( $uid );
	}

	/**
	 * Insert a new social post. Returns the new post_id or 0 on failure.
	 */
	public static function insert( array $data ): int {
		global $wpdb;

		$now = current_time( 'mysql', true );

		$defaults = array(
			'source_type'   => 'manual',
			'author_tier'   => 'B',
			'author_kind'   => 'person',
			'status'        => 'published',
			'is_pinned'     => 0,
			'is_edited'     => 0,
			'rank_score'    => 0,
			'first_seen_at' => $now,
			'last_seen_at'  => $now,
			'created_at'    => $now,
			'updated_at'    => $now,
		);

		$data = array_merge( $defaults, $data );

		if ( empty( $data['uid'] ) && ! empty( $data['canonical_url'] ) ) {
			$data['uid'] = sha1( $data['canonical_url'] );
		}

		$wpdb->insert( self::table(), $data ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		return $wpdb->insert_id ? (int) $wpdb->insert_id : 0;
	}

	/**
	 * Update a social post by post_id. Returns rows affected.
	 */
	public static function update( int $post_id, array $data ): int {
		global $wpdb;

		$data['updated_at'] = current_time( 'mysql', true );

		$wpdb->update( self::table(), $data, array( 'post_id' => $post_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		return (int) $wpdb->rows_affected;
	}

	public static function delete( int $post_id ): bool {
		global $wpdb;

		$wpdb->delete( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prefix . 'aifirst_community_post_features',
			array( 'post_id' => $post_id ),
			array( '%d' )
		);

		$wpdb->delete( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prefix . 'aifirst_community_post_tools',
			array( 'post_id' => $post_id ),
			array( '%d' )
		);

		return (bool) $wpdb->delete( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			self::table(),
			array( 'post_id' => $post_id ),
			array( '%d' )
		);
	}

	/* ------------------------------------------------------------------ */
	/* Paginated queries for admin table                                  */
	/* ------------------------------------------------------------------ */

	/**
	 * @param array $args {
	 *     @type string $status   Filter by status.
	 *     @type string $platform Filter by platform.
	 *     @type string $search   Search title/author.
	 *     @type string $source   'collector' or 'manual'.
	 *     @type string $tier     Author tier (A, B, C).
	 *     @type string $orderby  Column to sort by.
	 *     @type string $order    ASC or DESC.
	 *     @type int    $per_page Items per page.
	 *     @type int    $offset   Pagination offset.
	 * }
	 */
	public static function get_paginated( array $args ): array {
		global $wpdb;

		$table  = self::table();
		$where  = array( '1=1' );
		$values = array();

		if ( ! empty( $args['status'] ) ) {
			$where[]  = 'status = %s';
			$values[] = $args['status'];
		}

		if ( ! empty( $args['platform'] ) ) {
			$where[]  = 'platform = %s';
			$values[] = $args['platform'];
		}

		if ( ! empty( $args['source'] ) ) {
			$where[]  = 'source_type = %s';
			$values[] = $args['source'];
		}

		if ( ! empty( $args['tier'] ) ) {
			$where[]  = 'author_tier = %s';
			$values[] = $args['tier'];
		}

		if ( ! empty( $args['search'] ) ) {
			$like     = '%' . $wpdb->esc_like( $args['search'] ) . '%';
			$where[]  = '(title LIKE %s OR author_name LIKE %s)';
			$values[] = $like;
			$values[] = $like;
		}

		$where_sql = implode( ' AND ', $where );

		$allowed = array( 'posted_at', 'rank_score', 'platform', 'author_tier', 'created_at', 'title' );
		$orderby = in_array( $args['orderby'] ?? '', $allowed, true ) ? $args['orderby'] : 'posted_at';
		$order   = 'ASC' === strtoupper( $args['order'] ?? '' ) ? 'ASC' : 'DESC';

		$per_page = (int) ( $args['per_page'] ?? 20 );
		$offset   = (int) ( $args['offset'] ?? 0 );

		$values[] = $per_page;
		$values[] = $offset;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$results = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE {$where_sql} ORDER BY {$orderby} {$order} LIMIT %d OFFSET %d",
				...$values
			),
			ARRAY_A
		);

		return $results ?: array();
	}

	public static function count_filtered( array $args ): int {
		global $wpdb;

		$table  = self::table();
		$where  = array( '1=1' );
		$values = array();

		if ( ! empty( $args['status'] ) ) {
			$where[]  = 'status = %s';
			$values[] = $args['status'];
		}

		if ( ! empty( $args['platform'] ) ) {
			$where[]  = 'platform = %s';
			$values[] = $args['platform'];
		}

		if ( ! empty( $args['source'] ) ) {
			$where[]  = 'source_type = %s';
			$values[] = $args['source'];
		}

		if ( ! empty( $args['tier'] ) ) {
			$where[]  = 'author_tier = %s';
			$values[] = $args['tier'];
		}

		if ( ! empty( $args['search'] ) ) {
			$like     = '%' . $wpdb->esc_like( $args['search'] ) . '%';
			$where[]  = '(title LIKE %s OR author_name LIKE %s)';
			$values[] = $like;
			$values[] = $like;
		}

		$where_sql = implode( ' AND ', $where );

		if ( empty( $values ) ) {
			return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE {$where_sql}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE {$where_sql}", ...$values )
		);
	}

	public static function count_by_status( string $status ): int {
		global $wpdb;
		return (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare( "SELECT COUNT(*) FROM " . self::table() . " WHERE status = %s", $status )
		);
	}

	public static function count_all(): int {
		global $wpdb;
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM " . self::table() ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/* ------------------------------------------------------------------ */
	/* Bulk operations                                                    */
	/* ------------------------------------------------------------------ */

	public static function bulk_update_status( array $post_ids, string $status ): int {
		global $wpdb;

		if ( empty( $post_ids ) ) {
			return 0;
		}

		$ids          = array_map( 'absint', $post_ids );
		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$now          = current_time( 'mysql', true );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE " . self::table() . " SET status = %s, updated_at = %s WHERE post_id IN ({$placeholders})",
				$status,
				$now,
				...$ids
			)
		);

		return (int) $wpdb->rows_affected;
	}

	public static function bulk_set_pinned( array $post_ids, bool $pinned ): int {
		global $wpdb;

		if ( empty( $post_ids ) ) {
			return 0;
		}

		$ids          = array_map( 'absint', $post_ids );
		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$now          = current_time( 'mysql', true );
		$val          = $pinned ? 1 : 0;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE " . self::table() . " SET is_pinned = %d, updated_at = %s WHERE post_id IN ({$placeholders})",
				$val,
				$now,
				...$ids
			)
		);

		return (int) $wpdb->rows_affected;
	}

	public static function bulk_delete( array $post_ids ): int {
		global $wpdb;

		if ( empty( $post_ids ) ) {
			return 0;
		}

		$ids          = array_map( 'absint', $post_ids );
		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );

		// Clean up junction tables.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( $wpdb->prepare(
			"DELETE FROM {$wpdb->prefix}aifirst_community_post_features WHERE post_id IN ({$placeholders})",
			...$ids
		) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( $wpdb->prepare(
			"DELETE FROM {$wpdb->prefix}aifirst_community_post_tools WHERE post_id IN ({$placeholders})",
			...$ids
		) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( $wpdb->prepare(
			"DELETE FROM " . self::table() . " WHERE post_id IN ({$placeholders})",
			...$ids
		) );

		return (int) $wpdb->rows_affected;
	}

	/* ------------------------------------------------------------------ */
	/* Platform helpers                                                   */
	/* ------------------------------------------------------------------ */

	private static array $platform_map = array(
		'hackernews' => array( 'name' => 'Hacker News', 'icon' => 'hackernews.svg' ),
		'youtube'    => array( 'name' => 'YouTube', 'icon' => 'youtube.svg' ),
		'bluesky'    => array( 'name' => 'Bluesky', 'icon' => 'bluesky.svg' ),
		'devto'      => array( 'name' => 'Dev.to', 'icon' => 'devto.svg' ),
		'x'          => array( 'name' => 'X', 'icon' => 'x.svg' ),
		'reddit'     => array( 'name' => 'Reddit', 'icon' => 'reddit.svg' ),
		'linkedin'   => array( 'name' => 'LinkedIn', 'icon' => 'linkedin.svg' ),
		'web'        => array( 'name' => 'Web', 'icon' => 'web.svg' ),
	);

	public static function get_platform_name( string $platform, ?string $site_name = null ): string {
		if ( 'web' === $platform && $site_name ) {
			return $site_name;
		}
		return self::$platform_map[ $platform ]['name'] ?? ucfirst( $platform );
	}

	public static function get_platform_icon_file( string $platform ): string {
		return self::$platform_map[ $platform ]['icon'] ?? 'web.svg';
	}

	public static function get_all_platforms(): array {
		return self::$platform_map;
	}
}
