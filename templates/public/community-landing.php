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

if ( 'phase1_stub' === $community_mode ) {
	include AIFIRST_COMMUNITY_DIR . 'templates/public/pulse-phase1.php';
} else {
	include AIFIRST_COMMUNITY_DIR . 'templates/public/pulse-feed.php';
}

get_footer();
