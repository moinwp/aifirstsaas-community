<?php
/**
 * URL rewrite rules for /pulse/ (AI Pulse page).
 *
 * Registers the rewrite rule, query var, template loader, legacy
 * redirects, slug conflict detection, and version-based flush.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AIFirst_Community_Rewrite {

	public function __construct() {
		add_action( 'init', array( $this, 'register_rules' ) );
		add_filter( 'query_vars', array( $this, 'register_query_vars' ) );
		add_filter( 'template_include', array( $this, 'template_loader' ) );
		add_filter( 'pre_handle_404', array( $this, 'prevent_false_404' ), 10, 2 );
		add_action( 'template_redirect', array( $this, 'legacy_redirects' ) );
		add_action( 'admin_notices', array( $this, 'slug_conflict_notice' ) );
		add_action( 'admin_init', array( $this, 'maybe_flush_on_upgrade' ) );
	}

	/**
	 * Register rewrite rules for /pulse/.
	 */
	public function register_rules(): void {
		add_rewrite_rule(
			'^pulse/page/([0-9]+)/?$',
			'index.php?aifirst_community_page=1&paged=$matches[1]',
			'top'
		);

		add_rewrite_rule(
			'^pulse/?$',
			'index.php?aifirst_community_page=1',
			'top'
		);
	}

	/**
	 * Register the custom query var.
	 *
	 * @param string[] $vars Existing query vars.
	 * @return string[]
	 */
	public function register_query_vars( array $vars ): array {
		$vars[] = 'aifirst_community_page';
		return $vars;
	}

	/**
	 * /pulse/page/N/ is not backed by the main WP query, so core would send
	 * a 404 status whenever the blog has fewer than N pages of posts. Decide
	 * from the feed's own page count instead.
	 *
	 * @param bool     $handled Whether the 404 check is already handled.
	 * @param WP_Query $query   Main query.
	 */
	public function prevent_false_404( $handled, $query ) {
		if ( ! $query->get( 'aifirst_community_page' ) || self::slug_is_taken() ) {
			return $handled;
		}

		$settings = get_option( 'aifirst_community_feed_settings', array() );
		$paged    = max( 1, (int) $query->get( 'paged' ) );

		if ( $paged > 1 && 'phase1_stub' !== ( $settings['community_page_mode'] ?? 'social_feed' ) ) {
			// phpcs:disable WordPress.Security.NonceVerification.Recommended
			$total = AIFirst_Community_Feed_Query::count_published( array(
				'platform' => sanitize_key( wp_unslash( $_GET['platform'] ?? '' ) ),
				'feature'  => sanitize_key( wp_unslash( $_GET['feature'] ?? '' ) ),
				'time'     => sanitize_key( wp_unslash( $_GET['time'] ?? '' ) ) ?: 'all',
			) );
			// phpcs:enable
			if ( $paged > (int) ceil( $total / 24 ) ) {
				$query->set_404();
				status_header( 404 );
				nocache_headers();
				return true;
			}
		}

		status_header( 200 );
		return true;
	}

	/**
	 * Load the community landing template when the query var is set.
	 */
	public function template_loader( string $template ): string {
		if ( ! get_query_var( 'aifirst_community_page' ) ) {
			return $template;
		}

		if ( self::slug_is_taken() ) {
			return $template;
		}

		$custom = AIFIRST_COMMUNITY_DIR . 'templates/public/community-landing.php';

		if ( file_exists( $custom ) ) {
			return $custom;
		}

		return $template;
	}

	/**
	 * 301 redirect legacy paths to /pulse/.
	 */
	public function legacy_redirects(): void {
		if ( is_admin() ) {
			return;
		}

		$path = trim( $_SERVER['REQUEST_URI'] ?? '', '/' );
		$path = explode( '?', $path, 2 );
		$slug = $path[0];
		$qs   = isset( $path[1] ) ? '?' . $path[1] : '';

		$legacy = array(
			'resources/community',
			'resources/pulse',
		);

		$clean = rtrim( $slug, '/' );
		if ( in_array( $clean, $legacy, true ) || str_starts_with( $clean, 'resources/community/' ) || str_starts_with( $clean, 'resources/pulse/' ) ) {
			wp_safe_redirect( home_url( '/pulse/' . $qs ), 301 );
			exit;
		}
	}

	/**
	 * Flush rewrite rules on version upgrade.
	 */
	public function maybe_flush_on_upgrade(): void {
		$stored = get_option( 'aifirst_community_rewrite_version', '' );
		if ( $stored !== AIFIRST_COMMUNITY_VERSION ) {
			flush_rewrite_rules();
			update_option( 'aifirst_community_rewrite_version', AIFIRST_COMMUNITY_VERSION, true );
		}
	}

	/**
	 * Show an admin notice if the "pulse" slug is already taken.
	 */
	public function slug_conflict_notice(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		if ( ! self::slug_is_taken() ) {
			return;
		}

		printf(
			'<div class="notice notice-error"><p>%s</p></div>',
			esc_html__( 'AI Pulse: the slug "pulse" is already used by a page, post or term. The /pulse/ page cannot load until this conflict is resolved.', 'aifirstsaas-community' )
		);
	}

	/**
	 * Check if the "pulse" slug is already used by a page, post or term.
	 */
	public static function slug_is_taken(): bool {
		static $taken = null;

		if ( null !== $taken ) {
			return $taken;
		}

		$post = get_page_by_path( 'pulse', OBJECT, array( 'page', 'post' ) );
		if ( $post ) {
			$taken = true;
			return true;
		}

		$term = get_term_by( 'slug', 'pulse', 'category' );
		if ( $term ) {
			$taken = true;
			return true;
		}

		$taken = false;
		return false;
	}
}
