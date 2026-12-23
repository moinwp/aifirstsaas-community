<?php
/**
 * Frontend rendering on tool pages:
 * 1. Phase 1 Community Discussion links section.
 * 2. Phase 2 AI Pulse slider (posts matched to that tool).
 *
 * Rendered by the core template's action:
 *   do_action( 'aifirst_after_expert_take', $tool_id, $post_id )
 *
 * There is deliberately no the_content fallback: the core template prints
 * the_content above the tabs, before this action, so a fallback would win
 * and put the section in the wrong place.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AIFirst_Community_Render {

	private static bool $rendered = false;

	public function __construct() {
		add_action( 'aifirst_after_expert_take', array( $this, 'render_section' ), 10, 2 );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_styles' ) );
	}

	/**
	 * Render links + tool slider on a tool page.
	 *
	 * The tool is resolved from the post ID only. The core plugin's own
	 * tool_id is a slug, so the first argument is accepted but not used, and
	 * neither argument is type-hinted so no value can cause a TypeError.
	 *
	 * @param mixed $core_tool_id Core tool_id (slug). Unused.
	 * @param mixed $post_id      aifirst_tool post ID.
	 */
	public function render_section( $core_tool_id = null, $post_id = null ): void {
		if ( self::$rendered ) {
			return;
		}

		$post_id = is_numeric( $post_id ) && (int) $post_id > 0 ? (int) $post_id : (int) get_the_ID();
		if ( ! $post_id || 'aifirst_tool' !== get_post_type( $post_id ) ) {
			return;
		}

		self::$rendered = true;

		$settings      = get_option( 'aifirst_community_settings', array() );
		$feed_settings = get_option( 'aifirst_community_feed_settings', array() );

		$tool = AIFirst_Community_Core_Bridge::get_tool_by_post_id( $post_id );
		if ( ! $tool ) {
			return;
		}

		// Phase 1: Community Discussion links.
		$show_links = $settings['show_section'] ?? true;
		if ( $show_links ) {
			$this->render_links( $tool['tool_id'], $settings );
		}

		// Phase 2: AI Pulse tool slider.
		$show_slider = $feed_settings['show_tool_slider'] ?? true;
		if ( $show_slider ) {
			$this->render_tool_slider( $tool, $feed_settings );
		}
	}

	/**
	 * Render Phase 1 Community Discussion links for a tool.
	 */
	private function render_links( int $tool_id, array $settings ): void {
		$cache_key = 'aifirst_community_links_' . $tool_id;
		$cached    = get_transient( $cache_key );

		if ( false !== $cached ) {
			$links         = $cached['links'];
			$last_reviewed = $cached['last_reviewed'];
		} else {
			$links         = AIFirst_Community_Query::get_links_for_tool( $tool_id );
			$last_reviewed = AIFirst_Community_Query::get_latest_review_date( $tool_id );

			if ( ! empty( $links ) ) {
				set_transient( $cache_key, array(
					'links'         => $links,
					'last_reviewed' => $last_reviewed,
				), HOUR_IN_SECONDS );
			}
		}

		if ( empty( $links ) ) {
			return;
		}

		include AIFIRST_COMMUNITY_DIR . 'templates/partials/community-section.php';
	}

	/**
	 * Render Phase 2 tool-specific slider.
	 *
	 * Shows nothing (no heading, no empty box) when the tool has 0
	 * matching published posts.
	 *
	 * @param array $tool        Row from get_tool_by_post_id.
	 * @param array $feed_settings Feed settings.
	 */
	private function render_tool_slider( array $tool, array $feed_settings ): void {
		$tool_slug = $tool['tool_slug'] ?? '';
		if ( '' === $tool_slug ) {
			return;
		}

		$count = (int) ( $feed_settings['tool_slider_count'] ?? 6 );
		$count = min( max( 1, $count ), 20 );

		$tool_name = $tool['title'] ?? '';

		// "See all" always links to /pulse/ (no tool filter on /pulse/ yet).
		$html = AIFirst_Community_Slider::render( array(
			'orientation'  => 'horizontal',
			'count'        => $count,
			'tool'         => $tool_slug,
			'time'         => 'all',
			'title'        => sprintf(
				/* translators: %s: tool name */
				__( 'AI Pulse: posts about %s', 'aifirstsaas-community' ),
				$tool_name
			),
			'heading_level' => 'h3',
			'more_link'     => 'on',
			'card_context'  => 'tool_page',
		) );

		if ( '' !== $html ) {
			echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- rendered by Slider::render, all output escaped there
		}
	}

	/**
	 * Enqueue public stylesheet on tool pages.
	 */
	public function enqueue_styles(): void {
		if ( ! is_singular( 'aifirst_tool' ) && ! get_query_var( 'aifirst_community_page' ) ) {
			return;
		}

		wp_enqueue_style(
			'aifirst-community-public',
			AIFIRST_COMMUNITY_URL . 'assets/css/public.css',
			array(),
			AIFIRST_COMMUNITY_VERSION
		);
	}
}
