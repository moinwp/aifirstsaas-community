<?php
/**
 * SEO for /pulse/: page title, meta description, canonical, robots.
 *
 * Uses Rank Math filters when active, falls back to core WP filters.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AIFirst_Community_SEO {

	public function __construct() {
		if ( ! self::is_rank_math_active() ) {
			add_filter( 'document_title_parts', array( $this, 'wp_title' ), 20 );
			add_action( 'wp_head', array( $this, 'wp_meta' ), 1 );
			add_filter( 'wp_robots', array( $this, 'wp_robots' ), 20 );
			add_action( 'wp_head', array( $this, 'wp_canonical' ), 1 );
		} else {
			add_filter( 'rank_math/frontend/title', array( $this, 'rm_title' ), 20 );
			add_filter( 'rank_math/frontend/description', array( $this, 'rm_description' ), 20 );
			add_filter( 'rank_math/frontend/robots', array( $this, 'rm_robots' ), 20 );
			add_filter( 'rank_math/frontend/canonical', array( $this, 'rm_canonical' ), 20 );
		}
	}

	/* ------------------------------------------------------------------ */
	/* Helpers                                                            */
	/* ------------------------------------------------------------------ */

	private static function is_rank_math_active(): bool {
		return class_exists( 'RankMath' );
	}

	private static function is_pulse(): bool {
		return (bool) get_query_var( 'aifirst_community_page' );
	}

	private static function has_filters(): bool {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		return ! empty( $_GET['platform'] ) || ! empty( $_GET['feature'] )
			|| ! empty( $_GET['time'] ) || ! empty( $_GET['sort'] );
		// phpcs:enable
	}

	private static function get_page_num(): int {
		return max( 1, (int) get_query_var( 'paged', 1 ) );
	}

	private static function base_url(): string {
		return home_url( '/pulse/' );
	}

	private static function seo_title(): string {
		$settings = get_option( 'aifirst_community_feed_settings', array() );
		return $settings['seo_title'] ?? 'AI Pulse | AI First SaaS';
	}

	private static function meta_description(): string {
		$settings = get_option( 'aifirst_community_feed_settings', array() );
		return $settings['seo_description'] ?? '';
	}

	/* ------------------------------------------------------------------ */
	/* WordPress core filters                                             */
	/* ------------------------------------------------------------------ */

	public function wp_title( array $parts ): array {
		if ( ! self::is_pulse() ) {
			return $parts;
		}
		$parts['title'] = self::seo_title();
		unset( $parts['site'] );
		return $parts;
	}

	public function wp_meta(): void {
		if ( ! self::is_pulse() ) {
			return;
		}
		$desc = self::meta_description();
		if ( $desc ) {
			printf( '<meta name="description" content="%s" />' . "\n", esc_attr( $desc ) );
		}
	}

	public function wp_robots( array $robots ): array {
		if ( ! self::is_pulse() ) {
			return $robots;
		}

		if ( self::has_filters() ) {
			$robots['noindex'] = true;
			$robots['follow']  = true;
			unset( $robots['index'] );
		} else {
			$robots['index']  = true;
			$robots['follow'] = true;
			unset( $robots['noindex'] );
		}

		return $robots;
	}

	public function wp_canonical(): void {
		if ( ! self::is_pulse() ) {
			return;
		}

		remove_action( 'wp_head', 'rel_canonical' );

		$url = self::base_url();

		if ( ! self::has_filters() && self::get_page_num() > 1 ) {
			$url = home_url( '/pulse/page/' . self::get_page_num() . '/' );
		}

		printf( '<link rel="canonical" href="%s" />' . "\n", esc_url( $url ) );
	}

	/* ------------------------------------------------------------------ */
	/* Rank Math filters                                                  */
	/* ------------------------------------------------------------------ */

	public function rm_title( string $title ): string {
		if ( ! self::is_pulse() ) {
			return $title;
		}
		return self::seo_title();
	}

	public function rm_description( string $desc ): string {
		if ( ! self::is_pulse() ) {
			return $desc;
		}
		$custom = self::meta_description();
		return $custom ?: $desc;
	}

	public function rm_robots( array $robots ): array {
		if ( ! self::is_pulse() ) {
			return $robots;
		}

		if ( self::has_filters() ) {
			$robots['index']  = 'noindex';
			$robots['follow'] = 'follow';
		} else {
			$robots['index']  = 'index';
			$robots['follow'] = 'follow';
		}

		return $robots;
	}

	public function rm_canonical( $url ) {
		if ( ! self::is_pulse() ) {
			return $url;
		}

		if ( self::has_filters() ) {
			return self::base_url();
		}

		if ( self::get_page_num() > 1 ) {
			return home_url( '/pulse/page/' . self::get_page_num() . '/' );
		}

		return self::base_url();
	}
}
