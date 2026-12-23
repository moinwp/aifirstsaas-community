<?php
/**
 * Plugin deactivation handler.
 *
 * Clears transients only. Does NOT drop tables.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AIFirst_Community_Deactivator {

	/**
	 * Run on plugin deactivation.
	 */
	public static function deactivate(): void {
		global $wpdb;

		AIFirst_Community_Sync::unschedule();

		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			"DELETE FROM {$wpdb->options}
			 WHERE option_name LIKE '_transient_aifirst_community_%'
			    OR option_name LIKE '_transient_timeout_aifirst_community_%'"
		);
	}
}
