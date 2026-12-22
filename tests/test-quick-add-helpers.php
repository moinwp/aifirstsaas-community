<?php
/**
 * Standalone tests for Quick Add helper methods.
 * Run: php tests/test-quick-add-helpers.php
 */

// Define ABSPATH so the class file doesn't exit.
if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', '/tmp/' );
}

// Minimal WP stubs.
if ( ! function_exists( 'sanitize_text_field' ) ) {
	function sanitize_text_field( $str ) { return trim( strip_tags( $str ) ); }
}
if ( ! function_exists( 'wp_parse_url' ) ) {
	function wp_parse_url( $url, $component = -1 ) {
		return $component === -1 ? parse_url( $url ) : parse_url( $url, $component );
	}
}
if ( ! function_exists( 'esc_url_raw' ) ) {
	function esc_url_raw( $url, $protocols = null ) { return $url; }
}
if ( ! function_exists( 'wp_strip_all_tags' ) ) {
	function wp_strip_all_tags( $str ) { return strip_tags( $str ); }
}
if ( ! function_exists( '__' ) ) {
	function __( $text, $domain = '' ) { return $text; }
}

// Use reflection to test private/static methods.
require_once __DIR__ . '/../includes/class-aifirst-community-quick-add.php';

$ref_first = new ReflectionMethod( AIFirst_Community_Quick_Add::class, 'first_sentence' );
$ref_first->setAccessible( true );

$ref_validate = new ReflectionMethod( AIFirst_Community_Quick_Add::class, 'validate_post_url' );
$ref_validate->setAccessible( true );

$pass = 0;
$fail = 0;

function check( string $label, $expected, $actual ): void {
	global $pass, $fail;
	if ( $expected === $actual ) {
		echo "  PASS: {$label}\n";
		$pass++;
	} else {
		echo "  FAIL: {$label}\n    expected: " . var_export( $expected, true ) . "\n    got:      " . var_export( $actual, true ) . "\n";
		$fail++;
	}
}

echo "=== first_sentence tests ===\n\n";

check(
	'period-space ends sentence',
	'AI is changing everything.',
	$ref_first->invoke( null, 'AI is changing everything. Here is what I found about the latest tools.', 120 )
);

check(
	'exclamation ends sentence',
	'This is incredible!',
	$ref_first->invoke( null, 'This is incredible! You need to try this tool.', 120 )
);

check(
	'question mark ends sentence',
	'Who else is using AI?',
	$ref_first->invoke( null, 'Who else is using AI? I just discovered this workflow.', 120 )
);

check(
	'line break splits',
	'First line only.',
	$ref_first->invoke( null, "First line only.\nSecond line here.", 120 )
);

check(
	'max length truncates at word boundary',
	true,
	mb_strlen( $ref_first->invoke( null, str_repeat( 'word ', 50 ), 30 ) ) <= 31
);

check(
	'short text returned as-is',
	'Short text',
	$ref_first->invoke( null, 'Short text', 120 )
);

echo "\n=== validate_post_url tests ===\n\n";

check(
	'X post URL is valid',
	null,
	$ref_validate->invoke( null, 'https://x.com/levelsio/status/1234567890', 'x' )
);

check(
	'X profile URL is rejected',
	'X/Twitter URL must be a post (e.g. x.com/user/status/123).',
	$ref_validate->invoke( null, 'https://x.com/wpmetcom', 'x' )
);

check(
	'Reddit post is valid',
	null,
	$ref_validate->invoke( null, 'https://www.reddit.com/r/artificial/comments/abc123/title', 'reddit' )
);

check(
	'Reddit subreddit (not a post) is rejected',
	'Reddit URL must be a post (e.g. reddit.com/r/sub/comments/id/...).',
	$ref_validate->invoke( null, 'https://www.reddit.com/r/artificial', 'reddit' )
);

check(
	'YouTube watch URL is valid',
	null,
	$ref_validate->invoke( null, 'https://www.youtube.com/watch?v=abc123', 'youtube' )
);

check(
	'YouTube channel is rejected',
	'YouTube URL must be a video (watch?v=, youtu.be/id, or /shorts/id).',
	$ref_validate->invoke( null, 'https://www.youtube.com/@channelname', 'youtube' )
);

check(
	'YouTube shorts is valid',
	null,
	$ref_validate->invoke( null, 'https://www.youtube.com/shorts/abc123', 'youtube' )
);

check(
	'Bluesky post is valid',
	null,
	$ref_validate->invoke( null, 'https://bsky.app/profile/handle.bsky.social/post/abc123', 'bluesky' )
);

check(
	'Bluesky profile is rejected',
	'Bluesky URL must be a post (e.g. bsky.app/profile/handle/post/id).',
	$ref_validate->invoke( null, 'https://bsky.app/profile/handle.bsky.social', 'bluesky' )
);

check(
	'HN item is valid',
	null,
	$ref_validate->invoke( null, 'https://news.ycombinator.com/item?id=12345', 'hackernews' )
);

check(
	'HN front page is rejected',
	'Hacker News URL must be an item (e.g. news.ycombinator.com/item?id=123).',
	$ref_validate->invoke( null, 'https://news.ycombinator.com', 'hackernews' )
);

check(
	'LinkedIn post is valid',
	null,
	$ref_validate->invoke( null, 'https://www.linkedin.com/posts/user_activity-123', 'linkedin' )
);

check(
	'LinkedIn profile is rejected',
	'LinkedIn URL must be a post (/posts/... or /feed/update/...).',
	$ref_validate->invoke( null, 'https://www.linkedin.com/in/username', 'linkedin' )
);

check(
	'Dev.to article is valid',
	null,
	$ref_validate->invoke( null, 'https://dev.to/user/my-article-slug', 'devto' )
);

check(
	'Dev.to profile is rejected',
	'Dev.to URL must be an article (e.g. dev.to/user/article-slug).',
	$ref_validate->invoke( null, 'https://dev.to/user', 'devto' )
);

check(
	'web URLs are unrestricted',
	null,
	$ref_validate->invoke( null, 'https://example.com/anything', 'web' )
);

check(
	'github URLs are unrestricted',
	null,
	$ref_validate->invoke( null, 'https://github.com/user', 'github' )
);

echo "\n{$pass} passed, {$fail} failed.\n";
exit( $fail > 0 ? 1 : 0 );
