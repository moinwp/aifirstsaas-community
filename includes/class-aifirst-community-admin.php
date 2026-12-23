<?php
/**
 * Admin functionality: meta box, admin menu pages, dashboard widget.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AIFirst_Community_Admin {

	public function __construct() {
		add_action( 'add_meta_boxes', array( $this, 'register_meta_box' ) );
		add_action( 'save_post_aifirst_tool', array( $this, 'save_meta_box' ), 20, 2 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_scripts' ) );
		add_action( 'admin_menu', array( $this, 'register_admin_menu' ) );
		add_action( 'wp_dashboard_setup', array( $this, 'register_dashboard_widget' ) );
	}

	/* ================================================================== */
	/* Admin menu                                                         */
	/* ================================================================== */

	public function register_admin_menu(): void {
		add_menu_page(
			__( 'AI Pulse', 'aifirstsaas-community' ),
			__( 'AI Pulse', 'aifirstsaas-community' ),
			'edit_posts',
			'aifirst-community',
			array( $this, 'render_all_links_page' ),
			'dashicons-chart-line',
			30
		);

		add_submenu_page(
			'aifirst-community',
			__( 'Tool Links', 'aifirstsaas-community' ),
			__( 'Tool Links', 'aifirstsaas-community' ),
			'edit_posts',
			'aifirst-community',
			array( $this, 'render_all_links_page' ),
			50
		);

		add_submenu_page(
			'aifirst-community',
			__( 'AI Pulse Settings', 'aifirstsaas-community' ),
			__( 'Settings', 'aifirstsaas-community' ),
			'manage_options',
			'aifirst-community-settings',
			array( $this, 'render_settings_page' ),
			40
		);

		add_submenu_page(
			'aifirst-community',
			__( 'Import Tool Links', 'aifirstsaas-community' ),
			__( 'Import Tool Links', 'aifirstsaas-community' ),
			'edit_posts',
			'aifirst-community-import',
			array( $this, 'render_bulk_import_page' ),
			60
		);
	}

	/* ================================================================== */
	/* All Links page                                                     */
	/* ================================================================== */

	public function render_all_links_page(): void {
		if ( ! class_exists( 'WP_List_Table' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
		}

		$table = new AIFirst_Community_Links_Table();
		$table->process_bulk_action();
		$table->prepare_items();

		echo '<div class="wrap">';
		echo '<h1>' . esc_html__( 'Tool Links', 'aifirstsaas-community' ) . '</h1>';

		// Admin notices for bulk actions.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$bulk_msg = sanitize_text_field( wp_unslash( $_GET['bulk_msg'] ?? '' ) );
		if ( $bulk_msg ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $bulk_msg ) . '</p></div>';
		}

		echo '<form method="get">';
		echo '<input type="hidden" name="page" value="aifirst-community" />';
		$table->search_box( __( 'Search tools', 'aifirstsaas-community' ), 'tool-search' );
		$table->display();
		echo '</form>';
		echo '</div>';
	}

	/* ================================================================== */
	/* Settings page                                                      */
	/* ================================================================== */

	public function render_settings_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$saved = false;

		if ( isset( $_POST['aifirst_community_settings_nonce'] )
			&& wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['aifirst_community_settings_nonce'] ) ), 'aifirst_community_save_settings' )
		) {
			$settings = array(
				'show_section'     => isset( $_POST['show_section'] ),
				'section_title'    => sanitize_text_field( wp_unslash( $_POST['section_title'] ?? '' ) ),
				'section_subtitle' => sanitize_text_field( wp_unslash( $_POST['section_subtitle'] ?? '' ) ),
			);
			update_option( 'aifirst_community_settings', $settings );

			$delete_data = isset( $_POST['delete_data'] );
			update_option( 'aifirst_community_delete_data', $delete_data );

			// Save social feed settings.
			$feature_kw = array();
			if ( ! empty( $_POST['feature_keywords'] ) && is_array( $_POST['feature_keywords'] ) ) {
				foreach ( $_POST['feature_keywords'] as $tid => $val ) {
					$feature_kw[ (int) $tid ] = sanitize_text_field( wp_unslash( $val ) );
				}
			}

			$feed_settings = array(
				'posts_json_url'         => esc_url_raw( wp_unslash( $_POST['posts_json_url'] ?? '' ) ),
				'tier_people_csv_url'    => esc_url_raw( wp_unslash( $_POST['tier_people_csv_url'] ?? '' ) ),
				'tier_companies_csv_url' => esc_url_raw( wp_unslash( $_POST['tier_companies_csv_url'] ?? '' ) ),
				'auto_publish'           => sanitize_key( wp_unslash( $_POST['auto_publish'] ?? 'tier_ab' ) ),
				'feed_window_days'       => absint( $_POST['feed_window_days'] ?? 30 ),
				'slider_minimum'         => absint( $_POST['slider_minimum'] ?? 8 ),
				'half_life_hours'        => absint( $_POST['half_life_hours'] ?? 72 ),
				'tier_a_boost'           => (float) ( $_POST['tier_a_boost'] ?? 1.5 ),
				'tier_b_boost'           => (float) ( $_POST['tier_b_boost'] ?? 1.0 ),
				'tier_c_boost'           => (float) ( $_POST['tier_c_boost'] ?? 0.8 ),
				'manual_default_pct'     => (float) ( $_POST['manual_default_pct'] ?? 0.8 ),
				'mix_cap_platform_pct'   => absint( $_POST['mix_cap_platform_pct'] ?? 40 ),
				'mix_cap_company_pct'    => absint( $_POST['mix_cap_company_pct'] ?? 20 ),
				'stale_alert_hours'      => absint( $_POST['stale_alert_hours'] ?? 36 ),
				'stale_email'            => isset( $_POST['stale_email'] ),
				'seo_title'              => sanitize_text_field( wp_unslash( $_POST['seo_title'] ?? 'AI Pulse | AI First SaaS' ) ),
				'seo_description'        => sanitize_text_field( wp_unslash( $_POST['seo_description'] ?? '' ) ),
				'community_page_mode'    => sanitize_key( wp_unslash( $_POST['community_page_mode'] ?? 'social_feed' ) ),
				'blocked_domains'        => sanitize_textarea_field( wp_unslash( $_POST['blocked_domains'] ?? '' ) ),
				'show_tool_slider'       => isset( $_POST['show_tool_slider'] ),
				'tool_slider_count'      => min( max( 1, absint( $_POST['tool_slider_count'] ?? 6 ) ), 20 ),
				'feature_keywords'       => $feature_kw,
				'pulse_intro'            => sanitize_text_field( wp_unslash( $_POST['pulse_intro'] ?? '' ) ),
			);
			update_option( 'aifirst_community_feed_settings', $feed_settings );

			// Refresh tier CSV caches and clear feed transients.
			AIFirst_Community_Tiers::refresh_cache();
			AIFirst_Community_Feed_Query::clear_cache();

			$saved = true;
		}

		$settings      = get_option( 'aifirst_community_settings', array() );
		$feed_settings = get_option( 'aifirst_community_feed_settings', array() );
		$delete_data   = get_option( 'aifirst_community_delete_data', false );

		$show_section     = $settings['show_section'] ?? true;
		$section_title    = $settings['section_title'] ?? '';
		$section_subtitle = $settings['section_subtitle'] ?? '';
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'AI Pulse Settings', 'aifirstsaas-community' ); ?></h1>

			<?php if ( $saved ) : ?>
				<div class="notice notice-success is-dismissible">
					<p><?php esc_html_e( 'Settings saved.', 'aifirstsaas-community' ); ?></p>
				</div>
			<?php endif; ?>

			<form method="post">
				<?php wp_nonce_field( 'aifirst_community_save_settings', 'aifirst_community_settings_nonce' ); ?>

				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Display', 'aifirstsaas-community' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="show_section" value="1" <?php checked( $show_section ); ?> />
								<?php esc_html_e( 'Show tool page links', 'aifirstsaas-community' ); ?>
							</label>
							<br /><br />
							<label>
								<input type="checkbox" name="show_tool_slider" value="1" <?php checked( $feed_settings['show_tool_slider'] ?? true ); ?> />
								<?php esc_html_e( 'Show AI Pulse posts on tool pages', 'aifirstsaas-community' ); ?>
							</label>
							<br />
							<label for="tool_slider_count"><?php esc_html_e( 'Tool page slider count', 'aifirstsaas-community' ); ?></label>
							<input type="number" id="tool_slider_count" name="tool_slider_count" class="small-text"
								value="<?php echo esc_attr( $feed_settings['tool_slider_count'] ?? 6 ); ?>" min="1" max="20" />
						</td>
					</tr>
					<tr>
						<th scope="row">
							<label for="section_title"><?php esc_html_e( 'Section title', 'aifirstsaas-community' ); ?></label>
						</th>
						<td>
							<input type="text" id="section_title" name="section_title" class="regular-text"
								value="<?php echo esc_attr( $section_title ); ?>"
								placeholder="<?php esc_attr_e( 'Community Discussion', 'aifirstsaas-community' ); ?>" />
							<p class="description"><?php esc_html_e( 'Leave blank for the default.', 'aifirstsaas-community' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row">
							<label for="section_subtitle"><?php esc_html_e( 'Section subtitle', 'aifirstsaas-community' ); ?></label>
						</th>
						<td>
							<input type="text" id="section_subtitle" name="section_subtitle" class="regular-text"
								value="<?php echo esc_attr( $section_subtitle ); ?>"
								placeholder="<?php esc_attr_e( 'Where people are talking about this tool', 'aifirstsaas-community' ); ?>" />
						</td>
					</tr>
				</table>

				<hr />
				<h2><?php esc_html_e( 'Feed', 'aifirstsaas-community' ); ?></h2>
				<p class="description"><?php esc_html_e( 'Settings for the AI Pulse feed. The collector writes posts.json; WordPress pulls it on cron.', 'aifirstsaas-community' ); ?></p>

				<table class="form-table" role="presentation">
					<tr>
						<th scope="row">
							<label for="pulse_intro"><?php esc_html_e( 'Intro text', 'aifirstsaas-community' ); ?></label>
						</th>
						<td>
							<input type="text" id="pulse_intro" name="pulse_intro" class="large-text"
								value="<?php echo esc_attr( $feed_settings['pulse_intro'] ?? '' ); ?>"
								placeholder="<?php esc_attr_e( 'What builders, founders and users are saying about AI SaaS tools right now, gathered from across the web.', 'aifirstsaas-community' ); ?>" />
							<p class="description"><?php esc_html_e( 'Shown below the AI Pulse heading. Leave blank for the default.', 'aifirstsaas-community' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row">
							<label for="posts_json_url"><?php esc_html_e( 'posts.json URL', 'aifirstsaas-community' ); ?></label>
						</th>
						<td>
							<input type="url" id="posts_json_url" name="posts_json_url" class="large-text"
								value="<?php echo esc_attr( $feed_settings['posts_json_url'] ?? 'https://raw.githubusercontent.com/moinwp/community-data-collecting/main/output/posts.json' ); ?>"
								placeholder="https://raw.githubusercontent.com/..." />
							<p class="description"><?php esc_html_e( 'Public URL to the collector-generated posts.json file.', 'aifirstsaas-community' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Tier CSV URLs', 'aifirstsaas-community' ); ?></th>
						<td>
							<label for="tier_people_csv_url"><?php esc_html_e( 'People', 'aifirstsaas-community' ); ?></label><br />
							<input type="url" id="tier_people_csv_url" name="tier_people_csv_url" class="large-text"
								value="<?php echo esc_attr( $feed_settings['tier_people_csv_url'] ?? '' ); ?>"
								placeholder="https://docs.google.com/spreadsheets/d/.../pub?gid=...&single=true&output=csv" /><br /><br />
							<label for="tier_companies_csv_url"><?php esc_html_e( 'Companies & Media', 'aifirstsaas-community' ); ?></label><br />
							<input type="url" id="tier_companies_csv_url" name="tier_companies_csv_url" class="large-text"
								value="<?php echo esc_attr( $feed_settings['tier_companies_csv_url'] ?? '' ); ?>"
								placeholder="https://docs.google.com/spreadsheets/d/.../pub?gid=...&single=true&output=csv" />
							<p class="description"><?php esc_html_e( 'Published-to-web CSV URLs from the Tier A Google Sheet. People tab: name, x_handle, bluesky_handle, approve. Companies & Media tab: name, type, x_handle, approve.', 'aifirstsaas-community' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row">
							<label for="auto_publish"><?php esc_html_e( 'Auto-publish policy', 'aifirstsaas-community' ); ?></label>
						</th>
						<td>
							<?php $auto_publish = $feed_settings['auto_publish'] ?? 'tier_ab'; ?>
							<select id="auto_publish" name="auto_publish">
								<option value="tier_ab" <?php selected( $auto_publish, 'tier_ab' ); ?>><?php esc_html_e( 'Tier A + B (default)', 'aifirstsaas-community' ); ?></option>
								<option value="tier_a" <?php selected( $auto_publish, 'tier_a' ); ?>><?php esc_html_e( 'Tier A only', 'aifirstsaas-community' ); ?></option>
								<option value="none" <?php selected( $auto_publish, 'none' ); ?>><?php esc_html_e( 'Nothing (everything goes to Pending)', 'aifirstsaas-community' ); ?></option>
							</select>
							<p class="description"><?php esc_html_e( 'Tier C always goes to Pending regardless of this setting.', 'aifirstsaas-community' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row">
							<label for="community_page_mode"><?php esc_html_e( 'AI Pulse page template', 'aifirstsaas-community' ); ?></label>
						</th>
						<td>
							<?php $page_mode = $feed_settings['community_page_mode'] ?? 'social_feed'; ?>
							<select id="community_page_mode" name="community_page_mode">
								<option value="social_feed" <?php selected( $page_mode, 'social_feed' ); ?>><?php esc_html_e( 'Feed', 'aifirstsaas-community' ); ?></option>
								<option value="phase1_stub" <?php selected( $page_mode, 'phase1_stub' ); ?>><?php esc_html_e( 'Phase 1 stub (tools with community links)', 'aifirstsaas-community' ); ?></option>
							</select>
						</td>
					</tr>
					<tr>
						<th scope="row">
							<label for="feed_window_days"><?php esc_html_e( 'Feed window (days)', 'aifirstsaas-community' ); ?></label>
						</th>
						<td>
							<input type="number" id="feed_window_days" name="feed_window_days" class="small-text"
								value="<?php echo esc_attr( $feed_settings['feed_window_days'] ?? 30 ); ?>" min="7" max="365" />
						</td>
					</tr>
					<tr>
						<th scope="row">
							<label for="slider_minimum"><?php esc_html_e( 'Slider minimum before backfill', 'aifirstsaas-community' ); ?></label>
						</th>
						<td>
							<input type="number" id="slider_minimum" name="slider_minimum" class="small-text"
								value="<?php echo esc_attr( $feed_settings['slider_minimum'] ?? 8 ); ?>" min="1" max="20" />
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Ranking', 'aifirstsaas-community' ); ?></th>
						<td>
							<label for="half_life_hours"><?php esc_html_e( 'Half-life (hours)', 'aifirstsaas-community' ); ?></label>
							<input type="number" id="half_life_hours" name="half_life_hours" class="small-text"
								value="<?php echo esc_attr( $feed_settings['half_life_hours'] ?? 72 ); ?>" min="1" max="720" /><br /><br />
							<label for="tier_a_boost"><?php esc_html_e( 'Tier A boost', 'aifirstsaas-community' ); ?></label>
							<input type="number" id="tier_a_boost" name="tier_a_boost" class="small-text" step="0.1"
								value="<?php echo esc_attr( $feed_settings['tier_a_boost'] ?? 1.5 ); ?>" min="0.1" max="10" />
							<label for="tier_b_boost"><?php esc_html_e( 'Tier B boost', 'aifirstsaas-community' ); ?></label>
							<input type="number" id="tier_b_boost" name="tier_b_boost" class="small-text" step="0.1"
								value="<?php echo esc_attr( $feed_settings['tier_b_boost'] ?? 1.0 ); ?>" min="0.1" max="10" />
							<label for="tier_c_boost"><?php esc_html_e( 'Tier C boost', 'aifirstsaas-community' ); ?></label>
							<input type="number" id="tier_c_boost" name="tier_c_boost" class="small-text" step="0.1"
								value="<?php echo esc_attr( $feed_settings['tier_c_boost'] ?? 0.8 ); ?>" min="0.1" max="10" /><br /><br />
							<label for="manual_default_pct"><?php esc_html_e( 'Manual default percentile', 'aifirstsaas-community' ); ?></label>
							<input type="number" id="manual_default_pct" name="manual_default_pct" class="small-text" step="0.05"
								value="<?php echo esc_attr( $feed_settings['manual_default_pct'] ?? 0.8 ); ?>" min="0" max="1" />
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Mix caps', 'aifirstsaas-community' ); ?></th>
						<td>
							<label for="mix_cap_platform_pct"><?php esc_html_e( 'Platform cap (%)', 'aifirstsaas-community' ); ?></label>
							<input type="number" id="mix_cap_platform_pct" name="mix_cap_platform_pct" class="small-text"
								value="<?php echo esc_attr( $feed_settings['mix_cap_platform_pct'] ?? 40 ); ?>" min="10" max="100" />
							<label for="mix_cap_company_pct"><?php esc_html_e( 'Company cap (%)', 'aifirstsaas-community' ); ?></label>
							<input type="number" id="mix_cap_company_pct" name="mix_cap_company_pct" class="small-text"
								value="<?php echo esc_attr( $feed_settings['mix_cap_company_pct'] ?? 20 ); ?>" min="5" max="100" />
							<p class="description"><?php esc_html_e( 'No single platform over this %; company-kind posts max this %.', 'aifirstsaas-community' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row">
							<label for="seo_title"><?php esc_html_e( 'SEO page title', 'aifirstsaas-community' ); ?></label>
						</th>
						<td>
							<input type="text" id="seo_title" name="seo_title" class="large-text"
								value="<?php echo esc_attr( $feed_settings['seo_title'] ?? 'AI Pulse | AI First SaaS' ); ?>"
								placeholder="AI Pulse | AI First SaaS" />
							<p class="description"><?php esc_html_e( 'Title tag for /pulse/. Uses Rank Math when active, WordPress title filters as fallback.', 'aifirstsaas-community' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row">
							<label for="seo_description"><?php esc_html_e( 'Meta description', 'aifirstsaas-community' ); ?></label>
						</th>
						<td>
							<input type="text" id="seo_description" name="seo_description" class="large-text"
								value="<?php echo esc_attr( $feed_settings['seo_description'] ?? '' ); ?>"
								placeholder="<?php esc_attr_e( 'Real posts about AI SaaS from across the web.', 'aifirstsaas-community' ); ?>" maxlength="160" />
						</td>
					</tr>
					<tr>
						<th scope="row">
							<label for="stale_alert_hours"><?php esc_html_e( 'Stale alert (hours)', 'aifirstsaas-community' ); ?></label>
						</th>
						<td>
							<input type="number" id="stale_alert_hours" name="stale_alert_hours" class="small-text"
								value="<?php echo esc_attr( $feed_settings['stale_alert_hours'] ?? 36 ); ?>" min="1" max="720" />
							<br />
							<label>
								<input type="checkbox" name="stale_email" value="1" <?php checked( $feed_settings['stale_email'] ?? true ); ?> />
								<?php esc_html_e( 'Email the site admin when the feed goes stale (one email per stale period)', 'aifirstsaas-community' ); ?>
							</label>
						</td>
					</tr>
					<tr>
						<th scope="row">
							<label for="blocked_domains"><?php esc_html_e( 'Blocked domains', 'aifirstsaas-community' ); ?></label>
						</th>
						<td>
							<textarea id="blocked_domains" name="blocked_domains" rows="4" class="large-text"><?php echo esc_textarea( $feed_settings['blocked_domains'] ?? '' ); ?></textarea>
							<p class="description"><?php esc_html_e( 'One domain per line. producthunt.com is always blocked and cannot be removed.', 'aifirstsaas-community' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'AI feature keyword map', 'aifirstsaas-community' ); ?></th>
						<td>
							<?php
							$feature_kw_saved = $feed_settings['feature_keywords'] ?? array();
							if ( ! is_array( $feature_kw_saved ) ) {
								$feature_kw_saved = array();
							}
							$feature_terms = get_terms( array( 'taxonomy' => 'aifirst_feature', 'hide_empty' => false ) );
							if ( is_array( $feature_terms ) && ! empty( $feature_terms ) ) :
								foreach ( $feature_terms as $ft ) :
									$saved_val = $feature_kw_saved[ $ft->term_id ] ?? $ft->name;
									?>
									<label><?php echo esc_html( $ft->name ); ?></label><br />
									<input type="text" name="feature_keywords[<?php echo esc_attr( $ft->term_id ); ?>]" class="large-text"
										value="<?php echo esc_attr( $saved_val ); ?>" /><br /><br />
								<?php endforeach;
							else : ?>
								<p class="description"><?php esc_html_e( 'No aifirst_feature terms found. These are created by the core directory plugin.', 'aifirstsaas-community' ); ?></p>
							<?php endif; ?>
							<p class="description"><?php esc_html_e( 'Comma-separated keywords for each AI feature type. Posts matching these keywords are auto-tagged.', 'aifirstsaas-community' ); ?></p>
						</td>
					</tr>
				</table>

				<hr />
				<h2><?php esc_html_e( 'Bookmarklet', 'aifirstsaas-community' ); ?></h2>
				<p class="description"><?php esc_html_e( 'Drag this to your bookmarks bar. Click it on any page to Quick Add that URL as a social post.', 'aifirstsaas-community' ); ?></p>
				<?php
				$bookmarklet_url = add_query_arg(
					array( 'page' => 'aifirst-community-add-post' ),
					admin_url( 'admin.php' )
				);
				$bookmarklet_js = "javascript:void(window.open('" . esc_js( $bookmarklet_url ) . "&url='+encodeURIComponent(location.href)))";
				?>
				<p>
					<a href="<?php echo $bookmarklet_js; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JS bookmarklet ?>"
						class="button button-secondary"
						onclick="alert('<?php echo esc_js( __( 'Drag this button to your bookmarks bar!', 'aifirstsaas-community' ) ); ?>');return false;"
						title="<?php esc_attr_e( 'Drag to bookmarks bar', 'aifirstsaas-community' ); ?>">
						&#128278; <?php esc_html_e( 'Add to AI Pulse', 'aifirstsaas-community' ); ?>
					</a>
				</p>

				<hr />
				<h2><?php esc_html_e( 'Data', 'aifirstsaas-community' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Uninstall', 'aifirstsaas-community' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="delete_data" value="1" <?php checked( $delete_data ); ?> />
								<?php esc_html_e( 'Delete plugin data on uninstall', 'aifirstsaas-community' ); ?>
							</label>
							<p class="description">
								<?php esc_html_e( 'When checked, all tool link and feed post data will be permanently deleted when the plugin is uninstalled. Default: OFF (data is preserved).', 'aifirstsaas-community' ); ?>
							</p>
						</td>
					</tr>
				</table>

				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}

	/* ================================================================== */
	/* Bulk Import page (UI only — logic in Session 3)                    */
	/* ================================================================== */

	public function render_bulk_import_page(): void {
		$notice = get_transient( 'aifirst_community_import_notice' );
		if ( $notice ) {
			delete_transient( 'aifirst_community_import_notice' );
		}
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Import Tool Links', 'aifirstsaas-community' ); ?></h1>

			<?php if ( $notice ) : ?>
				<div class="notice notice-<?php echo esc_attr( $notice['type'] ); ?> is-dismissible">
					<p><?php echo esc_html( $notice['message'] ); ?></p>
				</div>
			<?php endif; ?>

			<div class="card" style="max-width:720px;">
				<h2><?php esc_html_e( 'CSV Format', 'aifirstsaas-community' ); ?></h2>
				<p><?php esc_html_e( 'Upload a CSV file with the following columns:', 'aifirstsaas-community' ); ?></p>
				<code>tool_slug,platform,url,label,description</code>

				<h3><?php esc_html_e( 'Example', 'aifirstsaas-community' ); ?></h3>
				<pre style="background:#f1f5f9;padding:12px;border-radius:8px;overflow-x:auto;">zapier,reddit,https://www.reddit.com/search/?q=zapier+ai,Reddit discussion,User experiences with Zapier Agents
zapier,github,https://github.com/zapier,GitHub,
make,reddit,https://www.reddit.com/r/Integromat/,r/Integromat community,</pre>

				<h3><?php esc_html_e( 'Supported platforms', 'aifirstsaas-community' ); ?></h3>
				<p>
					<?php
					$platforms = AIFirst_Community_Platforms::get_phase1();
					echo esc_html( implode( ', ', array_keys( $platforms ) ) );
					?>
				</p>
			</div>

			<form method="post" enctype="multipart/form-data" style="margin-top:20px;">
				<?php wp_nonce_field( 'aifirst_community_csv_import', 'aifirst_community_import_nonce' ); ?>

				<table class="form-table" role="presentation">
					<tr>
						<th scope="row">
							<label for="csv_file"><?php esc_html_e( 'CSV file', 'aifirstsaas-community' ); ?></label>
						</th>
						<td>
							<input type="file" id="csv_file" name="csv_file" accept=".csv" required />
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Duplicates', 'aifirstsaas-community' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="update_existing" value="1" />
								<?php esc_html_e( 'Update existing links (same tool + same URL)', 'aifirstsaas-community' ); ?>
							</label>
							<p class="description">
								<?php esc_html_e( 'By default, duplicate links are skipped. Check this to overwrite label and description of existing links.', 'aifirstsaas-community' ); ?>
							</p>
						</td>
					</tr>
				</table>

				<?php submit_button( __( 'Import', 'aifirstsaas-community' ) ); ?>
			</form>
		</div>
		<?php
	}

	/* ================================================================== */
	/* Dashboard widget — stale links                                     */
	/* ================================================================== */

	public function register_dashboard_widget(): void {
		if ( ! current_user_can( 'edit_posts' ) ) {
			return;
		}

		wp_add_dashboard_widget(
			'aifirst_community_stale_links',
			__( 'Tool Links Health', 'aifirstsaas-community' ),
			array( $this, 'render_dashboard_widget' )
		);
	}

	public function render_dashboard_widget(): void {
		$stale_count = AIFirst_Community_Query::count_stale_links( 90 );
		$threshold   = gmdate( 'Y-m-d', strtotime( '-90 days' ) );

		if ( 0 === $stale_count ) {
			echo '<p>' . esc_html__( 'All tool links have been reviewed in the last 90 days.', 'aifirstsaas-community' ) . '</p>';
			return;
		}

		$url = add_query_arg(
			array(
				'page'         => 'aifirst-community',
				'stale_before' => $threshold,
			),
			admin_url( 'admin.php' )
		);

		printf(
			'<p>%s</p><p><a href="%s" class="button">%s</a></p>',
			sprintf(
				/* translators: %d: number of stale tool links */
				esc_html( _n(
					'%d tool link has not been reviewed in 90+ days.',
					'%d tool links have not been reviewed in 90+ days.',
					$stale_count,
					'aifirstsaas-community'
				) ),
				$stale_count
			),
			esc_url( $url ),
			esc_html__( 'View stale links', 'aifirstsaas-community' )
		);
	}

	/* ================================================================== */
	/* Meta box on aifirst_tool CPT                                       */
	/* ================================================================== */

	public function register_meta_box(): void {
		add_meta_box(
			'aifirst-community-links',
			__( 'Tool Discussion Links', 'aifirstsaas-community' ),
			array( $this, 'render_meta_box' ),
			'aifirst_tool',
			'normal',
			'default'
		);
	}

	public function render_meta_box( \WP_Post $post ): void {
		if ( ! AIFirst_Community_Core_Bridge::is_core_active() ) {
			echo '<p class="notice notice-warning" style="padding:10px;">';
			esc_html_e(
				'The AI First SaaS Directory plugin must be active to manage community links.',
				'aifirstsaas-community'
			);
			echo '</p>';
			return;
		}

		$tool_id   = AIFirst_Community_Core_Bridge::get_tool_id( $post->ID );
		$links     = array();
		$platforms = AIFirst_Community_Platforms::get_phase1();

		if ( $tool_id ) {
			$links = AIFirst_Community_Query::get_links_for_tool( $tool_id, false );
		}

		wp_nonce_field( 'aifirst_community_save_links', 'aifirst_community_nonce' );
		?>
		<style>
			.aifirst-community-link-row {
				display: flex;
				gap: 8px;
				margin-bottom: 8px;
				align-items: center;
				flex-wrap: wrap;
			}
			.aifirst-community-link-row select { min-width: 130px; }
			.aifirst-community-link-row input[type="url"] { flex: 2; min-width: 200px; }
			.aifirst-community-link-row input[type="text"] { flex: 1; min-width: 120px; }
		</style>

		<div id="aifirst-community-links-container">
			<?php
			if ( ! empty( $links ) ) {
				foreach ( $links as $index => $link ) {
					self::render_link_row( (int) $index, $link, $platforms );
				}
			}
			?>
		</div>

		<p>
			<button type="button" id="aifirst-community-add-row" class="button">
				<?php esc_html_e( '+ Add link', 'aifirstsaas-community' ); ?>
			</button>
		</p>
		<p class="description">
			<?php esc_html_e( 'Maximum 10 links per tool. URLs must use https://.', 'aifirstsaas-community' ); ?>
		</p>
		<?php
	}

	private static function render_link_row( int $index, array $link, array $platforms ): void {
		$idx = (string) $index;
		?>
		<div class="aifirst-community-link-row" data-index="<?php echo esc_attr( $idx ); ?>">
			<select name="aifirst_community[<?php echo esc_attr( $idx ); ?>][platform]" required>
				<option value="">
					<?php esc_html_e( 'Select platform', 'aifirstsaas-community' ); ?>
				</option>
				<?php foreach ( $platforms as $slug => $platform ) : ?>
					<option
						value="<?php echo esc_attr( $slug ); ?>"
						<?php selected( $link['platform'] ?? '', $slug ); ?>
					>
						<?php echo esc_html( $platform['display_name'] ); ?>
					</option>
				<?php endforeach; ?>
			</select>

			<input type="url"
				name="aifirst_community[<?php echo esc_attr( $idx ); ?>][url]"
				value="<?php echo esc_attr( $link['url'] ?? '' ); ?>"
				placeholder="https://..."
				required maxlength="2048" />

			<input type="text"
				name="aifirst_community[<?php echo esc_attr( $idx ); ?>][label]"
				value="<?php echo esc_attr( $link['label'] ?? '' ); ?>"
				placeholder="<?php esc_attr_e( 'Label (optional)', 'aifirstsaas-community' ); ?>"
				maxlength="100" />

			<input type="text"
				name="aifirst_community[<?php echo esc_attr( $idx ); ?>][description]"
				value="<?php echo esc_attr( $link['description'] ?? '' ); ?>"
				placeholder="<?php esc_attr_e( 'Description (optional)', 'aifirstsaas-community' ); ?>"
				maxlength="255" />

			<button type="button" class="button aifirst-community-remove-row">
				<?php esc_html_e( 'Remove', 'aifirstsaas-community' ); ?>
			</button>
		</div>
		<?php
	}

	public function save_meta_box( int $post_id, \WP_Post $post ): void {
		if ( ! isset( $_POST['aifirst_community_nonce'] ) ) {
			return;
		}

		if ( ! wp_verify_nonce(
			sanitize_text_field( wp_unslash( $_POST['aifirst_community_nonce'] ) ),
			'aifirst_community_save_links'
		) ) {
			return;
		}

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}

		$tool_id = AIFirst_Community_Core_Bridge::get_tool_id( $post_id );
		if ( ! $tool_id ) {
			return;
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$submitted = isset( $_POST['aifirst_community'] )
			? wp_unslash( $_POST['aifirst_community'] )
			: array();

		if ( ! is_array( $submitted ) ) {
			$submitted = array();
		}

		$links = array();

		foreach ( $submitted as $entry ) {
			if ( ! is_array( $entry ) ) {
				continue;
			}

			$platform = sanitize_key( $entry['platform'] ?? '' );
			$url      = esc_url_raw( $entry['url'] ?? '', array( 'https' ) );

			if ( '' === $platform || '' === $url ) {
				continue;
			}

			if ( ! AIFirst_Community_Platforms::is_phase1_valid( $platform ) ) {
				continue;
			}

			if ( strlen( $url ) > 2048 ) {
				continue;
			}

			$label = sanitize_text_field( $entry['label'] ?? '' );
			if ( mb_strlen( $label ) > 100 ) {
				$label = mb_substr( $label, 0, 100 );
			}

			$description = sanitize_text_field( $entry['description'] ?? '' );
			if ( mb_strlen( $description ) > 255 ) {
				$description = mb_substr( $description, 0, 255 );
			}

			$links[] = array(
				'platform'    => $platform,
				'url'         => $url,
				'label'       => $label,
				'description' => $description,
			);
		}

		$links = array_slice( $links, 0, 10 );

		AIFirst_Community_Query::save_links_for_tool( $tool_id, $links );
	}

	/* ================================================================== */
	/* Enqueue                                                            */
	/* ================================================================== */

	public function enqueue_scripts( string $hook ): void {
		global $post;

		if ( in_array( $hook, array( 'post.php', 'post-new.php' ), true )
			&& $post
			&& 'aifirst_tool' === $post->post_type
		) {
			wp_enqueue_script(
				'aifirst-community-admin',
				AIFIRST_COMMUNITY_URL . 'assets/js/admin.js',
				array(),
				AIFIRST_COMMUNITY_VERSION,
				true
			);

			wp_localize_script(
				'aifirst-community-admin',
				'aifirstCommunity',
				array(
					'platforms' => AIFirst_Community_Platforms::get_phase1(),
					'maxLinks'  => 10,
					'i18n'      => array(
						'selectPlatform' => __( 'Select platform', 'aifirstsaas-community' ),
						'httpsRequired'  => __( 'All link URLs must use https://', 'aifirstsaas-community' ),
						'maxReached'     => __( 'Maximum 10 links per tool.', 'aifirstsaas-community' ),
						'remove'         => __( 'Remove', 'aifirstsaas-community' ),
					),
				)
			);
		}
	}
}


/* ====================================================================== */
/* WP_List_Table for All Links page                                       */
/* ====================================================================== */

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

class AIFirst_Community_Links_Table extends \WP_List_Table {

	public function __construct() {
		parent::__construct( array(
			'singular' => 'community-link',
			'plural'   => 'community-links',
			'ajax'     => false,
		) );
	}

	public function get_columns(): array {
		return array(
			'cb'            => '<input type="checkbox" />',
			'tool_name'     => __( 'Tool', 'aifirstsaas-community' ),
			'platform'      => __( 'Platform', 'aifirstsaas-community' ),
			'url'           => __( 'URL', 'aifirstsaas-community' ),
			'label'         => __( 'Label', 'aifirstsaas-community' ),
			'last_reviewed' => __( 'Last Reviewed', 'aifirstsaas-community' ),
		);
	}

	public function get_sortable_columns(): array {
		return array(
			'tool_name'     => array( 'tool_name', false ),
			'platform'      => array( 'platform', false ),
			'last_reviewed' => array( 'last_reviewed', true ),
		);
	}

	protected function column_cb( $item ): string {
		return sprintf(
			'<input type="checkbox" name="link_ids[]" value="%d" />',
			absint( $item['link_id'] )
		);
	}

	protected function column_tool_name( $item ): string {
		$name = esc_html( $item['tool_name'] ?? __( '(unknown tool)', 'aifirstsaas-community' ) );

		if ( ! empty( $item['tool_post_id'] ) ) {
			$edit_url = get_edit_post_link( (int) $item['tool_post_id'] );
			if ( $edit_url ) {
				$name = '<a href="' . esc_url( $edit_url ) . '">' . $name . '</a>';
			}
		}

		$actions = array();

		if ( ! empty( $item['tool_post_id'] ) ) {
			$edit_url = get_edit_post_link( (int) $item['tool_post_id'] );
			if ( $edit_url ) {
				$actions['edit'] = '<a href="' . esc_url( $edit_url ) . '#aifirst-community-links">'
					. esc_html__( 'Edit', 'aifirstsaas-community' ) . '</a>';
			}
		}

		$delete_url = wp_nonce_url(
			add_query_arg(
				array(
					'page'    => 'aifirst-community',
					'action'  => 'delete',
					'link_id' => $item['link_id'],
				),
				admin_url( 'admin.php' )
			),
			'aifirst_community_delete_' . $item['link_id']
		);
		$actions['delete'] = '<a href="' . esc_url( $delete_url ) . '" class="submitdelete" onclick="return confirm(\''
			. esc_js( __( 'Delete this link?', 'aifirstsaas-community' ) ) . '\')">'
			. esc_html__( 'Delete', 'aifirstsaas-community' ) . '</a>';

		return $name . $this->row_actions( $actions );
	}

	protected function column_platform( $item ): string {
		$platform = AIFirst_Community_Platforms::get( $item['platform'] );
		return $platform ? esc_html( $platform['display_name'] ) : esc_html( $item['platform'] );
	}

	protected function column_url( $item ): string {
		$url = esc_url( $item['url'] );
		$short = esc_html( wp_trim_words( $item['url'], 8, '...' ) );
		return '<a href="' . $url . '" target="_blank" rel="noopener">' . $short . '</a>';
	}

	protected function column_label( $item ): string {
		return esc_html( $item['label'] ?: '—' );
	}

	protected function column_last_reviewed( $item ): string {
		if ( empty( $item['last_reviewed'] ) || '0000-00-00' === $item['last_reviewed'] ) {
			return '<span style="color:#94a3b8;">' . esc_html__( 'Never', 'aifirstsaas-community' ) . '</span>';
		}
		return esc_html( date_i18n( get_option( 'date_format' ), strtotime( $item['last_reviewed'] ) ) );
	}

	protected function get_bulk_actions(): array {
		return array(
			'mark_reviewed' => __( 'Mark as reviewed', 'aifirstsaas-community' ),
			'deactivate'    => __( 'Deactivate', 'aifirstsaas-community' ),
			'bulk_delete'   => __( 'Delete', 'aifirstsaas-community' ),
		);
	}

	public function process_bulk_action(): void {
		$action = $this->current_action();
		if ( ! $action ) {
			return;
		}

		// Single delete action.
		if ( 'delete' === $action && ! empty( $_GET['link_id'] ) ) {
			$link_id = absint( $_GET['link_id'] );
			check_admin_referer( 'aifirst_community_delete_' . $link_id );

			if ( current_user_can( 'edit_posts' ) ) {
				AIFirst_Community_Query::delete_link( $link_id );
			}

			wp_safe_redirect( add_query_arg(
				array( 'page' => 'aifirst-community', 'bulk_msg' => __( 'Link deleted.', 'aifirstsaas-community' ) ),
				admin_url( 'admin.php' )
			) );
			exit;
		}

		// Bulk actions.
		if ( empty( $_POST['link_ids'] ) || ! is_array( $_POST['link_ids'] ) ) {
			return;
		}

		check_admin_referer( 'bulk-community-links' );

		if ( ! current_user_can( 'edit_posts' ) ) {
			return;
		}

		$ids = array_map( 'absint', $_POST['link_ids'] );
		$msg = '';

		switch ( $action ) {
			case 'mark_reviewed':
				$count = AIFirst_Community_Query::bulk_mark_reviewed( $ids );
				/* translators: %d: number of links updated */
				$msg = sprintf( _n( '%d link marked as reviewed.', '%d links marked as reviewed.', $count, 'aifirstsaas-community' ), $count );
				break;

			case 'deactivate':
				$count = AIFirst_Community_Query::bulk_deactivate( $ids );
				/* translators: %d: number of links deactivated */
				$msg = sprintf( _n( '%d link deactivated.', '%d links deactivated.', $count, 'aifirstsaas-community' ), $count );
				break;

			case 'bulk_delete':
				$count = AIFirst_Community_Query::bulk_delete( $ids );
				/* translators: %d: number of links deleted */
				$msg = sprintf( _n( '%d link deleted.', '%d links deleted.', $count, 'aifirstsaas-community' ), $count );
				break;
		}

		if ( $msg ) {
			wp_safe_redirect( add_query_arg(
				array( 'page' => 'aifirst-community', 'bulk_msg' => $msg ),
				admin_url( 'admin.php' )
			) );
			exit;
		}
	}

	protected function extra_tablenav( $which ): void {
		if ( 'top' !== $which ) {
			return;
		}

		$platforms = AIFirst_Community_Platforms::get_all();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$current_platform = sanitize_key( wp_unslash( $_GET['platform'] ?? '' ) );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$stale_before = sanitize_text_field( wp_unslash( $_GET['stale_before'] ?? '' ) );

		echo '<div class="alignleft actions">';

		echo '<select name="platform">';
		echo '<option value="">' . esc_html__( 'All platforms', 'aifirstsaas-community' ) . '</option>';
		foreach ( $platforms as $slug => $p ) {
			printf(
				'<option value="%s" %s>%s</option>',
				esc_attr( $slug ),
				selected( $current_platform, $slug, false ),
				esc_html( $p['display_name'] )
			);
		}
		echo '</select>';

		printf(
			'<input type="date" name="stale_before" value="%s" placeholder="%s" title="%s" style="vertical-align:middle;" />',
			esc_attr( $stale_before ),
			esc_attr__( 'Reviewed before', 'aifirstsaas-community' ),
			esc_attr__( 'Show links last reviewed before this date', 'aifirstsaas-community' )
		);

		submit_button( __( 'Filter', 'aifirstsaas-community' ), '', 'filter_action', false );

		echo '</div>';
	}

	public function prepare_items(): void {
		$per_page = 20;
		$paged    = $this->get_pagenum();

		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$args = array(
			'platform'     => sanitize_key( wp_unslash( $_GET['platform'] ?? '' ) ),
			'search'       => sanitize_text_field( wp_unslash( $_GET['s'] ?? '' ) ),
			'stale_before' => sanitize_text_field( wp_unslash( $_GET['stale_before'] ?? '' ) ),
			'orderby'      => sanitize_key( wp_unslash( $_GET['orderby'] ?? 'last_reviewed' ) ),
			'order'        => sanitize_key( wp_unslash( $_GET['order'] ?? 'DESC' ) ),
			'per_page'     => $per_page,
			'offset'       => ( $paged - 1 ) * $per_page,
		);
		// phpcs:enable

		$this->items = AIFirst_Community_Query::get_paginated_links( $args );
		$total       = AIFirst_Community_Query::count_filtered_links( $args );

		$this->set_pagination_args( array(
			'total_items' => $total,
			'per_page'    => $per_page,
			'total_pages' => (int) ceil( $total / $per_page ),
		) );

		$this->_column_headers = array(
			$this->get_columns(),
			array(),
			$this->get_sortable_columns(),
		);
	}
}
