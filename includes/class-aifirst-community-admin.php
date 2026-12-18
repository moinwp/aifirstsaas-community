<?php
/**
 * Admin functionality: meta box on aifirst_tool CPT edit screen.
 *
 * Session 2 will add the top-level "Community" admin menu with
 * All Links, Settings, and Bulk Import sub-pages.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AIFirst_Community_Admin {

	public function __construct() {
		add_action( 'add_meta_boxes', array( $this, 'register_meta_box' ) );
		add_action( 'save_post_aifirst_tool', array( $this, 'save_meta_box' ), 20, 2 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_scripts' ) );
	}

	/**
	 * Register the Community Discussion Links meta box.
	 */
	public function register_meta_box(): void {
		add_meta_box(
			'aifirst-community-links',
			__( 'Community Discussion Links', 'aifirstsaas-community' ),
			array( $this, 'render_meta_box' ),
			'aifirst_tool',
			'normal',
			'default'
		);
	}

	/**
	 * Render the meta box content.
	 */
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
		$platforms = AIFirst_Community_Platforms::get_all();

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
			.aifirst-community-link-row select {
				min-width: 130px;
			}
			.aifirst-community-link-row input[type="url"] {
				flex: 2;
				min-width: 200px;
			}
			.aifirst-community-link-row input[type="text"] {
				flex: 1;
				min-width: 120px;
			}
			#aifirst-community-links-container:empty + p .button {
				margin-top: 4px;
			}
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

	/**
	 * Render a single link row inside the meta box.
	 */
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

			<input
				type="url"
				name="aifirst_community[<?php echo esc_attr( $idx ); ?>][url]"
				value="<?php echo esc_attr( $link['url'] ?? '' ); ?>"
				placeholder="https://..."
				required
				maxlength="2048"
			/>

			<input
				type="text"
				name="aifirst_community[<?php echo esc_attr( $idx ); ?>][label]"
				value="<?php echo esc_attr( $link['label'] ?? '' ); ?>"
				placeholder="<?php esc_attr_e( 'Label (optional)', 'aifirstsaas-community' ); ?>"
				maxlength="100"
			/>

			<input
				type="text"
				name="aifirst_community[<?php echo esc_attr( $idx ); ?>][description]"
				value="<?php echo esc_attr( $link['description'] ?? '' ); ?>"
				placeholder="<?php esc_attr_e( 'Description (optional)', 'aifirstsaas-community' ); ?>"
				maxlength="255"
			/>

			<button type="button" class="button aifirst-community-remove-row">
				<?php esc_html_e( 'Remove', 'aifirstsaas-community' ); ?>
			</button>
		</div>
		<?php
	}

	/**
	 * Save community links when the tool post is saved.
	 *
	 * Runs at priority 20 so the core plugin has already populated
	 * wp_aifirst_tool_meta at its default priority.
	 */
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

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each field sanitised individually below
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

			if ( ! AIFirst_Community_Platforms::is_valid( $platform ) ) {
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

	/**
	 * Enqueue admin JS on the aifirst_tool edit screen.
	 */
	public function enqueue_scripts( string $hook ): void {
		global $post;

		if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
			return;
		}

		if ( ! $post || 'aifirst_tool' !== $post->post_type ) {
			return;
		}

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
				'platforms' => AIFirst_Community_Platforms::get_all(),
				'maxLinks'  => 10,
				'i18n'      => array(
					'selectPlatform' => __( 'Select platform', 'aifirstsaas-community' ),
					'httpsRequired'  => __( 'All community link URLs must use https://', 'aifirstsaas-community' ),
					'maxReached'     => __( 'Maximum 10 links per tool.', 'aifirstsaas-community' ),
					'remove'         => __( 'Remove', 'aifirstsaas-community' ),
				),
			)
		);
	}
}
