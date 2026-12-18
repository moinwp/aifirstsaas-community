<?php
/**
 * Phase 2 scaffold: interface for automated community content sources.
 *
 * Each Phase 2 platform integration (Reddit API, GitHub API, X API, etc.)
 * will implement this interface.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

interface AIFirst_Community_Source {

	/**
	 * Fetch recent community content for a tool.
	 *
	 * @param int $tool_id The tool_id from wp_aifirst_tool_meta.
	 * @return array<int, array<string, mixed>> Array of content entries.
	 */
	public function fetch_recent( int $tool_id ): array;

	/**
	 * Check whether this source is enabled and can fetch data.
	 *
	 * @return bool True if API credentials are configured and the source is active.
	 */
	public function can_fetch(): bool;

	/**
	 * Get the transient cache key for this source and tool combination.
	 *
	 * @param int $tool_id The tool_id.
	 * @return string Transient key.
	 */
	public function get_cache_key( int $tool_id ): string;
}
