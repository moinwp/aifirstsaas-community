<?php
/**
 * Phase 2 stub: GitHub API source.
 *
 * Not active in Phase 1; will fetch GitHub discussions/issues via API in Phase 2.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AIFirst_Community_Source_GitHub implements AIFirst_Community_Source {

	public function fetch_recent( int $tool_id ): array {
		return array();
	}

	public function can_fetch(): bool {
		return false;
	}

	public function get_cache_key( int $tool_id ): string {
		return 'aifirst_community_github_' . $tool_id;
	}
}
