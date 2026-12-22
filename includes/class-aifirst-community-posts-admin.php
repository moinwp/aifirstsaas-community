<?php
/**
 * Admin: Social Posts list page, Add Social Post page.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AIFirst_Community_Posts_Admin {

	public function __construct() {
		add_action( 'admin_menu', array( $this, 'register_menus' ) );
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
	/* Social Posts list page                                             */
	/* ================================================================== */

	public function render_posts_page(): void {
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

		echo '<div class="wrap">';
		echo '<h1>' . esc_html__( 'Social Posts', 'aifirstsaas-community' ) . '</h1>';

		if ( $notice ) {
			printf(
				'<div class="notice notice-%s is-dismissible"><p>%s</p></div>',
				esc_attr( $notice['type'] ),
				esc_html( $notice['message'] )
			);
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
		// Preserve current status tab.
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
			''          => __( 'All', 'aifirstsaas-community' ),
			'published' => __( 'Published', 'aifirstsaas-community' ),
			'pending'   => __( 'Pending', 'aifirstsaas-community' ),
			'rejected'  => __( 'Rejected', 'aifirstsaas-community' ),
			'hidden'    => __( 'Hidden', 'aifirstsaas-community' ),
			'duplicate' => __( 'Duplicate', 'aifirstsaas-community' ),
		);

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$current = sanitize_key( wp_unslash( $_GET['status'] ?? '' ) );

		echo '<ul class="subsubsub">';
		$items = array();
		foreach ( $statuses as $key => $label ) {
			$count = '' === $key
				? AIFirst_Community_Posts_Query::count_all()
				: AIFirst_Community_Posts_Query::count_by_status( $key );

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
			echo '</p></div>';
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
			'engagement'  => __( 'Engagement', 'aifirstsaas-community' ),
			'rank_score'  => __( 'Rank', 'aifirstsaas-community' ),
			'source_type' => __( 'Source', 'aifirstsaas-community' ),
		);
	}

	public function get_sortable_columns(): array {
		return array(
			'posted_at'  => array( 'posted_at', true ),
			'rank_score' => array( 'rank_score', false ),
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

		$out = $name;
		if ( $handle ) {
			$out .= ' <span style="color:#94a3b8;">' . $handle . '</span>';
		}
		$out .= ' <span class="aifirst-tier-badge aifirst-tier-' . esc_attr( strtolower( $tier ) ) . '">' . $tier . '</span>';
		return $out;
	}

	protected function column_posted_at( $item ): string {
		if ( empty( $item['posted_at'] ) || str_starts_with( $item['posted_at'], '0000' ) ) {
			return '<span style="color:#94a3b8;">—</span>';
		}
		return esc_html( date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $item['posted_at'] ) ) );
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

	protected function column_rank_score( $item ): string {
		return esc_html( number_format( (float) $item['rank_score'], 2 ) );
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

		echo '<div class="alignleft actions">';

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

		echo '<select name="source">';
		echo '<option value="">' . esc_html__( 'All sources', 'aifirstsaas-community' ) . '</option>';
		printf( '<option value="collector" %s>%s</option>', selected( $current_source, 'collector', false ), esc_html__( 'Collector', 'aifirstsaas-community' ) );
		printf( '<option value="manual" %s>%s</option>', selected( $current_source, 'manual', false ), esc_html__( 'Manual', 'aifirstsaas-community' ) );
		echo '</select>';

		submit_button( __( 'Filter', 'aifirstsaas-community' ), '', 'filter_action', false );
		echo '</div>';
	}

	public function prepare_items(): void {
		$per_page = 20;
		$paged    = $this->get_pagenum();

		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$args = array(
			'status'   => sanitize_key( wp_unslash( $_GET['status'] ?? '' ) ),
			'platform' => sanitize_key( wp_unslash( $_GET['platform'] ?? '' ) ),
			'source'   => sanitize_key( wp_unslash( $_GET['source'] ?? '' ) ),
			'search'   => sanitize_text_field( wp_unslash( $_GET['s'] ?? '' ) ),
			'orderby'  => sanitize_key( wp_unslash( $_GET['orderby'] ?? 'posted_at' ) ),
			'order'    => sanitize_key( wp_unslash( $_GET['order'] ?? 'DESC' ) ),
			'per_page' => $per_page,
			'offset'   => ( $paged - 1 ) * $per_page,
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
