<?php
/**
 * Sync admin screen: Community > Sync.
 *
 * B5: last import time and result, next scheduled run, "Sync now",
 * the last 50 sync log rows, and the collector's run-report.json
 * summary if reachable.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AIFirst_Community_Sync_Admin {

	public function __construct() {
		add_action( 'admin_menu', array( $this, 'register_menu' ), 25 );
	}

	public function register_menu(): void {
		add_submenu_page(
			'aifirst-community',
			__( 'Sync', 'aifirstsaas-community' ),
			__( 'Sync', 'aifirstsaas-community' ),
			'manage_options',
			'aifirst-community-sync',
			array( $this, 'render_page' ),
			30
		);
	}

	public function render_page(): void {
		$notice = get_transient( 'aifirst_community_sync_notice' );
		if ( $notice ) {
			delete_transient( 'aifirst_community_sync_notice' );
		}

		$last_sync = AIFirst_Community_Sync::get_last_sync_time();
		$next_sync = AIFirst_Community_Sync::get_next_scheduled();
		$log       = AIFirst_Community_Sync::get_log( 50 );
		$report    = AIFirst_Community_Sync::get_run_report();
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Feed Sync', 'aifirstsaas-community' ); ?></h1>

			<?php if ( $notice ) : ?>
				<div class="notice notice-<?php echo esc_attr( $notice['type'] ); ?> is-dismissible">
					<p><?php echo esc_html( $notice['message'] ); ?></p>
				</div>
			<?php endif; ?>

			<div class="card" style="max-width:720px;">
				<h2 style="margin-top:0;"><?php esc_html_e( 'Status', 'aifirstsaas-community' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th><?php esc_html_e( 'Last successful import', 'aifirstsaas-community' ); ?></th>
						<td>
							<?php if ( $last_sync > 0 ) : ?>
								<?php
								echo esc_html(
									sprintf(
										/* translators: 1: date/time, 2: human time diff */
										__( '%1$s (%2$s ago)', 'aifirstsaas-community' ),
										wp_date( 'Y-m-d H:i:s T', $last_sync ),
										human_time_diff( $last_sync )
									)
								);
								?>
							<?php else : ?>
								<em><?php esc_html_e( 'Never', 'aifirstsaas-community' ); ?></em>
							<?php endif; ?>
						</td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Next scheduled run', 'aifirstsaas-community' ); ?></th>
						<td>
							<?php if ( $next_sync > 0 ) : ?>
								<?php
								echo esc_html(
									sprintf(
										/* translators: 1: date/time, 2: human time diff */
										__( '%1$s (in %2$s)', 'aifirstsaas-community' ),
										wp_date( 'Y-m-d H:i:s T', $next_sync ),
										human_time_diff( time(), $next_sync )
									)
								);
								?>
							<?php else : ?>
								<em><?php esc_html_e( 'Not scheduled', 'aifirstsaas-community' ); ?></em>
							<?php endif; ?>
						</td>
					</tr>
					<?php if ( AIFirst_Community_Stale::is_stale() ) : ?>
						<tr>
							<th></th>
							<td><span style="color:#d63638;font-weight:600;"><?php esc_html_e( 'Feed is stale.', 'aifirstsaas-community' ); ?></span></td>
						</tr>
					<?php endif; ?>
				</table>

				<form method="post" style="margin-top:12px;">
					<?php wp_nonce_field( 'aifirst_community_sync_now', 'aifirst_community_sync_now_nonce' ); ?>
					<?php submit_button( __( 'Sync Now', 'aifirstsaas-community' ), 'primary', 'sync_now', false ); ?>
				</form>
			</div>

			<?php if ( $report ) : ?>
			<div class="card" style="max-width:720px;margin-top:20px;">
				<h2 style="margin-top:0;"><?php esc_html_e( 'Collector Run Report', 'aifirstsaas-community' ); ?></h2>
				<table class="widefat striped" style="max-width:100%;">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Field', 'aifirstsaas-community' ); ?></th>
							<th><?php esc_html_e( 'Value', 'aifirstsaas-community' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php if ( isset( $report['run_id'] ) ) : ?>
							<tr><td><?php esc_html_e( 'Run ID', 'aifirstsaas-community' ); ?></td><td><?php echo esc_html( $report['run_id'] ); ?></td></tr>
						<?php endif; ?>
						<?php if ( isset( $report['generated_at'] ) ) : ?>
							<tr><td><?php esc_html_e( 'Generated', 'aifirstsaas-community' ); ?></td><td><?php echo esc_html( $report['generated_at'] ); ?></td></tr>
						<?php endif; ?>
						<?php if ( isset( $report['duration_seconds'] ) ) : ?>
							<tr><td><?php esc_html_e( 'Duration', 'aifirstsaas-community' ); ?></td><td><?php echo esc_html( $report['duration_seconds'] . 's' ); ?></td></tr>
						<?php endif; ?>
						<?php if ( isset( $report['youtube_quota_used'] ) ) : ?>
							<tr><td><?php esc_html_e( 'YouTube Quota Used', 'aifirstsaas-community' ); ?></td><td><?php echo esc_html( $report['youtube_quota_used'] ); ?></td></tr>
						<?php endif; ?>
						<?php if ( ! empty( $report['sources'] ) && is_array( $report['sources'] ) ) : ?>
							<?php foreach ( $report['sources'] as $src_name => $src_data ) : ?>
								<tr>
									<td><?php echo esc_html( ucfirst( $src_name ) ); ?></td>
									<td>
										<?php
										$parts = array();
										if ( isset( $src_data['fetched'] ) ) {
											$parts[] = sprintf( __( '%d fetched', 'aifirstsaas-community' ), $src_data['fetched'] );
										}
										if ( isset( $src_data['kept'] ) ) {
											$parts[] = sprintf( __( '%d kept', 'aifirstsaas-community' ), $src_data['kept'] );
										}
										if ( isset( $src_data['rejected'] ) ) {
											$parts[] = sprintf( __( '%d rejected', 'aifirstsaas-community' ), $src_data['rejected'] );
										}
										if ( ! empty( $src_data['error'] ) ) {
											$parts[] = esc_html( $src_data['error'] );
										}
										echo esc_html( implode( ', ', $parts ) );
										?>
									</td>
								</tr>
							<?php endforeach; ?>
						<?php endif; ?>
						<?php if ( ! empty( $report['errors'] ) && is_array( $report['errors'] ) ) : ?>
							<tr>
								<td><?php esc_html_e( 'Errors', 'aifirstsaas-community' ); ?></td>
								<td><?php echo esc_html( implode( '; ', $report['errors'] ) ); ?></td>
							</tr>
						<?php endif; ?>
					</tbody>
				</table>
			</div>
			<?php endif; ?>

			<div class="card" style="max-width:720px;margin-top:20px;">
				<h2 style="margin-top:0;"><?php esc_html_e( 'Sync Log (last 50 runs)', 'aifirstsaas-community' ); ?></h2>

				<?php if ( empty( $log ) ) : ?>
					<p><em><?php esc_html_e( 'No sync runs yet.', 'aifirstsaas-community' ); ?></em></p>
				<?php else : ?>
					<table class="widefat striped" style="max-width:100%;">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Started', 'aifirstsaas-community' ); ?></th>
								<th><?php esc_html_e( 'Status', 'aifirstsaas-community' ); ?></th>
								<th><?php esc_html_e( 'Fetched', 'aifirstsaas-community' ); ?></th>
								<th><?php esc_html_e( 'Added', 'aifirstsaas-community' ); ?></th>
								<th><?php esc_html_e( 'Updated', 'aifirstsaas-community' ); ?></th>
								<th><?php esc_html_e( 'Dups', 'aifirstsaas-community' ); ?></th>
								<th><?php esc_html_e( 'Skip', 'aifirstsaas-community' ); ?></th>
								<th><?php esc_html_e( 'Error', 'aifirstsaas-community' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $log as $row ) : ?>
								<tr>
									<td><?php echo esc_html( $row['started_at'] ); ?></td>
									<td>
										<?php
										$badge = 'success' === $row['status'] ? 'color:#00a32a;' : 'color:#d63638;';
										printf( '<span style="%s">%s</span>', esc_attr( $badge ), esc_html( $row['status'] ) );
										?>
									</td>
									<td><?php echo esc_html( $row['fetched'] ); ?></td>
									<td><?php echo esc_html( $row['added'] ); ?></td>
									<td><?php echo esc_html( $row['updated'] ); ?></td>
									<td><?php echo esc_html( $row['duplicates'] ); ?></td>
									<td><?php echo esc_html( $row['skipped'] ); ?></td>
									<td><?php echo esc_html( $row['error'] ?? '' ); ?></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				<?php endif; ?>
			</div>

			<div class="card" style="max-width:720px;margin-top:20px;">
				<h2 style="margin-top:0;"><?php esc_html_e( 'Setup Note', 'aifirstsaas-community' ); ?></h2>
				<p>
					<?php
					printf(
						/* translators: %s: wp-cron.php path */
						esc_html__( 'For reliable scheduling, add a real server cron in Hostinger hPanel that hits %s every 15 minutes.', 'aifirstsaas-community' ),
						'<code>wp-cron.php</code>'
					);
					?>
				</p>
			</div>
		</div>
		<?php
	}
}
