<?php
/**
 * Quick Add: paste a URL, auto-fill post details from oEmbed/API/OG.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AIFirst_Community_Quick_Add {

	public function __construct() {
		add_action( 'admin_init', array( $this, 'handle_quick_add' ) );
	}

	public function handle_quick_add(): void {
		if ( ! isset( $_POST['aifirst_community_quickadd_nonce'] ) ) {
			return;
		}

		if ( ! wp_verify_nonce(
			sanitize_text_field( wp_unslash( $_POST['aifirst_community_quickadd_nonce'] ) ),
			'aifirst_community_quick_add'
		) ) {
			return;
		}

		if ( ! current_user_can( 'edit_posts' ) ) {
			return;
		}

		$raw_url = isset( $_POST['quick_add_url'] )
			? sanitize_text_field( wp_unslash( $_POST['quick_add_url'] ) )
			: '';

		if ( '' === $raw_url ) {
			set_transient( 'aifirst_community_quickadd_notice', array(
				'type' => 'error', 'message' => __( 'Please enter a URL.', 'aifirstsaas-community' ),
			), 30 );
			return;
		}

		$result = $this->process_url( $raw_url );

		if ( is_wp_error( $result ) ) {
			set_transient( 'aifirst_community_quickadd_notice', array(
				'type' => 'error', 'message' => $result->get_error_message(),
			), 30 );
			return;
		}

		set_transient( 'aifirst_community_quickadd_notice', array(
			'type'    => 'success',
			'message' => sprintf(
				/* translators: %s: post title */
				__( 'Post added: %s', 'aifirstsaas-community' ),
				$result['title'] ?: $result['post_url']
			),
			'post_id' => $result['post_id'],
		), 30 );
	}

	/**
	 * Process a URL and create/find a social post.
	 *
	 * @return array{post_id: int, title: string, post_url: string}|\WP_Error
	 */
	public function process_url( string $raw_url ) {
		$url = esc_url_raw( trim( $raw_url ), array( 'https' ) );

		if ( '' === $url || ! str_starts_with( $url, 'https://' ) ) {
			return new \WP_Error( 'invalid_url', __( 'URL must use https://.', 'aifirstsaas-community' ) );
		}

		if ( strlen( $url ) > 2048 ) {
			return new \WP_Error( 'url_too_long', __( 'URL exceeds 2048 characters.', 'aifirstsaas-community' ) );
		}

		$canonical = self::canonicalize_url( $url );

		if ( self::is_blocked_domain( $canonical ) ) {
			return new \WP_Error( 'blocked_domain', __( 'This domain is blocked.', 'aifirstsaas-community' ) );
		}

		$existing = AIFirst_Community_Posts_Query::get_by_canonical_url( $canonical );
		if ( $existing ) {
			return array(
				'post_id'  => (int) $existing['post_id'],
				'title'    => $existing['title'],
				'post_url' => $existing['post_url'],
			);
		}

		$platform  = self::detect_platform( $canonical );

		$url_error = self::validate_post_url( $canonical, $platform );
		if ( $url_error ) {
			return new \WP_Error( 'invalid_post_url', $url_error );
		}

		$site_name = null;
		$details   = $this->lookup_details( $canonical, $platform );

		if ( 'web' === $platform && ! empty( $details['site_name'] ) ) {
			$site_name = sanitize_text_field( $details['site_name'] );
		}

		$title   = sanitize_text_field( $details['title'] ?? '' );
		$snippet = sanitize_text_field( $details['snippet'] ?? '' );
		if ( mb_strlen( $snippet ) > 200 ) {
			$snippet = mb_substr( $snippet, 0, 197 ) . '...';
		}

		$author_name   = sanitize_text_field( $details['author_name'] ?? '' );
		$author_handle = sanitize_text_field( $details['author_handle'] ?? '' );
		$author_url    = esc_url_raw( $details['author_url'] ?? '', array( 'https', 'http' ) );

		$posted_at = ! empty( $details['posted_at'] )
			? gmdate( 'Y-m-d H:i:s', strtotime( $details['posted_at'] ) )
			: current_time( 'mysql', true );

		// Tier auto-fill from People + Companies & Media CSVs.
		$tier_lookup  = AIFirst_Community_Tiers::lookup( $author_handle, $platform );
		$author_tier  = $tier_lookup['tier'];
		$author_kind  = $tier_lookup['kind'];

		// Status: published if we got a title, pending ("needs details") if not.
		$status = ( '' === $title ) ? 'pending' : 'published';

		// Build source_metadata from lookup extras (e.g. YouTube thumbnail).
		$extra = array();
		if ( ! empty( $details['thumbnail_url'] ) ) {
			$extra['thumbnail_url'] = $details['thumbnail_url'];
		}

		$data = array(
			'uid'             => sha1( $canonical ),
			'platform'        => $platform,
			'site_name'       => $site_name,
			'source_type'     => 'manual',
			'post_url'        => $url,
			'canonical_url'   => $canonical,
			'title'           => $title,
			'snippet'         => $snippet,
			'author_name'     => $author_name,
			'author_handle'   => $author_handle,
			'author_url'      => $author_url,
			'author_tier'     => $author_tier,
			'author_kind'     => $author_kind,
			'posted_at'       => $posted_at,
			'eng_primary'     => ! empty( $details['eng_primary'] ) ? (int) $details['eng_primary'] : null,
			'eng_comments'    => ! empty( $details['eng_comments'] ) ? (int) $details['eng_comments'] : null,
			'source_metadata' => ! empty( $extra ) ? wp_json_encode( $extra ) : null,
			'status'          => $status,
		);

		$post_id = AIFirst_Community_Posts_Query::insert( $data );

		if ( ! $post_id ) {
			return new \WP_Error( 'insert_failed', __( 'Could not save the post.', 'aifirstsaas-community' ) );
		}

		// Run matchers: tool matching + AI feature tagging.
		AIFirst_Community_Matchers::match_all( $post_id, $title, $snippet );

		return array(
			'post_id'  => $post_id,
			'title'    => $title,
			'post_url' => $url,
		);
	}

	/* ------------------------------------------------------------------ */
	/* URL canonicalization                                                */
	/* ------------------------------------------------------------------ */

	public static function canonicalize_url( string $url ): string {
		$parsed = wp_parse_url( $url );
		if ( ! $parsed || empty( $parsed['host'] ) ) {
			return $url;
		}

		$host = strtolower( $parsed['host'] );

		$host = str_replace( 'twitter.com', 'x.com', $host );
		$host = preg_replace( '/^(old|np)\.reddit\.com$/', 'www.reddit.com', $host );

		$path = $parsed['path'] ?? '/';

		if ( 'youtu.be' === $host ) {
			$video_id = ltrim( $path, '/' );
			$host     = 'www.youtube.com';
			$path     = '/watch';
			$parsed['query'] = 'v=' . $video_id;
		}

		$query = '';
		if ( ! empty( $parsed['query'] ) ) {
			parse_str( $parsed['query'], $params );
			$strip = array( 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'ref', 'fbclid', 'igshid', 'si' );
			foreach ( $strip as $p ) {
				unset( $params[ $p ] );
			}
			if ( ! empty( $params ) ) {
				$query = '?' . http_build_query( $params );
			}
		}

		$path = rtrim( $path, '/' );
		if ( '' === $path ) {
			$path = '';
		}

		$scheme = ! empty( $parsed['scheme'] ) ? strtolower( $parsed['scheme'] ) : 'https';

		return $scheme . '://' . $host . $path . $query;
	}

	/* ------------------------------------------------------------------ */
	/* Platform detection                                                 */
	/* ------------------------------------------------------------------ */

	public static function detect_platform( string $url ): string {
		$host = strtolower( wp_parse_url( $url, PHP_URL_HOST ) ?: '' );

		$map = array(
			'x.com'                    => 'x',
			'www.x.com'                => 'x',
			'twitter.com'              => 'x',
			'www.twitter.com'          => 'x',
			'www.reddit.com'           => 'reddit',
			'reddit.com'               => 'reddit',
			'www.linkedin.com'         => 'linkedin',
			'linkedin.com'             => 'linkedin',
			'www.youtube.com'          => 'youtube',
			'youtube.com'              => 'youtube',
			'youtu.be'                 => 'youtube',
			'news.ycombinator.com'     => 'hackernews',
			'bsky.app'                 => 'bluesky',
			'dev.to'                   => 'devto',
			'github.com'               => 'github',
			'www.github.com'           => 'github',
		);

		return $map[ $host ] ?? 'web';
	}

	/* ------------------------------------------------------------------ */
	/* Blocked domains                                                    */
	/* ------------------------------------------------------------------ */

	public static function is_blocked_domain( string $url ): bool {
		$host = strtolower( wp_parse_url( $url, PHP_URL_HOST ) ?: '' );
		$host = preg_replace( '/^www\./', '', $host );

		$settings = get_option( 'aifirst_community_feed_settings', array() );
		$blocked  = array_merge(
			array( 'producthunt.com' ),
			array_filter( array_map( 'trim', explode( "\n", $settings['blocked_domains'] ?? '' ) ) )
		);

		foreach ( $blocked as $domain ) {
			$domain = strtolower( trim( $domain ) );
			if ( $domain === $host || str_ends_with( $host, '.' . $domain ) ) {
				return true;
			}
		}

		return false;
	}

	/* ------------------------------------------------------------------ */
	/* Detail lookup                                                      */
	/* ------------------------------------------------------------------ */

	/**
	 * @return array{title: string, snippet: string, author_name: string, author_handle: string, author_url: string, posted_at: string, site_name: string, eng_primary: int|null, eng_comments: int|null}
	 */
	private function lookup_details( string $url, string $platform ): array {
		$empty = array(
			'title' => '', 'snippet' => '', 'author_name' => '', 'author_handle' => '',
			'author_url' => '', 'posted_at' => '', 'site_name' => '',
			'eng_primary' => null, 'eng_comments' => null,
		);

		switch ( $platform ) {
			case 'x':
				return $this->lookup_oembed( 'https://publish.twitter.com/oembed?url=' . rawurlencode( $url ), $platform ) ?: $empty;

			case 'reddit':
				return $this->lookup_oembed( 'https://www.reddit.com/oembed?url=' . rawurlencode( $url ), $platform ) ?: $empty;

			case 'youtube':
				return $this->lookup_oembed( 'https://www.youtube.com/oembed?url=' . rawurlencode( $url ) . '&format=json', $platform ) ?: $empty;

			case 'bluesky':
				return $this->lookup_oembed( 'https://embed.bsky.app/oembed?url=' . rawurlencode( $url ), $platform ) ?: $empty;

			case 'hackernews':
				return $this->lookup_hackernews( $url ) ?: $empty;

			case 'devto':
				return $this->lookup_devto( $url ) ?: $empty;

			default:
				return $this->lookup_og_tags( $url ) ?: $empty;
		}
	}

	private function lookup_oembed( string $oembed_url, string $platform ): ?array {
		$response = wp_remote_get( $oembed_url, array( 'timeout' => 10 ) );

		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
			return null;
		}

		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $data ) ) {
			return null;
		}

		$result = array(
			'title'         => '',
			'snippet'       => '',
			'author_name'   => sanitize_text_field( $data['author_name'] ?? '' ),
			'author_handle' => '',
			'author_url'    => esc_url_raw( $data['author_url'] ?? '' ),
			'posted_at'     => '',
			'site_name'     => sanitize_text_field( $data['provider_name'] ?? '' ),
			'eng_primary'   => null,
			'eng_comments'  => null,
		);

		if ( $result['author_url'] ) {
			$result['author_handle'] = self::extract_handle_from_url( $result['author_url'] );
		}

		if ( 'youtube' === $platform ) {
			$result['title'] = sanitize_text_field( $data['title'] ?? '' );
			if ( ! empty( $data['thumbnail_url'] ) ) {
				$thumb = esc_url_raw( $data['thumbnail_url'] );
				if ( str_starts_with( $thumb, 'https://i.ytimg.com/' ) ) {
					$result['thumbnail_url'] = $thumb;
				}
			}
		} elseif ( 'reddit' === $platform ) {
			$result['title'] = sanitize_text_field( $data['title'] ?? '' );
		} else {
			$html_text = wp_strip_all_tags( $data['html'] ?? '' );
			$html_text = html_entity_decode( $html_text, ENT_QUOTES, 'UTF-8' );
			$html_text = trim( preg_replace( '/\s+/', ' ', $html_text ) );

			if ( $html_text ) {
				$first_sentence    = self::first_sentence( $html_text, 120 );
				$result['title']   = $first_sentence;
				$remainder         = trim( mb_substr( $html_text, mb_strlen( $first_sentence ) ) );
				$result['snippet'] = '' !== $remainder ? mb_substr( $remainder, 0, 200 ) : '';
			}
		}

		if ( 'x' === $platform && ! empty( $data['html'] ) ) {
			if ( preg_match_all( '/<a[^>]+href="[^"]*(?:twitter\.com|x\.com)[^"]*"[^>]*>([^<]+)<\/a>/i', $data['html'], $date_matches ) ) {
				$date_text   = end( $date_matches[1] );
				$parsed_date = strtotime( trim( $date_text ) );
				if ( $parsed_date && $parsed_date < time() ) {
					$result['posted_at'] = gmdate( 'Y-m-d H:i:s', $parsed_date );
				}
			}
		}

		return $result;
	}

	private function lookup_hackernews( string $url ): ?array {
		preg_match( '/id=(\d+)/', $url, $matches );
		if ( empty( $matches[1] ) ) {
			return null;
		}

		$api_url  = 'https://hn.algolia.com/api/v1/items/' . $matches[1];
		$response = wp_remote_get( $api_url, array( 'timeout' => 10 ) );

		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
			return null;
		}

		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $data ) ) {
			return null;
		}

		$comment_count = 0;
		if ( ! empty( $data['children'] ) && is_array( $data['children'] ) ) {
			$comment_count = count( $data['children'] );
		}

		return array(
			'title'         => sanitize_text_field( $data['title'] ?? '' ),
			'snippet'       => '',
			'author_name'   => sanitize_text_field( $data['author'] ?? '' ),
			'author_handle' => sanitize_text_field( $data['author'] ?? '' ),
			'author_url'    => $data['author'] ? 'https://news.ycombinator.com/user?id=' . rawurlencode( $data['author'] ) : '',
			'posted_at'     => $data['created_at'] ?? '',
			'site_name'     => '',
			'eng_primary'   => (int) ( $data['points'] ?? 0 ),
			'eng_comments'  => $comment_count,
		);
	}

	private function lookup_devto( string $url ): ?array {
		$path = wp_parse_url( $url, PHP_URL_PATH );
		if ( ! $path ) {
			return null;
		}

		$api_url  = 'https://dev.to/api/articles' . $path;
		$response = wp_remote_get( $api_url, array( 'timeout' => 10 ) );

		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
			return null;
		}

		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $data ) ) {
			return null;
		}

		$user = $data['user'] ?? array();

		return array(
			'title'         => sanitize_text_field( $data['title'] ?? '' ),
			'snippet'       => sanitize_text_field( $data['description'] ?? '' ),
			'author_name'   => sanitize_text_field( $user['name'] ?? '' ),
			'author_handle' => ! empty( $user['username'] ) ? '@' . sanitize_text_field( $user['username'] ) : '',
			'author_url'    => ! empty( $user['username'] ) ? 'https://dev.to/' . rawurlencode( $user['username'] ) : '',
			'posted_at'     => $data['published_at'] ?? '',
			'site_name'     => '',
			'eng_primary'   => (int) ( $data['positive_reactions_count'] ?? 0 ),
			'eng_comments'  => (int) ( $data['comments_count'] ?? 0 ),
		);
	}

	private function lookup_og_tags( string $url ): ?array {
		$response = wp_safe_remote_get( $url, array(
			'timeout'              => 10,
			'user-agent'           => 'AIFirstSaaS-Community/1.0',
			'limit_response_size'  => 500000,
			'redirection'          => 3,
		) );

		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
			return null;
		}

		$body = wp_remote_retrieve_body( $response );

		$result = array(
			'title'         => '',
			'snippet'       => '',
			'author_name'   => '',
			'author_handle' => '',
			'author_url'    => '',
			'posted_at'     => '',
			'site_name'     => '',
			'eng_primary'   => null,
			'eng_comments'  => null,
		);

		$result['title']     = self::extract_meta( $body, 'og:title' );
		$result['snippet']   = self::extract_meta( $body, 'og:description' );
		$result['site_name'] = self::extract_meta( $body, 'og:site_name' );
		$result['posted_at'] = self::extract_meta( $body, 'article:published_time' );

		$author = self::extract_meta( $body, 'article:author' );
		if ( $author ) {
			if ( filter_var( $author, FILTER_VALIDATE_URL ) ) {
				$result['author_url'] = $author;
			} else {
				$result['author_name'] = $author;
			}
		}

		if ( ! $result['site_name'] ) {
			$host = wp_parse_url( $url, PHP_URL_HOST );
			$result['site_name'] = $host ? preg_replace( '/^www\./', '', $host ) : '';
		}

		return $result;
	}

	/* ------------------------------------------------------------------ */
	/* Post URL validation                                                */
	/* ------------------------------------------------------------------ */

	private static function validate_post_url( string $url, string $platform ): ?string {
		$path  = wp_parse_url( $url, PHP_URL_PATH ) ?: '';
		$query = wp_parse_url( $url, PHP_URL_QUERY ) ?: '';

		switch ( $platform ) {
			case 'x':
				if ( ! preg_match( '~^/[^/]+/status/\d+~', $path ) ) {
					return __( 'X/Twitter URL must be a post (e.g. x.com/user/status/123).', 'aifirstsaas-community' );
				}
				break;

			case 'reddit':
				if ( ! preg_match( '~^/r/[^/]+/comments/~', $path ) ) {
					return __( 'Reddit URL must be a post (e.g. reddit.com/r/sub/comments/id/...).', 'aifirstsaas-community' );
				}
				break;

			case 'youtube':
				if ( ! str_contains( $query, 'v=' ) && ! preg_match( '~^/shorts/[^/]+~', $path ) ) {
					return __( 'YouTube URL must be a video (watch?v=, youtu.be/id, or /shorts/id).', 'aifirstsaas-community' );
				}
				break;

			case 'bluesky':
				if ( ! preg_match( '~^/profile/[^/]+/post/[^/]+~', $path ) ) {
					return __( 'Bluesky URL must be a post (e.g. bsky.app/profile/handle/post/id).', 'aifirstsaas-community' );
				}
				break;

			case 'hackernews':
				if ( ! str_contains( $query, 'id=' ) ) {
					return __( 'Hacker News URL must be an item (e.g. news.ycombinator.com/item?id=123).', 'aifirstsaas-community' );
				}
				break;

			case 'linkedin':
				if ( ! preg_match( '~(/posts/|/feed/update/)~', $path ) ) {
					return __( 'LinkedIn URL must be a post (/posts/... or /feed/update/...).', 'aifirstsaas-community' );
				}
				break;

			case 'devto':
				$segments = array_filter( explode( '/', trim( $path, '/' ) ) );
				if ( count( $segments ) < 2 ) {
					return __( 'Dev.to URL must be an article (e.g. dev.to/user/article-slug).', 'aifirstsaas-community' );
				}
				break;
		}

		return null;
	}

	/* ------------------------------------------------------------------ */
	/* Helpers                                                            */
	/* ------------------------------------------------------------------ */

	private static function extract_meta( string $html, string $property ): string {
		$prop      = preg_quote( $property, '#' );
		$prop_attr = "(?:\"{$prop}\"|'{$prop}')";
		$val       = "(?:\"([^\"]*)\"|'([^']*)')";

		// property/name before content.
		if ( preg_match( "#<meta[^>]+(?:property|name)={$prop_attr}[^>]+content={$val}[^>]*>#i", $html, $m ) ) {
			$raw = ( $m[1] ?? '' ) . ( $m[2] ?? '' );
			return sanitize_text_field( html_entity_decode( $raw, ENT_QUOTES, 'UTF-8' ) );
		}

		// content before property/name.
		if ( preg_match( "#<meta[^>]+content={$val}[^>]+(?:property|name)={$prop_attr}[^>]*>#i", $html, $m ) ) {
			$raw = ( $m[1] ?? '' ) . ( $m[2] ?? '' );
			return sanitize_text_field( html_entity_decode( $raw, ENT_QUOTES, 'UTF-8' ) );
		}

		return '';
	}

	public static function extract_handle_from_url( string $url ): string {
		$path = wp_parse_url( $url, PHP_URL_PATH );
		if ( ! $path ) {
			return '';
		}
		$parts = array_filter( explode( '/', trim( $path, '/' ) ) );
		$handle = end( $parts );
		return $handle ? '@' . $handle : '';
	}

	private static function first_sentence( string $text, int $max_length ): string {
		$text = str_replace( array( "\r\n", "\r" ), "\n", $text );

		$lines = explode( "\n", $text, 2 );
		$text  = trim( $lines[0] );

		if ( preg_match( '/^(.*?[.!?])(?:\s|$)/su', $text, $m ) ) {
			if ( mb_strlen( $m[1] ) <= $max_length ) {
				return $m[1];
			}
		}

		if ( mb_strlen( $text ) <= $max_length ) {
			return $text;
		}

		$cut = mb_strrpos( mb_substr( $text, 0, $max_length ), ' ' );
		return trim( mb_substr( $text, 0, $cut ?: $max_length ) ) . "\u{2026}";
	}
}
