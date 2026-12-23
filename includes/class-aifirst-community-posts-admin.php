<?php
/**
 * Admin: Social Posts list page, Add Social Post page, Edit Social Post page.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AIFirst_Community_Posts_Admin {

	public function __construct() {
		add_action( 'admin_menu', array( $this, 'register_menus' ) );
		add_action( 'admin_init', array( $this, 'handle_edit_save' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_styles' ) );
	}

	public function enqueue_admin_styles( string $hook ): void {
		if ( false === strpos( $hook, 'aifirst-community' ) ) {
			return;
		}
		wp_enqueue_style(
			'aifirst-community-public',
			AIFIRST_COMMUNITY_URL . 'assets/css/public.css',
			array(),
			AIFIRST_COMMUNITY_VERSION
		);
	}

	public function register_menus(): void {
		add_submenu_page(
			'aifirst-community',
			__( 'Social Posts', 'aifirstsaas-community' ),
			__( 'Social Posts', 'aifirstsaas-community' ),
			'edit_posts',
			'aifirst-community-posts',
			array( $this, 'render_posts_page' )
		);

		add_submenu_page(
			'aifirst-community',
			__( 'Add Social Post', 'aifirstsaas-community' ),
			__( 'Add Social Post', 'aifirstsaas-community' ),
			'edit_posts',
			'aifirst-community-add-post',
			array( $this, 'render_add_post_page' )
		);
	}

	/* ================================================================== */
	/* Router: list vs edit                                               */
	/* ================================================================== */

	public function render_posts_page(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$action = sanitize_key( wp_unslash( $_GET['action'] ?? '' ) );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$post_id = absint( $_GET['post_id'] ?? 0 );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$view = sanitize_key( wp_unslash( $_GET['view'] ?? '' ) );

		if ( 'edit' === $action && $post_id ) {
			$this->render_edit_page( $post_id );
			return;
		}

		if ( 'preview' === $view ) {
			$this->render_preview_page( $post_id );
			return;
		}

		$this->render_list_page();
	}

	/* ================================================================== */
	/* Social Posts list page                                             */
	/* ================================================================== */

	private function render_list_page(): void {
		if ( ! class_exists( 'WP_List_Table' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
		}

		$table = new AIFirst_Community_Posts_Table();
		$table->process_bulk_action();
		$table->prepare_items();

		$notice = get_transient( 'aifirst_community_quickadd_notice' );
		if ( $notice ) {
			delete_transient( 'aifirst_community_quickadd_notice' );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$bulk_msg = sanitize_text_field( wp_unslash( $_GET['bulk_msg'] ?? '' ) );

		$preview_url = add_query_arg( array( 'page' => 'aifirst-community-posts', 'view' => 'preview' ), admin_url( 'admin.php' ) );

		echo '<div class="wrap">';
		printf(
			'<h1>%s <a href="%s" class="page-title-action">%s</a></h1>',
			esc_html__( 'Social Posts', 'aifirstsaas-community' ),
			esc_url( $preview_url ),
			esc_html__( 'Card Preview', 'aifirstsaas-community' )
		);

		if ( $notice ) {
			printf(
				'<div class="notice notice-%s is-dismissible"><p>%s',
				esc_attr( $notice['type'] ),
				esc_html( $notice['message'] )
			);
			if ( ! empty( $notice['post_id'] ) ) {
				$edit_url = add_query_arg(
					array( 'page' => 'aifirst-community-posts', 'action' => 'edit', 'post_id' => $notice['post_id'] ),
					admin_url( 'admin.php' )
				);
				printf( ' <a href="%s">%s</a>', esc_url( $edit_url ), esc_html__( 'Edit', 'aifirstsaas-community' ) );
			}
			echo '</p>';
			if ( 'success' === $notice['type'] && ! empty( $notice['post_id'] ) ) {
				$post = AIFirst_Community_Posts_Query::get_by_id( (int) $notice['post_id'] );
				if ( $post ) {
					$heading_level = 'h4';
					$card_context  = 'admin_preview';
					echo '<div style="max-width:400px;margin:12px 0;">';
					include AIFIRST_COMMUNITY_PATH . 'templates/partials/social-card.php';
					echo '</div>';
				}
			}
			echo '</div>';
		}
		if ( $bulk_msg ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $bulk_msg ) . '</p></div>';
		}

		// Quick Add bar.
		echo '<div class="aifirst-quick-add-bar" style="margin:16px 0;padding:16px;background:#fff;border:1px solid #c3c4c7;border-radius:4px;">';
		echo '<form method="post" style="display:flex;gap:8px;align-items:center;">';
		wp_nonce_field( 'aifirst_community_quick_add', 'aifirst_community_quickadd_nonce' );
		printf(
			'<input type="url" name="quick_add_url" placeholder="%s" style="flex:1;min-width:300px;" class="regular-text" />',
			esc_attr__( 'Paste any post URL (X, Reddit, YouTube, HN, Bluesky, Dev.to, LinkedIn...)', 'aifirstsaas-community' )
		);
		submit_button( __( 'Add', 'aifirstsaas-community' ), 'primary', 'submit', false );
		echo '</form>';
		echo '</div>';

		// Status tabs.
		$this->render_status_tabs();

		echo '<form method="get">';
		echo '<input type="hidden" name="page" value="aifirst-community-posts" />';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$current_status = sanitize_key( wp_unslash( $_GET['status'] ?? '' ) );
		if ( $current_status ) {
			echo '<input type="hidden" name="status" value="' . esc_attr( $current_status ) . '" />';
		}
		$table->search_box( __( 'Search posts', 'aifirstsaas-community' ), 'post-search' );
		$table->display();
		echo '</form>';
		echo '</div>';
	}

	private function render_status_tabs(): void {
		$statuses = array(
			''             => __( 'All', 'aifirstsaas-community' ),
			'published'    => __( 'Published', 'aifirstsaas-community' ),
			'pending'      => __( 'Pending', 'aifirstsaas-community' ),
			'needs_detail' => __( 'Needs details', 'aifirstsaas-community' ),
			'rejected'     => __( 'Rejected', 'aifirstsaas-community' ),
			'hidden'       => __( 'Hidden', 'aifirstsaas-community' ),
			'duplicate'    => __( 'Duplicate', 'aifirstsaas-community' ),
		);

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$current = sanitize_key( wp_unslash( $_GET['status'] ?? '' ) );

		echo '<ul class="subsubsub">';
		$items = array();
		foreach ( $statuses as $key => $label ) {
			if ( '' === $key ) {
				$count = AIFirst_Community_Posts_Query::count_all();
			} elseif ( 'needs_detail' === $key ) {
				$count = AIFirst_Community_Posts_Query::count_needs_detail();
			} else {
				$count = AIFirst_Community_Posts_Query::count_by_status( $key );
			}

			$url   = add_query_arg( array( 'page' => 'aifirst-community-posts', 'status' => $key ), admin_url( 'admin.php' ) );
			$class = $current === $key ? ' class="current"' : '';

			$items[] = sprintf(
				'<li><a href="%s"%s>%s <span class="count">(%d)</span></a></li>',
				esc_url( $url ),
				$class,
				esc_html( $label ),
				$count
			);
		}
		echo implode( ' | ', $items );
		echo '</ul>';
		echo '<br class="clear" />';
	}

	/* ================================================================== */
	/* Card Preview page                                                  */
	/* ================================================================== */

	private function render_preview_page( int $single_post_id = 0 ): void {
		$list_url = add_query_arg( 'page', 'aifirst-community-posts', admin_url( 'admin.php' ) );

		echo '<div class="wrap">';
		printf(
			'<h1>%s <a href="%s" class="page-title-action">%s</a></h1>',
			esc_html__( 'Card Preview', 'aifirstsaas-community' ),
			esc_url( $list_url ),
			esc_html__( 'Back to list', 'aifirstsaas-community' )
		);

		if ( $single_post_id ) {
			$post = AIFirst_Community_Posts_Query::get_by_id( $single_post_id );
			if ( ! $post ) {
				echo '<div class="notice notice-error"><p>' . esc_html__( 'Post not found.', 'aifirstsaas-community' ) . '</p></div>';
				echo '</div>';
				return;
			}
			$heading_level = 'h3';
			$card_context  = 'admin_preview';
			echo '<div style="max-width:400px;margin:20px 0;">';
			include AIFIRST_COMMUNITY_PATH . 'templates/partials/social-card.php';
			echo '</div>';
			echo '</div>';
			return;
		}

		$posts = AIFirst_Community_Posts_Query::get_paginated( array(
			'status'   => 'published',
			'orderby'  => 'posted_at',
			'order'    => 'DESC',
			'per_page' => 12,
			'offset'   => 0,
		) );

		if ( empty( $posts ) ) {
			echo '<p>' . esc_html__( 'No published posts yet.', 'aifirstsaas-community' ) . '</p>';
			echo '</div>';
			return;
		}

		echo '<div class="aifirst-social-card-grid" style="margin-top:20px;">';
		$heading_level = 'h3';
		$card_context  = 'admin_preview';
		foreach ( $posts as $post ) {
			include AIFIRST_COMMUNITY_PATH . 'templates/partials/social-card.php';
		}
		echo '</div>';
		echo '</div>';
	}

	/* ================================================================== */
	/* Edit Social Post page                                              */
	/* ================================================================== */

	private function render_edit_page( int $post_id ): void {
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( esc_html__( 'You do not have permission to edit posts.', 'aifirstsaas-community' ) );
		}

		$post = AIFirst_Community_Posts_Query::get_by_id( $post_id );
		if ( ! $post ) {
			echo '<div class="wrap"><div class="notice notice-error"><p>' . esc_html__( 'Post not found.', 'aifirstsaas-community' ) . '</p></div></div>';
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$saved = isset( $_GET['saved'] );

		$tools    = AIFirst_Community_Matchers::get_post_tools( $post_id );
		$features = AIFirst_Community_Matchers::get_post_features( $post_id );

		$platforms = AIFirst_Community_Posts_Query::get_all_platforms();
		$back_url  = add_query_arg( 'page', 'aifirst-community-posts', admin_url( 'admin.php' ) );

		echo '<div class="wrap">';
		printf(
			'<h1>%s <a href="%s" class="page-title-action">%s</a></h1>',
			esc_html__( 'Edit Social Post', 'aifirstsaas-community' ),
			esc_url( $back_url ),
			esc_html__( 'Back to list', 'aifirstsaas-community' )
		);

		if ( $saved ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Post updated.', 'aifirstsaas-community' ) . '</p></div>';
		}

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'aifirst_community_edit_post_' . $post_id, 'aifirst_community_edit_nonce' );
		echo '<input type="hidden" name="action" value="aifirst_community_save_post" />';
		echo '<input type="hidden" name="post_id" value="' . esc_attr( $post_id ) . '" />';

		echo '<table class="form-table" role="presentation">';

		// URL (read-only).
		printf(
			'<tr><th>%s</th><td><a href="%s" target="_blank" rel="noopener">%s</a></td></tr>',
			esc_html__( 'URL', 'aifirstsaas-community' ),
			esc_url( $post['post_url'] ),
			esc_html( $post['post_url'] )
		);

		// Platform.
		echo '<tr><th><label for="platform">' . esc_html__( 'Platform', 'aifirstsaas-community' ) . '</label></th><td>';
		echo '<select id="platform" name="platform">';
		foreach ( $platforms as $slug => $p ) {
			printf( '<option value="%s" %s>%s</option>', esc_attr( $slug ), selected( $post['platform'], $slug, false ), esc_html( $p['name'] ) );
		}
		echo '</select></td></tr>';

		// Status.
		echo '<tr><th><label for="status">' . esc_html__( 'Status', 'aifirstsaas-community' ) . '</label></th><td>';
		echo '<select id="status" name="status">';
		$all_statuses = array( 'published', 'pending', 'rejected', 'hidden', 'duplicate' );
		foreach ( $all_statuses as $s ) {
			printf( '<option value="%s" %s>%s</option>', esc_attr( $s ), selected( $post['status'], $s, false ), esc_html( ucfirst( $s ) ) );
		}
		echo '</select></td></tr>';

		// Title.
		printf(
			'<tr><th><label for="title">%s</label></th><td><input type="text" id="title" name="title" class="large-text" value="%s" /></td></tr>',
			esc_html__( 'Title', 'aifirstsaas-community' ),
			esc_attr( $post['title'] )
		);

		// Snippet.
		printf(
			'<tr><th><label for="snippet">%s</label></th><td><textarea id="snippet" name="snippet" rows="3" class="large-text">%s</textarea></td></tr>',
			esc_html__( 'Snippet', 'aifirstsaas-community' ),
			esc_textarea( $post['snippet'] )
		);

		// Author name.
		printf(
			'<tr><th><label for="author_name">%s</label></th><td><input type="text" id="author_name" name="author_name" class="regular-text" value="%s" /></td></tr>',
			esc_html__( 'Author name', 'aifirstsaas-community' ),
			esc_attr( $post['author_name'] )
		);

		// Author handle.
		printf(
			'<tr><th><label for="author_handle">%s</label></th><td><input type="text" id="author_handle" name="author_handle" class="regular-text" value="%s" /></td></tr>',
			esc_html__( 'Author handle', 'aifirstsaas-community' ),
			esc_attr( $post['author_handle'] )
		);

		// Author URL.
		printf(
			'<tr><th><label for="author_url">%s</label></th><td><input type="url" id="author_url" name="author_url" class="large-text" value="%s" /></td></tr>',
			esc_html__( 'Author URL', 'aifirstsaas-community' ),
			esc_attr( $post['author_url'] )
		);

		// Author tier.
		echo '<tr><th><label for="author_tier">' . esc_html__( 'Author tier', 'aifirstsaas-community' ) . '</label></th><td>';
		echo '<select id="author_tier" name="author_tier">';
		foreach ( array( 'A', 'B', 'C' ) as $t ) {
			printf( '<option value="%s" %s>%s</option>', esc_attr( $t ), selected( $post['author_tier'], $t, false ), esc_html( $t ) );
		}
		echo '</select></td></tr>';

		// Author kind.
		echo '<tr><th><label for="author_kind">' . esc_html__( 'Author kind', 'aifirstsaas-community' ) . '</label></th><td>';
		echo '<select id="author_kind" name="author_kind">';
		foreach ( array( 'person', 'company', 'media' ) as $k ) {
			printf( '<option value="%s" %s>%s</option>', esc_attr( $k ), selected( $post['author_kind'] ?? 'person', $k, false ), esc_html( ucfirst( $k ) ) );
		}
		echo '</select></td></tr>';

		// Pinned.
		printf(
			'<tr><th>%s</th><td><label><input type="checkbox" name="is_pinned" value="1" %s /> %s</label></td></tr>',
			esc_html__( 'Pinned', 'aifirstsaas-community' ),
			checked( (int) $post['is_pinned'], 1, false ),
			esc_html__( 'Pin this post to the top of the feed', 'aifirstsaas-community' )
		);

		// Posted at.
		$posted_local = $post['posted_at'] && ! str_starts_with( $post['posted_at'], '0000' )
			? date_i18n( 'Y-m-d\TH:i', strtotime( $post['posted_at'] ) )
			: '';
		printf(
			'<tr><th><label for="posted_at">%s</label></th><td><input type="datetime-local" id="posted_at" name="posted_at" value="%s" /></td></tr>',
			esc_html__( 'Posted at', 'aifirstsaas-community' ),
			esc_attr( $posted_local )
		);

		// Tools (read-only display, managed by matchers).
		echo '<tr><th>' . esc_html__( 'Matched tools', 'aifirstsaas-community' ) . '</th><td>';
		echo $tools ? esc_html( implode( ', ', $tools ) ) : '<span style="color:#94a3b8;">' . esc_html__( 'None', 'aifirstsaas-community' ) . '</span>';
		echo '<p class="description">' . esc_html__( 'Auto-matched from title + snippet. Re-runs on save.', 'aifirstsaas-community' ) . '</p>';
		echo '</td></tr>';

		// Features (read-only display, managed by matchers).
		echo '<tr><th>' . esc_html__( 'AI features', 'aifirstsaas-community' ) . '</th><td>';
		echo $features ? esc_html( implode( ', ', $features ) ) : '<span style="color:#94a3b8;">' . esc_html__( 'None', 'aifirstsaas-community' ) . '</span>';
		echo '<p class="description">' . esc_html__( 'Auto-tagged from keyword map. Re-runs on save.', 'aifirstsaas-community' ) . '</p>';
		echo '</td></tr>';

		// Source type + UID (read-only).
		printf(
			'<tr><th>%s</th><td><code>%s</code> &middot; UID: <code>%s</code></td></tr>',
			esc_html__( 'Source', 'aifirstsaas-community' ),
			esc_html( $post['source_type'] ),
			esc_html( $post['uid'] )
		);

		echo '</table>';
		submit_button( __( 'Save changes', 'aifirstsaas-community' ) );
		echo '</form>';
		echo '</div>';
	}

	/* ================================================================== */
	/* Handle edit form save (admin-post.php action)                      */
	/* ================================================================== */

	public function handle_edit_save(): void {
		if ( ! isset( $_POST['action'] ) || 'aifirst_community_save_post' !== $_POST['action'] ) {
			return;
		}

		$post_id = absint( $_POST['post_id'] ?? 0 );
		if ( ! $post_id ) {
			return;
		}

		if ( ! isset( $_POST['aifirst_community_edit_nonce'] )
			|| ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['aifirst_community_edit_nonce'] ) ), 'aifirst_community_edit_post_' . $post_id )
		) {
			wp_die( esc_html__( 'Security check failed.', 'aifirstsaas-community' ) );
		}

		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( esc_html__( 'You do not have permission.', 'aifirstsaas-community' ) );
		}

		$existing = AIFirst_Community_Posts_Query::get_by_id( $post_id );
		if ( ! $existing ) {
			wp_die( esc_html__( 'Post not found.', 'aifirstsaas-community' ) );
		}

		$title   = sanitize_text_field( wp_unslash( $_POST['title'] ?? '' ) );
		$snippet = sanitize_textarea_field( wp_unslash( $_POST['snippet'] ?? '' ) );
		if ( mb_strlen( $snippet ) > 200 ) {
			$snippet = mb_substr( $snippet, 0, 197 ) . '...';
		}

		$posted_at_input = sanitize_text_field( wp_unslash( $_POST['posted_at'] ?? '' ) );
		$posted_at = $posted_at_input
			? gmdate( 'Y-m-d H:i:s', strtotime( $posted_at_input ) )
			: $existing['posted_at'];

		$data = array(
			'platform'      => sanitize_key( wp_unslash( $_POST['platform'] ?? $existing['platform'] ) ),
			'status'        => sanitize_key( wp_unslash( $_POST['status'] ?? $existing['status'] ) ),
			'title'         => $title,
			'snippet'       => $snippet,
			'author_name'   => sanitize_text_field( wp_unslash( $_POST['author_name'] ?? '' ) ),
			'author_handle' => sanitize_text_field( wp_unslash( $_POST['author_handle'] ?? '' ) ),
			'author_url'    => esc_url_raw( wp_unslash( $_POST['author_url'] ?? '' ) ),
			'author_tier'   => sanitize_key( wp_unslash( $_POST['author_tier'] ?? 'B' ) ),
			'author_kind'   => sanitize_key( wp_unslash( $_POST['author_kind'] ?? 'person' ) ),
			'is_pinned'     => isset( $_POST['is_pinned'] ) ? 1 : 0,
			'posted_at'     => $posted_at,
		);

		AIFirst_Community_Posts_Query::update( $post_id, $data );

		// Re-run matchers on updated content.
		AIFirst_Community_Matchers::match_all( $post_id, $title, $snippet );

		wp_safe_redirect( add_query_arg(
			array( 'page' => 'aifirst-community-posts', 'action' => 'edit', 'post_id' => $post_id, 'saved' => 1 ),
			admin_url( 'admin.php' )
		) );
		exit;
	}

	/* ================================================================== */
	/* Add Social Post page                                               */
	/* ================================================================== */

	public function render_add_post_page(): void {
		$notice = get_transient( 'aifirst_community_quickadd_notice' );
		if ( $notice ) {
			delete_transient( 'aifirst_community_quickadd_notice' );
		}

		echo '<div class="wrap">';
		echo '<h1>' . esc_html__( 'Add Social Post', 'aifirstsaas-community' ) . '</h1>';

		if ( $notice ) {
			printf(
				'<div class="notice notice-%s is-dismissible"><p>%s',
				esc_attr( $notice['type'] ),
				esc_html( $notice['message'] )
			);
			if ( ! empty( $notice['post_id'] ) ) {
				$edit_url = add_query_arg(
					array( 'page' => 'aifirst-community-posts', 'action' => 'edit', 'post_id' => $notice['post_id'] ),
					admin_url( 'admin.php' )
				);
				printf( ' <a href="%s">%s</a>', esc_url( $edit_url ), esc_html__( 'Edit', 'aifirstsaas-community' ) );
			}
			echo '</p>';
			if ( 'success' === $notice['type'] && ! empty( $notice['post_id'] ) ) {
				$post = AIFirst_Community_Posts_Query::get_by_id( (int) $notice['post_id'] );
				if ( $post ) {
					$heading_level = 'h4';
					$card_context  = 'admin_preview';
					echo '<div style="max-width:400px;margin:12px 0;">';
					include AIFIRST_COMMUNITY_PATH . 'templates/partials/social-card.php';
					echo '</div>';
				}
			}
			echo '</div>';
		}

		echo '<div class="card" style="max-width:720px;padding:20px;">';
		echo '<p>' . esc_html__( 'Paste the URL of any social post and it will be added with details filled in automatically.', 'aifirstsaas-community' ) . '</p>';
		echo '<form method="post">';
		wp_nonce_field( 'aifirst_community_quick_add', 'aifirst_community_quickadd_nonce' );
		echo '<table class="form-table" role="presentation">';
		echo '<tr><th scope="row"><label for="quick_add_url">' . esc_html__( 'Post URL', 'aifirstsaas-community' ) . '</label></th>';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$prefill = sanitize_text_field( wp_unslash( $_GET['url'] ?? '' ) );
		printf(
			'<td><input type="url" id="quick_add_url" name="quick_add_url" class="large-text" value="%s" placeholder="%s" required /></td></tr>',
			esc_attr( $prefill ),
			esc_attr__( 'https://...', 'aifirstsaas-community' )
		);
		echo '</table>';
		submit_button( __( 'Add Post', 'aifirstsaas-community' ) );
		echo '</form>';
		echo '</div>';
		echo '</div>';
	}
}


