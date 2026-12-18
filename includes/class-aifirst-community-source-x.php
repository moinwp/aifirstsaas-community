<?php
/**
 * Phase 2 stub: X/Twitter API source.
 *
 * Not active in Phase 1; will fetch X posts via API in Phase 2.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AIFirst_Community_Source_X implements AIFirst_Community_Source {

	public function fetch_recent( int $tool_id ): array {
		return array();
	}

	public function can_fetch(): bool {
		return false;
	}

	public function get_cache_key( int $tool_id ): string {
		return 'aifirst_community_x_' . $tool_id;
	}
}
