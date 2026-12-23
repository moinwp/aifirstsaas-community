<?php
/**
 * Frontend rendering: Community Pulse section on tool pages.
 *
 * Uses two hook strategies with deduplication:
 * 1. Action hook: aifirst_after_expert_take (if the core plugin fires it).
 * 2. Fallback: the_content filter (appends section at end of content).
 *
 * FLAG FOR OWNER: Verify which hook the core plugin's tool-page template
 * provides. If aifirst_after_expert_take exists, strategy 1 fires in the
 * correct position (after Expert Take, before AI Radar). If not, strategy 2
 * appends the section at the end of the_content output. The owner can add
 * do_action('aifirst_after_expert_take') to the core template for precise
 * placement.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AIFirst_Community_Render {

	private static bool $rendered = false;

	public function __construct() {
		add_action( 'aifirst_after_expert_take', array( $this, 'render_section' ) );
		add_filter( 'the_content', array( $this, 'maybe_append_to_content' ), 50 );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_styles' ) );
	}

	/**
	 * Render the Community Pulse section.
	 *
	 * Can be called directly in a template:
	 *   do_action( 'aifirst_after_expert_take' );
	 * or via the_content filter.
	 *
	 * @param int|null $post_id Optional post ID; defaults to current post.
	 */
	public function render_section( ?int $post_id = null ): void {
		if ( self::$rendered ) {
			return;
		}

		if ( ! $post_id ) {
			$post_id = get_the_ID();
		}

		if ( ! $post_id || 'aifirst_tool' !== get_post_type( $post_id ) ) {
			return;
		}

		$settings     = get_option( 'aifirst_community_settings', array() );
		$show_section = $settings['show_section'] ?? true;

		if ( ! $show_section ) {
			return;
		}

		$tool_id = AIFirst_Community_Core_Bridge::get_tool_id( $post_id );
		if ( ! $tool_id ) {
			return;
		}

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

		self::$rendered = true;

		include AIFIRST_COMMUNITY_DIR . 'templates/partials/community-section.php';
	}

	/**
	 * Fallback: append the section to the_content on tool pages.
	 *
	 * Only fires when the action-hook strategy has not already rendered.
	 */
	public function maybe_append_to_content( string $content ): string {
		if ( self::$rendered ) {
			return $content;
		}

		if ( ! is_singular( 'aifirst_tool' ) || ! in_the_loop() ) {
			return $content;
		}

		ob_start();
		$this->render_section();
		$section = ob_get_clean();

		if ( '' === $section ) {
			return $content;
		}

		return $content . $section;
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