/* ====================================================================== */
/* WP_List_Table for Social Posts                                         */
/* ====================================================================== */

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

class AIFirst_Community_Posts_Table extends \WP_List_Table {

	public function __construct() {
		parent::__construct( array(
			'singular' => 'social-post',
			'plural'   => 'social-posts',
			'ajax'     => false,
		) );
	}

	public function get_columns(): array {
		return array(
			'cb'          => '<input type="checkbox" />',
			'title'       => __( 'Title', 'aifirstsaas-community' ),
			'platform'    => __( 'Platform', 'aifirstsaas-community' ),
			'author_info' => __( 'Author', 'aifirstsaas-community' ),
			'posted_at'   => __( 'Posted', 'aifirstsaas-community' ),
			'tools'       => __( 'Tools', 'aifirstsaas-community' ),
			'features'    => __( 'AI Features', 'aifirstsaas-community' ),
			'engagement'  => __( 'Engagement', 'aifirstsaas-community' ),
			'source_type' => __( 'Source', 'aifirstsaas-community' ),
		);
	}

	public function get_sortable_columns(): array {
		return array(
			'posted_at'  => array( 'posted_at', true ),
			'platform'   => array( 'platform', false ),
			'title'      => array( 'title', false ),
		);
	}

	protected function column_cb( $item ): string {
		return sprintf( '<input type="checkbox" name="post_ids[]" value="%d" />', absint( $item['post_id'] ) );
	}

