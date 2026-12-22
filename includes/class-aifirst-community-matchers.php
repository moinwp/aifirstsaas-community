<?php
/**
 * Reusable matchers for tool matching and AI feature tagging.
 *
 * Used by Quick Add (Session 4) and the importer (Session 6).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AIFirst_Community_Matchers {

	private static array $stoplist = array( 'make', 'copy', 'bolt', 'base', 'flow', 'chat', 'note', 'task', 'link', 'play', 'aide' );

	/* ------------------------------------------------------------------ */
	/* Tool matching                                                      */
	/* ------------------------------------------------------------------ */

	/**
	 * Match tool names in text (title + snippet) and write post_tools rows.
	 *
	 * Case-insensitive whole-word match. Skips names under 4 characters
	 * unless they appear with exact case. Stoplist words are only matched
	 * case-sensitively or as part of their domain (e.g. "Make.com").
	 *
	 * @param int    $post_id The social post ID.
	 * @param string $title   Post title.
	 * @param string $snippet Post snippet.
	 */
	public static function match_tools( int $post_id, string $title, string $snippet ): void {
		global $wpdb;

		$tools = self::get_published_tools();
		if ( empty( $tools ) ) {
			return;
		}

		$text        = $title . ' ' . $snippet;
		$text_lower  = mb_strtolower( $text );
		$tools_table = $wpdb->prefix . 'aifirst_community_post_tools';

		$wpdb->delete( $tools_table, array( 'post_id' => $post_id, 'match_type' => 'auto' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		foreach ( $tools as $tool ) {
			$name = trim( $tool['title'] );
			if ( '' === $name ) {
				continue;
			}

			$name_lower = mb_strtolower( $name );
			$len        = mb_strlen( $name );

			if ( $len < 4 ) {
				if ( ! self::exact_case_word_match( $text, $name ) ) {
					continue;
				}
			} elseif ( in_array( $name_lower, self::$stoplist, true ) ) {
				if ( ! self::exact_case_word_match( $text, $name ) && ! self::domain_match( $text_lower, $name_lower ) ) {
					continue;
				}
			} else {
				if ( ! self::whole_word_match( $text_lower, $name_lower ) ) {
					continue;
				}
			}

			$wpdb->replace( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$tools_table,
				array(
					'post_id'    => $post_id,
					'tool_id'    => (int) $tool['tool_id'],
					'match_type' => 'auto',
				),
				array( '%d', '%d', '%s' )
			);
		}
	}

	/**
	 * Get all published tools via the core bridge + WP posts.
	 *
	 * @return array<int, array{tool_id: int, title: string}>
	 */
	private static function get_published_tools(): array {
		if ( ! AIFirst_Community_Core_Bridge::core_table_exists() ) {
			return array();
		}

		global $wpdb;

		$meta_table = AIFirst_Community_Core_Bridge::get_tool_meta_table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$results = $wpdb->get_results(
			"SELECT tm.tool_id, tm.tool_name AS title
			 FROM {$meta_table} tm
			 INNER JOIN {$wpdb->posts} p ON tm.post_id = p.ID
			 WHERE p.post_status = 'publish'
			 ORDER BY CHAR_LENGTH(tm.tool_name) DESC",
			ARRAY_A
		);

		return $results ?: array();
	}

	private static function whole_word_match( string $haystack, string $needle ): bool {
		$escaped = preg_quote( $needle, '/' );
		return (bool) preg_match( '/\b' . $escaped . '\b/iu', $haystack );
	}

	private static function exact_case_word_match( string $haystack, string $needle ): bool {
		$escaped = preg_quote( $needle, '/' );
		return (bool) preg_match( '/\b' . $escaped . '\b/u', $haystack );
	}

	private static function domain_match( string $haystack_lower, string $name_lower ): bool {
		return str_contains( $haystack_lower, $name_lower . '.com' )
			|| str_contains( $haystack_lower, $name_lower . '.io' )
			|| str_contains( $haystack_lower, $name_lower . '.ai' );
	}

	/* ------------------------------------------------------------------ */
	/* AI feature tagging                                                 */
	/* ------------------------------------------------------------------ */

	/**
	 * Match AI feature keywords in text and write post_features rows.
	 *
	 * The keyword map comes from the feed settings: one entry per
	 * aifirst_feature term, with comma-separated keywords.
	 *
	 * @param int    $post_id The social post ID.
	 * @param string $title   Post title.
	 * @param string $snippet Post snippet.
	 */
	public static function match_features( int $post_id, string $title, string $snippet ): void {
		global $wpdb;

		$keyword_map = self::get_feature_keyword_map();
		if ( empty( $keyword_map ) ) {
			return;
		}

		$text_lower      = mb_strtolower( $title . ' ' . $snippet );
		$features_table  = $wpdb->prefix . 'aifirst_community_post_features';

		$wpdb->delete( $features_table, array( 'post_id' => $post_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		foreach ( $keyword_map as $term_id => $keywords ) {
			foreach ( $keywords as $kw ) {
				if ( '' === $kw ) {
					continue;
				}
				if ( self::whole_word_match( $text_lower, mb_strtolower( $kw ) ) ) {
					$wpdb->replace( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
						$features_table,
						array(
							'post_id' => $post_id,
							'term_id' => (int) $term_id,
						),
						array( '%d', '%d' )
					);
					break;
				}
			}
		}
	}

	/**
	 * Get the feature keyword map from settings.
	 *
	 * @return array<int, string[]> term_id => array of keywords.
	 */
	public static function get_feature_keyword_map(): array {
		$settings = get_option( 'aifirst_community_feed_settings', array() );
		$raw      = $settings['feature_keywords'] ?? array();

		if ( ! is_array( $raw ) ) {
			return array();
		}

		$map = array();
		foreach ( $raw as $term_id => $keywords_str ) {
			$term_id = (int) $term_id;
			if ( $term_id < 1 ) {
				continue;
			}
			$keywords = array_filter( array_map( 'trim', explode( ',', $keywords_str ) ) );
			if ( ! empty( $keywords ) ) {
				$map[ $term_id ] = $keywords;
			}
		}

		return $map;
	}

	/**
	 * Run both matchers on a post.
	 */
	public static function match_all( int $post_id, string $title, string $snippet ): void {
		self::match_tools( $post_id, $title, $snippet );
		self::match_features( $post_id, $title, $snippet );
	}

	/* ------------------------------------------------------------------ */
	/* Query helpers for admin display                                    */
	/* ------------------------------------------------------------------ */

	/**
	 * Get matched tool names for a post.
	 *
	 * @return string[] Tool names.
	 */
	public static function get_post_tools( int $post_id ): array {
		global $wpdb;

		if ( ! AIFirst_Community_Core_Bridge::core_table_exists() ) {
			return array();
		}

		$tools_table = $wpdb->prefix . 'aifirst_community_post_tools';
		$meta_table  = AIFirst_Community_Core_Bridge::get_tool_meta_table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$results = $wpdb->get_col( $wpdb->prepare(
			"SELECT tm.tool_name FROM {$tools_table} pt
			 INNER JOIN {$meta_table} tm ON pt.tool_id = tm.tool_id
			 WHERE pt.post_id = %d
			 ORDER BY tm.tool_name",
			$post_id
		) );

		return $results ?: array();
	}

	/**
	 * Get matched feature term names for a post.
	 *
	 * @return string[] Term names.
	 */
	public static function get_post_features( int $post_id ): array {
		global $wpdb;

		$features_table = $wpdb->prefix . 'aifirst_community_post_features';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$term_ids = $wpdb->get_col( $wpdb->prepare(
			"SELECT term_id FROM {$features_table} WHERE post_id = %d",
			$post_id
		) );

		if ( empty( $term_ids ) ) {
			return array();
		}

		$names = array();
		foreach ( $term_ids as $tid ) {
			$term = get_term( (int) $tid );
			if ( $term && ! is_wp_error( $term ) ) {
				$names[] = $term->name;
			}
		}

		return $names;
	}
}
