<?php
/**
 * Ranking: computes rank_score for every published social post.
 *
 * rank_score = engagement_pct × 0.5^(age_hours / half_life_hours) × tier_boost  (+1000 if pinned)
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AIFirst_Community_Ranking {

	/**
	 * Recompute rank_score for all published posts.
	 */
	public static function recompute_all(): void {
		global $wpdb;

		$table    = $wpdb->prefix . 'aifirst_community_posts';
		$settings = get_option( 'aifirst_community_feed_settings', array() );

		$half_life = max( 1, (int) ( $settings['half_life_hours'] ?? 72 ) );
		$boosts    = array(
			'A' => (float) ( $settings['tier_a_boost'] ?? 1.5 ),
			'B' => (float) ( $settings['tier_b_boost'] ?? 1.0 ),
			'C' => (float) ( $settings['tier_c_boost'] ?? 0.8 ),
		);
		$manual_pct = (float) ( $settings['manual_default_pct'] ?? 0.8 );

		self::update_engagement_percentiles( $table, $manual_pct );

		$now_ts = time();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$posts = $wpdb->get_results(
			"SELECT post_id, engagement_pct, posted_at, author_tier, is_pinned, source_type
			 FROM {$table}
			 WHERE status = 'published'",
			ARRAY_A
		);

		if ( empty( $posts ) ) {
			return;
		}

		foreach ( $posts as $post ) {
			$posted_ts = strtotime( $post['posted_at'] );
			$age_hours = max( 0, ( $now_ts - $posted_ts ) / 3600 );

			$pct = (float) $post['engagement_pct'];
			if ( 'manual' === $post['source_type'] && null === $post['engagement_pct'] ) {
				$pct = $manual_pct;
			}

			$decay      = pow( 0.5, $age_hours / $half_life );
			$tier_boost = $boosts[ $post['author_tier'] ] ?? 1.0;
			$score      = $pct * $decay * $tier_boost;

			if ( (int) $post['is_pinned'] ) {
				$score += 1000;
			}

			$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$table,
				array( 'rank_score' => round( $score, 6 ) ),
				array( 'post_id' => (int) $post['post_id'] ),
				array( '%f' ),
				array( '%d' )
			);
		}
	}

	/**
	 * Compute engagement_pct: percentile of eng_primary among published
	 * posts on the same platform from the last 30 days.
	 */
	private static function update_engagement_percentiles( string $table, float $manual_pct ): void {
		global $wpdb;

		$platforms = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			"SELECT DISTINCT platform FROM {$table} WHERE status = 'published'"
		);

		if ( empty( $platforms ) ) {
			return;
		}

		$cutoff = gmdate( 'Y-m-d H:i:s', strtotime( '-30 days' ) );

		foreach ( $platforms as $platform ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$values = $wpdb->get_col( $wpdb->prepare(
				"SELECT eng_primary FROM {$table}
				 WHERE status = 'published' AND platform = %s AND posted_at >= %s AND eng_primary IS NOT NULL
				 ORDER BY eng_primary ASC",
				$platform,
				$cutoff
			) );

			$count = count( $values );

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$posts = $wpdb->get_results( $wpdb->prepare(
				"SELECT post_id, eng_primary, source_type FROM {$table}
				 WHERE status = 'published' AND platform = %s",
				$platform
			), ARRAY_A );

			foreach ( $posts as $post ) {
				if ( 'manual' === $post['source_type'] && null === $post['eng_primary'] ) {
					$pct = $manual_pct;
				} elseif ( null === $post['eng_primary'] || $count < 1 ) {
					$pct = 0;
				} else {
					$rank = 0;
					foreach ( $values as $i => $v ) {
						if ( (int) $post['eng_primary'] >= (int) $v ) {
							$rank = $i + 1;
						}
					}
					$pct = $rank / $count;
				}

				$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
					$table,
					array( 'engagement_pct' => round( $pct, 4 ) ),
					array( 'post_id' => (int) $post['post_id'] ),
					array( '%f' ),
					array( '%d' )
				);
			}
		}
	}
}