	protected function column_title( $item ): string {
		$title = esc_html( $item['title'] ?: __( '(no title)', 'aifirstsaas-community' ) );
		$link  = '<a href="' . esc_url( $item['post_url'] ) . '" target="_blank" rel="noopener">' . $title . '</a>';

		if ( (int) $item['is_pinned'] ) {
			$link .= ' <span class="dashicons dashicons-admin-post" title="' . esc_attr__( 'Pinned', 'aifirstsaas-community' ) . '" style="font-size:14px;color:#d97706;"></span>';
		}

		$status_label = '';
		if ( 'pending' === $item['status'] ) {
			$status_label = ' — <span style="color:#d97706;">' . esc_html__( 'Pending', 'aifirstsaas-community' ) . '</span>';
		} elseif ( 'rejected' === $item['status'] ) {
			$status_label = ' — <span style="color:#ef4444;">' . esc_html__( 'Rejected', 'aifirstsaas-community' ) . '</span>';
		} elseif ( 'hidden' === $item['status'] ) {
			$status_label = ' — <span style="color:#94a3b8;">' . esc_html__( 'Hidden', 'aifirstsaas-community' ) . '</span>';
		} elseif ( 'duplicate' === $item['status'] ) {
			$status_label = ' — <span style="color:#94a3b8;">' . esc_html__( 'Duplicate', 'aifirstsaas-community' ) . '</span>';
		}

		$actions = array();

		// Edit link.
		$edit_url = add_query_arg(
			array( 'page' => 'aifirst-community-posts', 'action' => 'edit', 'post_id' => $item['post_id'] ),
			admin_url( 'admin.php' )
		);
		$actions['edit'] = '<a href="' . esc_url( $edit_url ) . '">' . esc_html__( 'Edit', 'aifirstsaas-community' ) . '</a>';

		// Preview link.
		$preview_url = add_query_arg(
			array( 'page' => 'aifirst-community-posts', 'view' => 'preview', 'post_id' => $item['post_id'] ),
			admin_url( 'admin.php' )
		);
		$actions['preview'] = '<a href="' . esc_url( $preview_url ) . '">' . esc_html__( 'Preview', 'aifirstsaas-community' ) . '</a>';

		// Delete link.
		$delete_url = wp_nonce_url(
			add_query_arg(
				array( 'page' => 'aifirst-community-posts', 'action' => 'delete_post', 'post_id' => $item['post_id'] ),
				admin_url( 'admin.php' )
			),
			'aifirst_community_delete_post_' . $item['post_id']
		);
		$actions['delete'] = '<a href="' . esc_url( $delete_url ) . '" class="submitdelete" onclick="return confirm(\''
			. esc_js( __( 'Delete this post?', 'aifirstsaas-community' ) ) . '\')">'
			. esc_html__( 'Delete', 'aifirstsaas-community' ) . '</a>';

		if ( 'published' !== $item['status'] ) {
			$approve_url = wp_nonce_url(
				add_query_arg(
					array( 'page' => 'aifirst-community-posts', 'action' => 'approve_post', 'post_id' => $item['post_id'] ),
					admin_url( 'admin.php' )
				),
				'aifirst_community_approve_post_' . $item['post_id']
			);
			$actions['approve'] = '<a href="' . esc_url( $approve_url ) . '">' . esc_html__( 'Approve', 'aifirstsaas-community' ) . '</a>';
		}

		if ( 'hidden' !== $item['status'] ) {
			$hide_url = wp_nonce_url(
				add_query_arg(
					array( 'page' => 'aifirst-community-posts', 'action' => 'hide_post', 'post_id' => $item['post_id'] ),
					admin_url( 'admin.php' )
				),
				'aifirst_community_hide_post_' . $item['post_id']
			);
			$actions['hide'] = '<a href="' . esc_url( $hide_url ) . '">' . esc_html__( 'Hide', 'aifirstsaas-community' ) . '</a>';
		}

		return $link . $status_label . $this->row_actions( $actions );
	}

