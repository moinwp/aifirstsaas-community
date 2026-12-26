<?php
/**
 * Social posts JSON importer (pull from collector's posts.json).
 *
 * B2: fetch, validate schema_version 1, sanitize, upsert by uid,
 * never change status or edited title/snippet on re-import, tool
 * matching and AI feature tagging, cross-platform duplicates by
 * linked_url within 7 days.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AIFirst_Community_Sync {

	public const CRON_HOOK       = 'aifirst_community_sync_cron';
	public const DAILY_HOOK      = 'aifirst_community_ranking_daily';
	private const MAX_SIZE       = 5242880; // 5 MB.
	private const TIMEOUT        = 20;
	private const LOG_KEEP       = 50;

	public function __construct() {
		add_action( self::CRON_HOOK, array( $this, 'run_import' ) );
		add_action( self::DAILY_HOOK, array( $this, 'daily_ranking' ) );
		add_action( 'admin_init', array( $this, 'handle_sync_now' ) );
	}

	/* ------------------------------------------------------------------ */
	/* Schedule management                                                */
	/* ------------------------------------------------------------------ */

	public static function schedule(): void {
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			$next = self::next_sync_time();
			wp_schedule_event( $next, 'twicedaily', self::CRON_HOOK );
		}
		if ( ! wp_next_scheduled( self::DAILY_HOOK ) ) {
			wp_schedule_event( time() + 3600, 'daily', self::DAILY_HOOK );
		}
	}

	public static function unschedule(): void {
		$ts = wp_next_scheduled( self::CRON_HOOK );
		if ( $ts ) {
			wp_unschedule_event( $ts, self::CRON_HOOK );
		}
		$ts2 = wp_next_scheduled( self::DAILY_HOOK );
		if ( $ts2 ) {
			wp_unschedule_event( $ts2, self::DAILY_HOOK );
		}
	}

	/**
	 * Next 01:17 or 13:17 UTC, whichever is soonest.
	 */
	private static function next_sync_time(): int {
		$now  = time();
		$hour = (int) gmdate( 'G', $now );
		$min  = (int) gmdate( 'i', $now );

		$today_0117 = gmmktime( 1, 17, 0, (int) gmdate( 'n', $now ), (int) gmdate( 'j', $now ), (int) gmdate( 'Y', $now ) );
		$today_1317 = $today_0117 + 43200;

		if ( $now < $today_0117 ) {
			return $today_0117;
		}
		if ( $now < $today_1317 ) {
			return $today_1317;
		}
		return $today_0117 + 86400;
	}

	/* ------------------------------------------------------------------ */
	/* Sync Now handler                                                   */
	/* ------------------------------------------------------------------ */

	public function handle_sync_now(): void {
		if ( ! isset( $_POST['aifirst_community_sync_now_nonce'] ) ) {
			return;
		}
		if ( ! wp_verify_nonce(
			sanitize_text_field( wp_unslash( $_POST['aifirst_community_sync_now_nonce'] ) ),
			'aifirst_community_sync_now'
		) ) {
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$result = $this->run_import();

		set_transient( 'aifirst_community_sync_notice', array(
			'type'    => ( 'success' === $result['status'] ) ? 'success' : 'error',
			'message' => $result['message'],
		), 60 );

		wp_safe_redirect( add_query_arg( 'page', 'aifirst-community-sync', admin_url( 'admin.php' ) ) );
		exit;
	}

	/* ------------------------------------------------------------------ */
	/* Daily ranking recompute                                            */
	/* ------------------------------------------------------------------ */

	public function daily_ranking(): void {
		AIFirst_Community_Ranking::recompute_all();
	}

	/* ------------------------------------------------------------------ */
	/* Import entry point                                                 */
	/* ------------------------------------------------------------------ */

	/**
	 * @return array{status: string, message: string}
	 */
	public function run_import(): array {
		$run_id    = 'wp-' . gmdate( 'Ymd-His' ) . '-' . wp_rand( 1000, 9999 );
		$started   = current_time( 'mysql', true );
		$stats     = array(
			'fetched'    => 0,
			'added'      => 0,
			'updated'    => 0,
			'duplicates' => 0,
			'skipped'    => 0,
		);

		$settings = get_option( 'aifirst_community_feed_settings', array() );
		$url = $settings['posts_json_url'] ?? 'https://raw.githubusercontent.com/moinwp/community-data-collecting/main/output/posts.json';

		if ( '' === $url ) {
			return $this->finish_run( $run_id, $started, 'error', __( 'No posts.json URL configured.', 'aifirstsaas-community' ), $stats );
		}

		if ( ! str_starts_with( $url, 'https://raw.githubusercontent.com/' ) ) {
			return $this->finish_run( $run_id, $started, 'error', __( 'posts.json URL must be on raw.githubusercontent.com.', 'aifirstsaas-community' ), $stats );
		}

		$response = wp_remote_get( $url, array(
			'timeout'             => self::TIMEOUT,
			'limit_response_size' => self::MAX_SIZE,
			'redirection'         => 3,
		) );

		if ( is_wp_error( $response ) ) {
			return $this->finish_run( $run_id, $started, 'error', $response->get_error_message(), $stats );
		}

		$code = wp_remote_retrieve_response_code( $response );
		if ( 200 !== $code ) {
			return $this->finish_run(
				$run_id, $started, 'error',
				sprintf( __( 'HTTP %d from posts.json URL.', 'aifirstsaas-community' ), $code ),
				$stats
			);
		}

		$body = wp_remote_retrieve_body( $response );
		$data = json_decode( $body, true );

		if ( ! is_array( $data ) ) {
			return $this->finish_run( $run_id, $started, 'error', __( 'Invalid JSON in posts.json.', 'aifirstsaas-community' ), $stats );
		}

		if ( 1 !== ( $data['schema_version'] ?? null ) ) {
			return $this->finish_run( $run_id, $started, 'error', __( 'Unsupported schema_version (expected 1).', 'aifirstsaas-community' ), $stats );
		}

		if ( ! is_array( $data['posts'] ?? null ) ) {
			return $this->finish_run( $run_id, $started, 'error', __( 'Missing posts array.', 'aifirstsaas-community' ), $stats );
		}

		$stats['fetched'] = count( $data['posts'] );

		$auto_publish = $settings['auto_publish'] ?? 'tier_ab';
		$blocked      = self::get_blocked_domains( $settings );

		foreach ( $data['posts'] as $raw ) {
			$result = $this->process_post( $raw, $auto_publish, $blocked );
			$stats[ $result ]++;
		}

		AIFirst_Community_Ranking::recompute_all();
		self::clear_feed_transients();
		update_option( 'aifirst_community_last_sync', time(), false );

		if ( isset( $data['run_id'] ) ) {
			update_option( 'aifirst_community_collector_run_id', sanitize_text_field( $data['run_id'] ), false );
		}

		$msg = sprintf(
			__( 'Sync complete: %1$d fetched, %2$d added, %3$d updated, %4$d duplicates, %5$d skipped.', 'aifirstsaas-community' ),
			$stats['fetched'], $stats['added'], $stats['updated'], $stats['duplicates'], $stats['skipped']
		);

		return $this->finish_run( $run_id, $started, 'success', $msg, $stats );
	}

	/* ------------------------------------------------------------------ */
	/* Per-post processing                                                */
	/* ------------------------------------------------------------------ */

	/**
	 * @return string One of: added, updated, duplicates, skipped
	 */
	private function process_post( array $raw, string $auto_publish, array $blocked ): string {
		$uid = sanitize_text_field( $raw['uid'] ?? '' );
		if ( '' === $uid || strlen( $uid ) !== 40 ) {
			return 'skipped';
		}

		$platform = sanitize_key( $raw['platform'] ?? '' );
		$valid_platforms = array( 'hackernews', 'youtube', 'bluesky', 'devto', 'x', 'reddit', 'linkedin', 'web' );
		if ( ! in_array( $platform, $valid_platforms, true ) ) {
			return 'skipped';
		}

		$post_url = esc_url_raw( $raw['post_url'] ?? '', array( 'https' ) );
		if ( '' === $post_url ) {
			return 'skipped';
		}

		if ( self::is_blocked_url( $post_url, $blocked ) || self::is_blocked_url( $raw['linked_url'] ?? '', $blocked ) ) {
			return 'skipped';
		}

		$canonical_url = esc_url_raw( $raw['canonical_url'] ?? $post_url, array( 'https' ) );
		$linked_url    = esc_url_raw( $raw['linked_url'] ?? '', array( 'https' ) );

		$title   = mb_substr( sanitize_text_field( $raw['title'] ?? '' ), 0, 300 );
		$snippet = mb_substr( sanitize_text_field( $raw['snippet'] ?? '' ), 0, 200 );

		$author_name   = mb_substr( sanitize_text_field( $raw['author_name'] ?? '' ), 0, 150 );
		$author_handle = mb_substr( sanitize_text_field( $raw['author_handle'] ?? '' ), 0, 150 );
		$author_url    = esc_url_raw( $raw['author_url'] ?? '' );
		$author_tier   = in_array( strtoupper( $raw['author_tier'] ?? '' ), array( 'A', 'B', 'C' ), true )
			? strtoupper( $raw['author_tier'] ) : 'C';
		$author_kind   = in_array( $raw['author_kind'] ?? '', array( 'person', 'company', 'media' ), true )
			? $raw['author_kind'] : 'person';

		$posted_at = sanitize_text_field( $raw['posted_at'] ?? '' );
		if ( ! empty( $posted_at ) ) {
			$ts = strtotime( $posted_at );
			$posted_at = $ts ? gmdate( 'Y-m-d H:i:s', $ts ) : current_time( 'mysql', true );
		} else {
			$posted_at = current_time( 'mysql', true );
		}

		$engagement = $raw['engagement'] ?? array();
		$eng_primary  = isset( $engagement['primary'] ) ? (int) $engagement['primary'] : null;
		$eng_comments = isset( $engagement['comments'] ) ? (int) $engagement['comments'] : null;
		$eng_likes    = isset( $engagement['likes'] ) ? (int) $engagement['likes'] : null;
		$eng_shares   = isset( $engagement['shares'] ) ? (int) $engagement['shares'] : null;
		$eng_views    = isset( $engagement['views'] ) ? (int) $engagement['views'] : null;

		$site_name = ( 'web' === $platform )
			? mb_substr( sanitize_text_field( $raw['extra']['site_name'] ?? '' ), 0, 100 )
			: null;

		$extra_json = ! empty( $raw['extra'] ) ? wp_json_encode( $raw['extra'] ) : null;

		$is_editor_pick = ! empty( $raw['extra']['editor_pick'] ) ? 1 : 0;
		$sheet_tools    = isset( $raw['extra']['matched_tools'] ) && is_array( $raw['extra']['matched_tools'] )
			? $raw['extra']['matched_tools'] : array();

		$now = current_time( 'mysql', true );

		$existing = AIFirst_Community_Posts_Query::get_by_uid( $uid );

		if ( $existing ) {
			$update = array(
				'eng_primary'     => $eng_primary,
				'eng_comments'    => $eng_comments,
				'eng_likes'       => $eng_likes,
				'eng_shares'      => $eng_shares,
				'eng_views'       => $eng_views,
				'is_editor_pick'  => $is_editor_pick,
				'last_seen_at'    => $now,
				'source_metadata' => $extra_json,
			);

			if ( ! (int) $existing['is_edited'] ) {
				$update['title']   = $title;
				$update['snippet'] = $snippet;
			}

			AIFirst_Community_Posts_Query::update( (int) $existing['post_id'], $update );
			$eff_title   = $existing['is_edited'] ? $existing['title'] : $title;
			$eff_snippet = $existing['is_edited'] ? $existing['snippet'] : $snippet;
			AIFirst_Community_Matchers::match_all( (int) $existing['post_id'], $eff_title, $eff_snippet );
			self::link_sheet_tools( (int) $existing['post_id'], $sheet_tools );

			return 'updated';
		}

		$status = $is_editor_pick ? 'published' : $this->determine_status( $author_tier, $auto_publish );

		$post_id = AIFirst_Community_Posts_Query::insert( array(
			'uid'             => $uid,
			'platform'        => $platform,
			'site_name'       => $site_name,
			'source_type'     => 'collector',
			'post_url'        => $post_url,
			'canonical_url'   => $canonical_url,
			'linked_url'      => '' !== $linked_url ? $linked_url : null,
			'title'           => $title,
			'snippet'         => $snippet,
			'author_name'     => $author_name,
			'author_handle'   => $author_handle,
			'author_url'      => $author_url,
			'author_tier'     => $author_tier,
			'author_kind'     => $author_kind,
			'posted_at'       => $posted_at,
			'eng_primary'     => $eng_primary,
			'eng_comments'    => $eng_comments,
			'eng_likes'       => $eng_likes,
			'eng_shares'      => $eng_shares,
			'eng_views'       => $eng_views,
			'is_editor_pick'  => $is_editor_pick,
			'status'          => $status,
			'source_metadata' => $extra_json,
		) );

		if ( ! $post_id ) {
			return 'skipped';
		}

		AIFirst_Community_Matchers::match_all( $post_id, $title, $snippet );
		self::link_sheet_tools( $post_id, $sheet_tools );

		$dup = $this->check_duplicate( $post_id, $linked_url, $posted_at );
		if ( $dup ) {
			return 'duplicates';
		}

		return 'added';
	}

	/* ------------------------------------------------------------------ */
	/* Auto-publish policy                                                */
	/* ------------------------------------------------------------------ */

	private function determine_status( string $tier, string $policy ): string {
		switch ( $policy ) {
			case 'tier_a':
				return 'A' === $tier ? 'published' : 'pending';
			case 'tier_ab':
				return in_array( $tier, array( 'A', 'B' ), true ) ? 'published' : 'pending';
			case 'nothing':
				return 'pending';
			default:
				return in_array( $tier, array( 'A', 'B' ), true ) ? 'published' : 'pending';
		}
	}

	/* ------------------------------------------------------------------ */
	/* Cross-platform duplicate detection                                 */
	/* ------------------------------------------------------------------ */

	private function check_duplicate( int $post_id, string $linked_url, string $posted_at ): bool {
		if ( '' === $linked_url ) {
			return false;
		}

		global $wpdb;
		$table  = $wpdb->prefix . 'aifirst_community_posts';
		$cutoff = gmdate( 'Y-m-d H:i:s', strtotime( $posted_at ) - 7 * 86400 );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$others = $wpdb->get_results( $wpdb->prepare(
			"SELECT post_id, rank_score FROM {$table}
			 WHERE linked_url = %s AND post_id != %d AND posted_at >= %s AND status != 'duplicate'
			 ORDER BY rank_score DESC",
			$linked_url,
			$post_id,
			$cutoff
		), ARRAY_A );

		if ( empty( $others ) ) {
			return false;
		}

		$this_score = (float) ( AIFirst_Community_Posts_Query::get_by_id( $post_id )['rank_score'] ?? 0 );

		$best = $others[0];
		if ( $this_score <= (float) $best['rank_score'] ) {
			AIFirst_Community_Posts_Query::update( $post_id, array(
				'status'       => 'duplicate',
				'duplicate_of' => (int) $best['post_id'],
			) );
			return true;
		}

		AIFirst_Community_Posts_Query::update( (int) $best['post_id'], array(
			'status'       => 'duplicate',
			'duplicate_of' => $post_id,
		) );

		return false;
	}

	/* ------------------------------------------------------------------ */
	/* Blocked domain helpers                                             */
	/* ------------------------------------------------------------------ */

	private static function get_blocked_domains( array $settings ): array {
		$raw     = $settings['blocked_domains'] ?? 'producthunt.com';
		$lines   = array_filter( array_map( 'trim', explode( "\n", $raw ) ) );
		$lines[] = 'producthunt.com';
		return array_unique( array_map( 'strtolower', $lines ) );
	}

	private static function is_blocked_url( string $url, array $blocked ): bool {
		if ( '' === $url ) {
			return false;
		}
		$host = strtolower( wp_parse_url( $url, PHP_URL_HOST ) ?: '' );
		$host = preg_replace( '/^www\./', '', $host );
		foreach ( $blocked as $domain ) {
			if ( $host === $domain || str_ends_with( $host, '.' . $domain ) ) {
				return true;
			}
		}
		return false;
	}

	/* ------------------------------------------------------------------ */
	/* Sync log                                                           */
	/* ------------------------------------------------------------------ */

	/**
	 * @return array{status: string, message: string}
	 */
	private function finish_run( string $run_id, string $started, string $status, string $message, array $stats ): array {
		global $wpdb;

		$table    = $wpdb->prefix . 'aifirst_community_sync_log';
		$finished = current_time( 'mysql', true );

		$wpdb->replace( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$table,
			array(
				'run_id'      => $run_id,
				'started_at'  => $started,
				'finished_at' => $finished,
				'status'      => $status,
				'fetched'     => $stats['fetched'],
				'added'       => $stats['added'],
				'updated'     => $stats['updated'],
				'duplicates'  => $stats['duplicates'],
				'skipped'     => $stats['skipped'],
				'error'       => 'error' === $status ? $message : null,
			),
			array( '%s', '%s', '%s', '%s', '%d', '%d', '%d', '%d', '%d', '%s' )
		);

		self::trim_log();

		return array( 'status' => $status, 'message' => $message );
	}

	private static function trim_log(): void {
		global $wpdb;
		$table = $wpdb->prefix . 'aifirst_community_sync_log';

		$count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( $count <= self::LOG_KEEP ) {
			return;
		}

		$cutoff = $wpdb->get_var( $wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			"SELECT started_at FROM {$table} ORDER BY started_at DESC LIMIT 1 OFFSET %d",
			self::LOG_KEEP - 1
		) );

		if ( $cutoff ) {
			$wpdb->query( $wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				"DELETE FROM {$table} WHERE started_at < %s",
				$cutoff
			) );
		}
	}

	/* ------------------------------------------------------------------ */
	/* Sheet-picks tool linking                                           */
	/* ------------------------------------------------------------------ */

	private static function link_sheet_tools( int $post_id, array $slugs ): void {
		if ( empty( $slugs ) || ! class_exists( 'AIFirst_Community_Core_Bridge' ) ) {
			return;
		}
		if ( ! AIFirst_Community_Core_Bridge::core_table_exists() ) {
			return;
		}

		global $wpdb;
		$table = $wpdb->prefix . 'aifirst_community_post_tools';

		// Remove previous sheet links for this post (auto links are kept by match_tools).
		$wpdb->delete( $table, array( 'post_id' => $post_id, 'match_type' => 'sheet' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		foreach ( $slugs as $slug ) {
			$slug = sanitize_key( $slug );
			if ( '' === $slug ) {
				continue;
			}
			$tool = AIFirst_Community_Core_Bridge::get_tool_by_slug( $slug );
			if ( ! $tool ) {
				continue;
			}
			$wpdb->replace( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$table,
				array(
					'post_id'    => $post_id,
					'tool_id'    => (int) $tool['tool_id'],
					'match_type' => 'sheet',
				),
				array( '%d', '%d', '%s' )
			);
		}
	}

	/* ------------------------------------------------------------------ */
	/* Helpers                                                            */
	/* ------------------------------------------------------------------ */

	public static function get_last_sync_time(): int {
		return (int) get_option( 'aifirst_community_last_sync', 0 );
	}

	public static function get_next_scheduled(): int {
		return (int) wp_next_scheduled( self::CRON_HOOK );
	}

	/**
	 * @return array[] Last N sync log rows.
	 */
	public static function get_log( int $limit = 50 ): array {
		global $wpdb;
		$table = $wpdb->prefix . 'aifirst_community_sync_log';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT * FROM {$table} ORDER BY started_at DESC LIMIT %d",
			$limit
		), ARRAY_A );

		return $rows ?: array();
	}

	/**
	 * Fetch the collector's run-report.json summary.
	 */
	public static function get_run_report(): ?array {
		$settings = get_option( 'aifirst_community_feed_settings', array() );
		$url = $settings['posts_json_url'] ?? 'https://raw.githubusercontent.com/moinwp/community-data-collecting/main/output/posts.json';

		if ( '' === $url ) {
			return null;
		}

		$report_url = str_replace( 'posts.json', 'run-report.json', $url );

		$response = wp_remote_get( $report_url, array(
			'timeout'             => 10,
			'limit_response_size' => 100000,
		) );

		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
			return null;
		}

		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		return is_array( $data ) ? $data : null;
	}

	public static function clear_feed_transients(): void {
		global $wpdb;
		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			"DELETE FROM {$wpdb->options}
			 WHERE option_name LIKE '_transient_aifirst_community_feed_%'
			    OR option_name LIKE '_transient_timeout_aifirst_community_feed_%'"
		);

		AIFirst_Community_Feed_Query::clear_cache();
	}
}
