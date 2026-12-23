<?php
/**
 * Template: /pulse/ landing page (AI Pulse).
 *
 * Switches between Phase 2 social feed (default) and Phase 1 stub
 * based on community_page_mode setting.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$feed_settings    = get_option( 'aifirst_community_feed_settings', array() );
$community_mode   = $feed_settings['community_page_mode'] ?? 'social_feed';

wp_enqueue_style(
	'aifirst-community-public',
	AIFIRST_COMMUNITY_URL . 'assets/css/public.css',
	array(),
	AIFIRST_COMMUNITY_VERSION
);

get_header();

// Own scope: WordPress loads templates in the global scope, and these views
// use $post, $posts and $paged, which would overwrite the core globals that
// the footer, admin bar and SEO plugins read.
( static function ( string $view ): void {
	include AIFIRST_COMMUNITY_DIR . 'templates/public/' . $view . '.php';
} )( 'phase1_stub' === $community_mode ? 'pulse-phase1' : 'pulse-feed' );

get_footer();