	protected function column_platform( $item ): string {
		return esc_html( AIFirst_Community_Posts_Query::get_platform_name( $item['platform'], $item['site_name'] ?? null ) );
	}

	protected function column_author_info( $item ): string {
		$name   = esc_html( $item['author_name'] ?: '—' );
		$handle = esc_html( $item['author_handle'] );
		$tier   = esc_html( $item['author_tier'] );
		$kind   = esc_html( $item['author_kind'] ?? 'person' );

		$out = $name;
		if ( $handle ) {
			$out .= ' <span style="color:#94a3b8;">' . $handle . '</span>';
		}
		$out .= ' <span class="aifirst-tier-badge aifirst-tier-' . esc_attr( strtolower( $tier ) ) . '">' . $tier . '</span>';
		$out .= ' <small style="color:#94a3b8;">(' . $kind . ')</small>';
		return $out;
	}

	protected function column_posted_at( $item ): string {
		if ( empty( $item['posted_at'] ) || str_starts_with( $item['posted_at'], '0000' ) ) {
			return '<span style="color:#94a3b8;">—</span>';
		}
		return esc_html( date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $item['posted_at'] ) ) );
	}

	protected function column_tools( $item ): string {
		$tools = AIFirst_Community_Matchers::get_post_tools( (int) $item['post_id'] );
		if ( ! $tools ) {
			return '<span style="color:#94a3b8;">—</span>';
		}
		return esc_html( implode( ', ', array_slice( $tools, 0, 3 ) ) )
			. ( count( $tools ) > 3 ? ' <small>(+' . ( count( $tools ) - 3 ) . ')</small>' : '' );
	}

	protected function column_features( $item ): string {
		$features = AIFirst_Community_Matchers::get_post_features( (int) $item['post_id'] );
		if ( ! $features ) {
			return '<span style="color:#94a3b8;">—</span>';
		}
		return esc_html( implode( ', ', $features ) );
	}

	protected function column_engagement( $item ): string {
		$parts = array();
		if ( null !== $item['eng_primary'] ) {
			$parts[] = number_format_i18n( (int) $item['eng_primary'] );
		}
		if ( null !== $item['eng_comments'] ) {
			/* translators: %s: comment count */
			$parts[] = sprintf( __( '%s comments', 'aifirstsaas-community' ), number_format_i18n( (int) $item['eng_comments'] ) );
		}
		return $parts ? esc_html( implode( ' / ', $parts ) ) : '<span style="color:#94a3b8;">—</span>';
	}

	protected function column_source_type( $item ): string {
		return 'manual' === $item['source_type']
			? esc_html__( 'Manual', 'aifirstsaas-community' )
			: esc_html__( 'Collector', 'aifirstsaas-community' );
	}

	protected function get_bulk_actions(): array {
		return array(
			'bulk_approve' => __( 'Approve', 'aifirstsaas-community' ),
			'bulk_reject'  => __( 'Reject', 'aifirstsaas-community' ),
			'bulk_hide'    => __( 'Hide', 'aifirstsaas-community' ),
			'bulk_pin'     => __( 'Pin', 'aifirstsaas-community' ),
			'bulk_unpin'   => __( 'Unpin', 'aifirstsaas-community' ),
			'bulk_delete'  => __( 'Delete', 'aifirstsaas-community' ),
		);
	}

	public function process_bulk_action(): void {
		$action = $this->current_action();
		if ( ! $action ) {
			return;
		}

		$redirect_args = array( 'page' => 'aifirst-community-posts' );

		// Single row actions.
		if ( in_array( $action, array( 'delete_post', 'approve_post', 'hide_post' ), true ) && ! empty( $_GET['post_id'] ) ) {
			$post_id = absint( $_GET['post_id'] );
			check_admin_referer( 'aifirst_community_' . $action . '_' . $post_id );

			if ( ! current_user_can( 'edit_posts' ) ) {
				return;
			}

			switch ( $action ) {
				case 'delete_post':
					AIFirst_Community_Posts_Query::delete( $post_id );
					$redirect_args['bulk_msg'] = __( 'Post deleted.', 'aifirstsaas-community' );
					break;
				case 'approve_post':
					AIFirst_Community_Posts_Query::update( $post_id, array( 'status' => 'published' ) );
					$redirect_args['bulk_msg'] = __( 'Post approved.', 'aifirstsaas-community' );
					break;
				case 'hide_post':
					AIFirst_Community_Posts_Query::update( $post_id, array( 'status' => 'hidden' ) );
					$redirect_args['bulk_msg'] = __( 'Post hidden.', 'aifirstsaas-community' );
					break;
			}

			AIFirst_Community_Feed_Query::clear_cache();
			wp_safe_redirect( add_query_arg( $redirect_args, admin_url( 'admin.php' ) ) );
			exit;
		}

		// Bulk actions.
		if ( empty( $_POST['post_ids'] ) || ! is_array( $_POST['post_ids'] ) ) {
			return;
		}

		check_admin_referer( 'bulk-social-posts' );

		if ( ! current_user_can( 'edit_posts' ) ) {
			return;
		}

		$ids = array_map( 'absint', $_POST['post_ids'] );
		$msg = '';

		switch ( $action ) {
			case 'bulk_approve':
				$count = AIFirst_Community_Posts_Query::bulk_update_status( $ids, 'published' );
				/* translators: %d: count */
				$msg = sprintf( _n( '%d post approved.', '%d posts approved.', $count, 'aifirstsaas-community' ), $count );
				break;
			case 'bulk_reject':
				$count = AIFirst_Community_Posts_Query::bulk_update_status( $ids, 'rejected' );
				/* translators: %d: count */
				$msg = sprintf( _n( '%d post rejected.', '%d posts rejected.', $count, 'aifirstsaas-community' ), $count );
				break;
			case 'bulk_hide':
				$count = AIFirst_Community_Posts_Query::bulk_update_status( $ids, 'hidden' );
				/* translators: %d: count */
				$msg = sprintf( _n( '%d post hidden.', '%d posts hidden.', $count, 'aifirstsaas-community' ), $count );
				break;
			case 'bulk_pin':
				$count = AIFirst_Community_Posts_Query::bulk_set_pinned( $ids, true );
				/* translators: %d: count */
				$msg = sprintf( _n( '%d post pinned.', '%d posts pinned.', $count, 'aifirstsaas-community' ), $count );
				break;
			case 'bulk_unpin':
				$count = AIFirst_Community_Posts_Query::bulk_set_pinned( $ids, false );
				/* translators: %d: count */
				$msg = sprintf( _n( '%d post unpinned.', '%d posts unpinned.', $count, 'aifirstsaas-community' ), $count );
				break;
			case 'bulk_delete':
				$count = AIFirst_Community_Posts_Query::bulk_delete( $ids );
				/* translators: %d: count */
				$msg = sprintf( _n( '%d post deleted.', '%d posts deleted.', $count, 'aifirstsaas-community' ), $count );
				break;
		}

		if ( $msg ) {
			AIFirst_Community_Feed_Query::clear_cache();
			$redirect_args['bulk_msg'] = $msg;
			wp_safe_redirect( add_query_arg( $redirect_args, admin_url( 'admin.php' ) ) );
			exit;
		}
	}

	protected function extra_tablenav( $which ): void {
		if ( 'top' !== $which ) {
			return;
		}

		$platforms = AIFirst_Community_Posts_Query::get_all_platforms();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$current_platform = sanitize_key( wp_unslash( $_GET['platform'] ?? '' ) );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$current_source = sanitize_key( wp_unslash( $_GET['source'] ?? '' ) );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$current_tier = sanitize_key( wp_unslash( $_GET['tier'] ?? '' ) );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$current_feature = sanitize_key( wp_unslash( $_GET['feature'] ?? '' ) );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$date_from = sanitize_text_field( wp_unslash( $_GET['date_from'] ?? '' ) );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$date_to = sanitize_text_field( wp_unslash( $_GET['date_to'] ?? '' ) );

		echo '<div class="alignleft actions">';

		// Platform filter.
		echo '<select name="platform">';
		echo '<option value="">' . esc_html__( 'All platforms', 'aifirstsaas-community' ) . '</option>';
		foreach ( $platforms as $slug => $p ) {
			printf(
				'<option value="%s" %s>%s</option>',
				esc_attr( $slug ),
				selected( $current_platform, $slug, false ),
				esc_html( $p['name'] )
			);
		}
		echo '</select>';

		// Source filter.
		echo '<select name="source">';
		echo '<option value="">' . esc_html__( 'All sources', 'aifirstsaas-community' ) . '</option>';
		printf( '<option value="collector" %s>%s</option>', selected( $current_source, 'collector', false ), esc_html__( 'Collector', 'aifirstsaas-community' ) );
		printf( '<option value="manual" %s>%s</option>', selected( $current_source, 'manual', false ), esc_html__( 'Manual', 'aifirstsaas-community' ) );
		echo '</select>';

		// Tier filter.
		echo '<select name="tier">';
		echo '<option value="">' . esc_html__( 'All tiers', 'aifirstsaas-community' ) . '</option>';
		foreach ( array( 'A', 'B', 'C' ) as $t ) {
			printf( '<option value="%s" %s>%s</option>', esc_attr( $t ), selected( $current_tier, $t, false ), esc_html( 'Tier ' . $t ) );
		}
		echo '</select>';

		// Feature filter.
		$feature_terms = get_terms( array( 'taxonomy' => 'aifirst_feature', 'hide_empty' => false ) );
		if ( is_array( $feature_terms ) && ! empty( $feature_terms ) ) {
			echo '<select name="feature">';
			echo '<option value="">' . esc_html__( 'All features', 'aifirstsaas-community' ) . '</option>';
			foreach ( $feature_terms as $ft ) {
				printf( '<option value="%s" %s>%s</option>', esc_attr( $ft->term_id ), selected( $current_feature, (string) $ft->term_id, false ), esc_html( $ft->name ) );
			}
			echo '</select>';
		}

		// Date range.
		printf(
			' <input type="date" name="date_from" value="%s" placeholder="%s" style="width:140px;" />',
			esc_attr( $date_from ),
			esc_attr__( 'From', 'aifirstsaas-community' )
		);
		printf(
			' <input type="date" name="date_to" value="%s" placeholder="%s" style="width:140px;" />',
			esc_attr( $date_to ),
			esc_attr__( 'To', 'aifirstsaas-community' )
		);

		submit_button( __( 'Filter', 'aifirstsaas-community' ), '', 'filter_action', false );
		echo '</div>';
	}

	public function prepare_items(): void {
		$per_page = 20;
		$paged    = $this->get_pagenum();

		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$args = array(
			'status'    => sanitize_key( wp_unslash( $_GET['status'] ?? '' ) ),
			'platform'  => sanitize_key( wp_unslash( $_GET['platform'] ?? '' ) ),
			'source'    => sanitize_key( wp_unslash( $_GET['source'] ?? '' ) ),
			'tier'      => sanitize_key( wp_unslash( $_GET['tier'] ?? '' ) ),
			'feature'   => sanitize_key( wp_unslash( $_GET['feature'] ?? '' ) ),
			'date_from' => sanitize_text_field( wp_unslash( $_GET['date_from'] ?? '' ) ),
			'date_to'   => sanitize_text_field( wp_unslash( $_GET['date_to'] ?? '' ) ),
			'search'    => sanitize_text_field( wp_unslash( $_GET['s'] ?? '' ) ),
			'orderby'   => sanitize_key( wp_unslash( $_GET['orderby'] ?? 'posted_at' ) ),
			'order'     => sanitize_key( wp_unslash( $_GET['order'] ?? 'DESC' ) ),
			'per_page'  => $per_page,
			'offset'    => ( $paged - 1 ) * $per_page,
		);
		// phpcs:enable

		$this->items = AIFirst_Community_Posts_Query::get_paginated( $args );
		$total       = AIFirst_Community_Posts_Query::count_filtered( $args );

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
