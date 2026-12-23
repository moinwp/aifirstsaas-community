<?php
/**
 * Public feed query: filters, mix caps, backfill, transient caching.
 *
 * Used by the community page template, slider, and REST endpoint.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AIFirst_Community_Feed_Query {

	/**
	 * Get published posts for the public feed with caching.
	 *
	 * @param array $args {
	 *     @type string $platform   Filter by platform slug.
	 *     @type string $feature    Filter by aifirst_feature term slug.
	 *     @type string $tool       Filter by tool slug (future use).
	 *     @type string $time       '7d', '30d', 'older', 'all'. Default 'all'.
	 *     @type string $sort       'newest' or 'popular'. Default 'newest'.
	 *     @type int    $per_page   Items per page (max 50). Default 24.
	 *     @type int    $page       Page number. Default 1.
	 *     @type bool   $apply_caps Apply mix caps. Default true.
	 *     @type bool   $cache      Use transient cache. Default true.
	 * }
	 * @return array { 'posts' => array, 'total' => int, 'pages' => int }
	 */
	public static function get( array $args = array() ): array {
		$defaults = array(
			'platform'   => '',
			'feature'    => '',
			'tool'       => '',
			'time'       => 'all',
			'sort'       => 'newest',
			'per_page'   => 24,
			'page'       => 1,
			'apply_caps' => true,
			'cache'      => true,
		);

		$args     = wp_parse_args( $args, $defaults );
		$args['per_page'] = min( max( 1, (int) $args['per_page'] ), 50 );
		$args['page']     = max( 1, (int) $args['page'] );

		$cache_key = self::cache_key( $args );

		if ( $args['cache'] ) {
			$cached = get_transient( $cache_key );
			if ( false !== $cached ) {
				return $cached;
			}
		}

		$apply_caps = $args['apply_caps'] && '' === $args['platform'];

		if ( $apply_caps ) {
			$result = self::query_with_caps( $args );
		} else {
			$result = self::query_simple( $args );
		}

		if ( $args['cache'] ) {
			set_transient( $cache_key, $result, HOUR_IN_SECONDS );
		}

		return $result;
	}

	/**
	 * Get posts for a slider with backfill.
	 *
	 * @param array $args Same as get() plus 'count' (default 8, max 20).
	 * @return array Flat array of post rows.
	 */
	public static function get_slider( array $args = array() ): array {
		$count    = min( max( 1, (int) ( $args['count'] ?? 8 ) ), 20 );
		$settings = get_option( 'aifirst_community_feed_settings', array() );
		$minimum  = (int) ( $settings['slider_minimum'] ?? 8 );

		$args['per_page']   = $count;
		$args['page']       = 1;
		$args['apply_caps'] = true;
		$args['time']       = $args['time'] ?? '30d';

		$result = self::get( $args );
		$posts  = $result['posts'];

		// Backfill: if fewer than minimum, add older posts by rank.
		if ( count( $posts ) < $minimum ) {
			$existing_ids = array_column( $posts, 'post_id' );
			$backfill     = self::backfill( $count - count( $posts ), $existing_ids, $args );
			$posts        = array_merge( $posts, $backfill );
		}

		return $posts;
	}

	/**
	 * Get published platforms that have at least one published post.
	 */
	public static function get_active_platforms(): array {
		global $wpdb;

		$table = $wpdb->prefix . 'aifirst_community_posts';
		$rows  = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			"SELECT DISTINCT platform FROM {$table} WHERE status = 'published' ORDER BY platform ASC"
		);

		return $rows ?: array();
	}

	/**
	 * Get aifirst_feature terms that have at least one published post.
	 */
	public static function get_active_features(): array {
		global $wpdb;

		$posts_table = $wpdb->prefix . 'aifirst_community_posts';
		$feat_table  = $wpdb->prefix . 'aifirst_community_post_features';

		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			"SELECT DISTINCT t.term_id, t.name, t.slug
			 FROM {$wpdb->terms} t
			 INNER JOIN {$wpdb->term_taxonomy} tt ON t.term_id = tt.term_id AND tt.taxonomy = 'aifirst_feature'
			 INNER JOIN {$feat_table} pf ON pf.term_id = t.term_id
			 INNER JOIN {$posts_table} p ON p.post_id = pf.post_id AND p.status = 'published'
			 ORDER BY t.name ASC",
			ARRAY_A
		);

		return $rows ?: array();
	}

	/**
	 * Count published posts (no caps applied — for the result count line).
	 */
	public static function count_published( array $args = array() ): int {
		$built = self::build_sql( $args );

		global $wpdb;
		$sql = "SELECT COUNT(DISTINCT p.post_id) FROM {$built['from']} WHERE {$built['where']}";

		if ( empty( $built['values'] ) ) {
			return (int) $wpdb->get_var( $sql ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (int) $wpdb->get_var( $wpdb->prepare( $sql, ...$built['values'] ) );
	}

	/* ------------------------------------------------------------------ */
	/* Internal query                                                     */
	/* ------------------------------------------------------------------ */

	private static function query_simple( array $args ): array {
		global $wpdb;

		$built = self::build_sql( $args );

		$orderby = 'popular' === $args['sort'] ? 'p.rank_score DESC, p.posted_at DESC' : 'p.posted_at DESC';
		$offset  = ( $args['page'] - 1 ) * $args['per_page'];

		$values   = $built['values'];
		$values[] = $args['per_page'];
		$values[] = $offset;

		$sql = "SELECT DISTINCT p.* FROM {$built['from']} WHERE {$built['where']} ORDER BY {$orderby} LIMIT %d OFFSET %d";

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$posts = $wpdb->get_results(
			empty( $values ) ? $sql : $wpdb->prepare( $sql, ...$values ),
			ARRAY_A
		) ?: array();

		$total = self::count_published( $args );

		return array(
			'posts' => $posts,
			'total' => $total,
			'pages' => (int) ceil( $total / $args['per_page'] ),
		);
	}

	/**
	 * Query with mix caps: platform ≤40%, company ≤20% on "All platforms" views.
	 */
	private static function query_with_caps( array $args ): array {
		$settings     = get_option( 'aifirst_community_feed_settings', array() );
		$platform_cap = ( (int) ( $settings['mix_cap_platform_pct'] ?? 40 ) ) / 100;
		$company_cap  = ( (int) ( $settings['mix_cap_company_pct'] ?? 20 ) ) / 100;

		$uncapped = $args;
		$uncapped['per_page'] = min( $args['per_page'] * 3, 150 );
		$uncapped['page']     = 1;

		$total_needed = $args['per_page'];
		$page_offset  = ( $args['page'] - 1 ) * $args['per_page'];

		// Fetch a larger pool, then apply caps.
		$pool_result = self::query_simple( $uncapped );
		$pool        = $pool_result['posts'];

		$capped   = self::apply_caps( $pool, $platform_cap, $company_cap );
		$total    = count( $capped );
		$page     = array_slice( $capped, $page_offset, $total_needed );

		return array(
			'posts' => $page,
			'total' => $total,
			'pages' => (int) ceil( $total / $args['per_page'] ),
		);
	}

	/**
	 * Apply mix caps: iterate in rank order, skip a post if it would
	 * push its platform past the cap or company posts past the cap.
	 */
	private static function apply_caps( array $posts, float $platform_cap, float $company_cap ): array {
		if ( empty( $posts ) ) {
			return array();
		}

		$result          = array();
		$platform_counts = array();
		$company_count   = 0;
		$total           = 0;

		foreach ( $posts as $post ) {
			$total++;
			$plat = $post['platform'];

			$plat_count    = ( $platform_counts[ $plat ] ?? 0 ) + 1;
			$is_company    = 'company' === ( $post['author_kind'] ?? 'person' );
			$new_company   = $company_count + ( $is_company ? 1 : 0 );
			$result_size   = count( $result ) + 1;

			if ( $result_size > 1 && ( $plat_count / $result_size ) > $platform_cap ) {
				continue;
			}
			if ( $result_size > 1 && $is_company && ( $new_company / $result_size ) > $company_cap ) {
				continue;
			}

			$result[]                       = $post;
			$platform_counts[ $plat ]       = $plat_count;
			$company_count                  = $new_company;
		}

		return $result;
	}

	/**
	 * Backfill with older published posts by rank_score, excluding already-shown IDs.
	 */
	private static function backfill( int $needed, array $exclude_ids, array $args ): array {
		if ( $needed <= 0 ) {
			return array();
		}

		global $wpdb;
		$table = $wpdb->prefix . 'aifirst_community_posts';

		$where  = array( "p.status = 'published'" );
		$values = array();

		if ( ! empty( $exclude_ids ) ) {
			$placeholders = implode( ',', array_fill( 0, count( $exclude_ids ), '%d' ) );
			$where[]      = "p.post_id NOT IN ({$placeholders})";
			$values       = array_merge( $values, array_map( 'absint', $exclude_ids ) );
		}

		if ( ! empty( $args['platform'] ) ) {
			$where[]  = 'p.platform = %s';
			$values[] = sanitize_key( $args['platform'] );
		}

		$values[] = $needed;

		$where_str = implode( ' AND ', $where );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT p.* FROM {$table} p WHERE {$where_str} ORDER BY p.rank_score DESC LIMIT %d",
				...$values
			),
			ARRAY_A
		);

		return $rows ?: array();
	}

	/* ------------------------------------------------------------------ */
	/* SQL builder                                                        */
	/* ------------------------------------------------------------------ */

	private static function build_sql( array $args ): array {
		global $wpdb;

		$table      = $wpdb->prefix . 'aifirst_community_posts';
		$feat_table = $wpdb->prefix . 'aifirst_community_post_features';
		$tool_table = $wpdb->prefix . 'aifirst_community_post_tools';

		$from   = "{$table} p";
		$where  = array( "p.status = 'published'" );
		$values = array();

		if ( ! empty( $args['platform'] ) ) {
			$where[]  = 'p.platform = %s';
			$values[] = sanitize_key( $args['platform'] );
		}

		if ( ! empty( $args['feature'] ) ) {
			$term = get_term_by( 'slug', sanitize_key( $args['feature'] ), 'aifirst_feature' );
			if ( $term ) {
				$from    .= " INNER JOIN {$feat_table} pf ON p.post_id = pf.post_id";
				$where[]  = 'pf.term_id = %d';
				$values[] = (int) $term->term_id;
			}
		}

		if ( ! empty( $args['tool'] ) ) {
			$tool = AIFirst_Community_Core_Bridge::get_tool_by_slug( sanitize_key( $args['tool'] ) );
			if ( $tool ) {
				$from    .= " INNER JOIN {$tool_table} pt ON p.post_id = pt.post_id";
				$where[]  = 'pt.tool_id = %d';
				$values[] = (int) $tool['tool_id'];
			}
		}

		$time = sanitize_key( $args['time'] ?? 'all' );
		if ( '7d' === $time ) {
			$where[]  = 'p.posted_at >= %s';
			$values[] = gmdate( 'Y-m-d H:i:s', strtotime( '-7 days' ) );
		} elseif ( '30d' === $time ) {
			$where[]  = 'p.posted_at >= %s';
			$values[] = gmdate( 'Y-m-d H:i:s', strtotime( '-30 days' ) );
		} elseif ( 'older' === $time ) {
			$where[]  = 'p.posted_at < %s';
			$values[] = gmdate( 'Y-m-d H:i:s', strtotime( '-30 days' ) );
		}

		return array(
			'from'   => $from,
			'where'  => implode( ' AND ', $where ),
			'values' => $values,
		);
	}

	/* ------------------------------------------------------------------ */
	/* Cache                                                              */
	/* ------------------------------------------------------------------ */

	private static function cache_key( array $args ): string {
		$sig = md5( wp_json_encode( array(
			'p'  => $args['platform'],
			'f'  => $args['feature'],
			't'  => $args['tool'],
			'ti' => $args['time'],
			's'  => $args['sort'],
			'pp' => $args['per_page'],
			'pg' => $args['page'],
			'c'  => $args['apply_caps'],
		) ) );
		return 'aifirst_feed_' . $sig;
	}

	/**
	 * Clear all feed transients. Called on import, admin edit, settings save.
	 */
	public static function clear_cache(): void {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_aifirst_feed_%' OR option_name LIKE '_transient_timeout_aifirst_feed_%'"
		);
	}
}
