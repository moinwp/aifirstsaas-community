<?php
/**
 * REST API endpoints under /wp-json/aifirst/v1/.
 *
 * GET /community/links/{tool_slug} — returns active links for a tool.
 * GET /community/platforms         — returns the platform registry.
 * GET /community/posts             — returns published social posts (public, cached).
 * POST /community/sync             — triggers an import (manage_options).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AIFirst_Community_REST {

	private const NAMESPACE = 'aifirst/v1';

	public function __construct() {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/community/links/(?P<tool_slug>[a-z0-9_-]+)',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_links' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'tool_slug' => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_key',
						'validate_callback' => function ( $value ) {
							return preg_match( '/^[a-z0-9_-]+$/', $value );
						},
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/community/platforms',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_platforms' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/community/posts',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_posts' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'platform' => array( 'type' => 'string', 'sanitize_callback' => 'sanitize_key' ),
					'feature'  => array( 'type' => 'string', 'sanitize_callback' => 'sanitize_key' ),
					'tool'     => array( 'type' => 'string', 'sanitize_callback' => 'sanitize_key' ),
					'time'     => array( 'type' => 'string', 'sanitize_callback' => 'sanitize_key', 'default' => 'all' ),
					'sort'     => array( 'type' => 'string', 'sanitize_callback' => 'sanitize_key', 'default' => 'newest' ),
					'page'     => array( 'type' => 'integer', 'default' => 1, 'minimum' => 1 ),
					'per_page' => array( 'type' => 'integer', 'default' => 24, 'minimum' => 1, 'maximum' => 50 ),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/community/sync',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'trigger_sync' ),
				'permission_callback' => function () {
					return current_user_can( 'manage_options' );
				},
			)
		);
	}

	public function get_links( \WP_REST_Request $request ): \WP_REST_Response {
		$slug = $request->get_param( 'tool_slug' );

		$cached = get_transient( 'aifirst_community_rest_' . $slug );
		if ( false !== $cached ) {
			return new \WP_REST_Response( $cached, 200 );
		}

		$tool = AIFirst_Community_Core_Bridge::get_tool_by_slug( $slug );
		if ( ! $tool || 'publish' !== $tool['post_status'] ) {
			return new \WP_REST_Response(
				array( 'code' => 'tool_not_found', 'message' => 'Tool not found.' ),
				404
			);
		}

		$tool_id = (int) $tool['tool_id'];
		$links   = AIFirst_Community_Query::get_links_for_tool( $tool_id, true );

		$data = array(
			'tool_slug'     => $slug,
			'tool_name'     => $tool['title'],
			'link_count'    => count( $links ),
			'last_reviewed' => AIFirst_Community_Query::get_latest_review_date( $tool_id ),
			'links'         => array_map( array( $this, 'format_link' ), $links ),
		);

		set_transient( 'aifirst_community_rest_' . $slug, $data, HOUR_IN_SECONDS );

		return new \WP_REST_Response( $data, 200 );
	}

	public function get_platforms( \WP_REST_Request $request ): \WP_REST_Response {
		$cached = get_transient( 'aifirst_community_platforms_rest' );
		if ( false !== $cached ) {
			return new \WP_REST_Response( $cached, 200 );
		}

		$platforms = AIFirst_Community_Platforms::get_all();
		$data      = array();

		foreach ( $platforms as $slug => $platform ) {
			$data[] = array(
				'slug'          => $slug,
				'display_name'  => $platform['display_name'],
				'default_label' => $platform['default_label'],
				'base_url'      => $platform['base_url'],
			);
		}

		set_transient( 'aifirst_community_platforms_rest', $data, HOUR_IN_SECONDS );

		return new \WP_REST_Response( $data, 200 );
	}

	public function get_posts( \WP_REST_Request $request ): \WP_REST_Response {
		$result = AIFirst_Community_Feed_Query::get( array(
			'platform' => $request->get_param( 'platform' ) ?: '',
			'feature'  => $request->get_param( 'feature' ) ?: '',
			'tool'     => $request->get_param( 'tool' ) ?: '',
			'time'     => $request->get_param( 'time' ) ?: 'all',
			'sort'     => $request->get_param( 'sort' ) ?: 'newest',
			'page'     => (int) $request->get_param( 'page' ),
			'per_page' => (int) $request->get_param( 'per_page' ),
		) );

		$data = array(
			'total' => $result['total'],
			'pages' => $result['pages'],
			'posts' => array_map( array( $this, 'format_post' ), $result['posts'] ),
		);

		return new \WP_REST_Response( $data, 200 );
	}

	public function trigger_sync( \WP_REST_Request $request ): \WP_REST_Response {
		$sync = new AIFirst_Community_Sync();
		$sync->run_import();

		return new \WP_REST_Response( array( 'status' => 'ok' ), 200 );
	}

	private function format_post( array $post ): array {
		return array(
			'post_id'       => (int) $post['post_id'],
			'uid'           => $post['uid'],
			'platform'      => $post['platform'],
			'site_name'     => $post['site_name'] ?? null,
			'title'         => $post['title'],
			'snippet'       => $post['snippet'],
			'post_url'      => $post['post_url'],
			'author_name'   => $post['author_name'],
			'author_handle' => $post['author_handle'],
			'author_url'    => $post['author_url'],
			'posted_at'     => $post['posted_at'],
		);
	}

	private function format_link( array $link ): array {
		return array(
			'platform'    => $link['platform'],
			'url'         => $link['url'],
			'label'       => $link['label'] ?: null,
			'description' => $link['description'] ?: null,
		);
	}
}
