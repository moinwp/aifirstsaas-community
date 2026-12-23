<?php
/**
 * Plugin Name: AI First SaaS Community
 * Plugin URI:  https://aifirstsaas.com
 * Description: Community discussion links for AI First SaaS directory tools — curated links to Reddit, GitHub, X/Twitter conversations and more.
 * Version:     1.3.2
 * Author:      AI First SaaS
 * Author URI:  https://aifirstsaas.com
 * License:     GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: aifirstsaas-community
 * Domain Path: /languages
 * Requires at least: 6.4
 * Requires PHP: 8.1
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'AIFIRST_COMMUNITY_VERSION', '1.3.2' );
define( 'AIFIRST_COMMUNITY_FILE', __FILE__ );
define( 'AIFIRST_COMMUNITY_PATH', plugin_dir_path( __FILE__ ) );
define( 'AIFIRST_COMMUNITY_DIR', AIFIRST_COMMUNITY_PATH );
define( 'AIFIRST_COMMUNITY_URL', plugin_dir_url( __FILE__ ) );
define( 'AIFIRST_COMMUNITY_BASENAME', plugin_basename( __FILE__ ) );

require_once AIFIRST_COMMUNITY_DIR . 'includes/class-aifirst-community-activator.php';
require_once AIFIRST_COMMUNITY_DIR . 'includes/class-aifirst-community-deactivator.php';
require_once AIFIRST_COMMUNITY_DIR . 'includes/class-aifirst-community-platforms.php';
require_once AIFIRST_COMMUNITY_DIR . 'includes/class-aifirst-community-core-bridge.php';
require_once AIFIRST_COMMUNITY_DIR . 'includes/class-aifirst-community-query.php';
require_once AIFIRST_COMMUNITY_DIR . 'includes/class-aifirst-community-admin.php';
require_once AIFIRST_COMMUNITY_DIR . 'includes/class-aifirst-community-render.php';
require_once AIFIRST_COMMUNITY_DIR . 'includes/class-aifirst-community-rewrite.php';
require_once AIFIRST_COMMUNITY_DIR . 'includes/class-aifirst-community-importer.php';
require_once AIFIRST_COMMUNITY_DIR . 'includes/class-aifirst-community-rest.php';
require_once AIFIRST_COMMUNITY_DIR . 'includes/class-aifirst-community-posts-query.php';
require_once AIFIRST_COMMUNITY_DIR . 'includes/class-aifirst-community-posts-admin.php';
require_once AIFIRST_COMMUNITY_DIR . 'includes/class-aifirst-community-quick-add.php';
require_once AIFIRST_COMMUNITY_DIR . 'includes/class-aifirst-community-tiers.php';
require_once AIFIRST_COMMUNITY_DIR . 'includes/class-aifirst-community-matchers.php';
require_once AIFIRST_COMMUNITY_DIR . 'includes/class-aifirst-community-ranking.php';
require_once AIFIRST_COMMUNITY_DIR . 'includes/class-aifirst-community-sync.php';
require_once AIFIRST_COMMUNITY_DIR . 'includes/class-aifirst-community-sync-admin.php';
require_once AIFIRST_COMMUNITY_DIR . 'includes/class-aifirst-community-stale.php';
require_once AIFIRST_COMMUNITY_DIR . 'includes/class-aifirst-community-feed-query.php';
require_once AIFIRST_COMMUNITY_DIR . 'includes/class-aifirst-community-seo.php';
require_once AIFIRST_COMMUNITY_DIR . 'includes/class-aifirst-community-slider.php';
require_once AIFIRST_COMMUNITY_DIR . 'includes/interface-aifirst-community-source.php';
require_once AIFIRST_COMMUNITY_DIR . 'includes/class-aifirst-community-source-reddit.php';
require_once AIFIRST_COMMUNITY_DIR . 'includes/class-aifirst-community-source-github.php';
require_once AIFIRST_COMMUNITY_DIR . 'includes/class-aifirst-community-source-x.php';

register_activation_hook( __FILE__, array( 'AIFirst_Community_Activator', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'AIFirst_Community_Deactivator', 'deactivate' ) );

/**
 * Initialize the plugin on plugins_loaded.
 */
function aifirst_community_init() {
	load_plugin_textdomain(
		'aifirstsaas-community',
		false,
		dirname( AIFIRST_COMMUNITY_BASENAME ) . '/languages'
	);

	new AIFirst_Community_Rewrite();

	new AIFirst_Community_Sync();

	if ( is_admin() ) {
		new AIFirst_Community_Admin();
		new AIFirst_Community_Importer();
		new AIFirst_Community_Posts_Admin();
		new AIFirst_Community_Quick_Add();
		new AIFirst_Community_Sync_Admin();
		new AIFirst_Community_Stale();
	}

	new AIFirst_Community_Render();
	new AIFirst_Community_REST();
	new AIFirst_Community_SEO();
	new AIFirst_Community_Slider();
}
add_action( 'plugins_loaded', 'aifirst_community_init' );

/**
 * Upgrade path: runs migrations, schedules crons, and flushes rewrites
 * when the stored version differs from the code version. This covers
 * zip-over-existing installs where the activation hook does not fire.
 */
function aifirst_community_maybe_upgrade(): void {
	$stored = get_option( 'aifirst_community_version', '0.0.0' );
	if ( $stored === AIFIRST_COMMUNITY_VERSION ) {
		return;
	}

	AIFirst_Community_Activator::activate();
}
add_action( 'plugins_loaded', 'aifirst_community_maybe_upgrade', 5 );

/**
 * Flush rewrite rules once after activation.
 */
function aifirst_community_maybe_flush_rewrite(): void {
	if ( get_option( 'aifirst_community_flush_rewrite' ) ) {
		flush_rewrite_rules();
		delete_option( 'aifirst_community_flush_rewrite' );
	}
}
add_action( 'init', 'aifirst_community_maybe_flush_rewrite', 99 );
