<?php
/**
 * Stale feed notice and email alert.
 *
 * B6: persistent admin notice after 36h without a successful import,
 * plus one email per stale period.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AIFirst_Community_Stale {

	public function __construct() {
		add_action( 'admin_notices', array( $this, 'maybe_show_notice' ) );
		add_action( 'aifirst_community_sync_cron', array( $this, 'maybe_send_email' ), 20 );
	}

	/**
	 * Show a persistent admin notice when the feed is stale.
	 */
	public function maybe_show_notice(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		if ( ! self::is_stale() ) {
			return;
		}

		$last   = AIFirst_Community_Sync::get_last_sync_time();
		$ago    = $last > 0 ? human_time_diff( $last ) : __( 'never', 'aifirstsaas-community' );
		$link   = admin_url( 'admin.php?page=aifirst-community-sync' );

		printf(
			'<div class="notice notice-warning"><p><strong>%s</strong> %s <a href="%s">%s</a></p></div>',
			esc_html__( 'Social feed is stale.', 'aifirstsaas-community' ),
			sprintf(
				/* translators: %s: human time diff */
				esc_html__( 'Last successful import: %s ago.', 'aifirstsaas-community' ),
				esc_html( $ago )
			),
			esc_url( $link ),
			esc_html__( 'Go to Sync', 'aifirstsaas-community' )
		);
	}

	/**
	 * Send one email per stale period if the setting is on.
	 */
	public function maybe_send_email(): void {
		$settings = get_option( 'aifirst_community_feed_settings', array() );

		if ( empty( $settings['stale_email'] ?? true ) ) {
			return;
		}

		if ( ! self::is_stale() ) {
			delete_option( 'aifirst_community_stale_email_sent' );
			return;
		}

		if ( get_option( 'aifirst_community_stale_email_sent' ) ) {
			return;
		}

		$admin_email = get_option( 'admin_email' );
		$site_name   = get_bloginfo( 'name' );

		$subject = sprintf(
			/* translators: %s: site name */
			__( '[%s] Social feed is stale', 'aifirstsaas-community' ),
			$site_name
		);

		$last = AIFirst_Community_Sync::get_last_sync_time();
		$ago  = $last > 0 ? human_time_diff( $last ) : __( 'never', 'aifirstsaas-community' );
		$link = admin_url( 'admin.php?page=aifirst-community-sync' );

		$body = sprintf(
			/* translators: 1: time ago, 2: sync URL */
			__( "The social feed has not had a successful import for %1\$s.\n\nExisting posts are still showing, but no new posts are being imported.\n\nSync page: %2\$s", 'aifirstsaas-community' ),
			$ago,
			$link
		);

		wp_mail( $admin_email, $subject, $body );

		update_option( 'aifirst_community_stale_email_sent', time(), false );
	}

	/**
	 * Is the feed stale (no successful import within the alert threshold)?
	 */
	public static function is_stale(): bool {
		$last = AIFirst_Community_Sync::get_last_sync_time();
		if ( 0 === $last ) {
			$has_posts = AIFirst_Community_Posts_Query::count_all() > 0;
			return $has_posts;
		}

		$settings = get_option( 'aifirst_community_feed_settings', array() );
		$hours    = max( 1, (int) ( $settings['stale_alert_hours'] ?? 36 ) );

		return ( time() - $last ) > ( $hours * 3600 );
	}
}
