<?php
/**
 * Unit test for AIFirst_Community_Quick_Add::extract_meta().
 *
 * Run: php tests/test-extract-meta.php
 */

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', '/tmp/' );
}

if ( ! function_exists( 'sanitize_text_field' ) ) {
	function sanitize_text_field( string $str ): string {
		return trim( strip_tags( $str ) );
	}
}

require_once __DIR__ . '/../includes/class-aifirst-community-quick-add.php';

$method = new ReflectionMethod( 'AIFirst_Community_Quick_Add', 'extract_meta' );
$method->setAccessible( true );

$pass = 0;
$fail = 0;

function assert_eq( string $label, string $expected, string $actual ): void {
	global $pass, $fail;
	if ( $expected === $actual ) {
		echo "  PASS: {$label}\n";
		++$pass;
	} else {
		echo "  FAIL: {$label}\n";
		echo "    expected: " . var_export( $expected, true ) . "\n";
		echo "    actual:   " . var_export( $actual, true ) . "\n";
		++$fail;
	}
}

// Full realistic <head> with 10+ meta tags in mixed attribute orders.
$full_head = <<<'HTML'
<html>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta property="og:type" content="article">
<meta property="og:title" content="Don't build another AI wrapper">
<meta content="Medium" property="og:site_name">
<meta property="og:description" content="Here's why you should focus on distribution, not technology.">
<meta property="og:url" content="https://medium.com/@author/dont-build-another-ai-wrapper-abc123">
<meta property="og:image" content="https://miro.medium.com/v2/resize:fit:1200/1*abc.jpeg">
<meta name="author" content="Jane O'Brien">
<meta property="article:published_time" content="2026-12-15T10:30:00.000Z">
<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:title" content="Don't build another AI wrapper">
<meta content="@janeobrien" name="twitter:creator">
<meta property="article:author" content="https://medium.com/@janeobrien">
</head>
<body></body>
</html>
HTML;

echo "=== Full <head> tests (the failing case from the bug report) ===\n\n";

assert_eq(
	'og:title with apostrophe (property before content)',
	"Don't build another AI wrapper",
	$method->invoke( null, $full_head, 'og:title' )
);

assert_eq(
	'og:site_name (content before property — the cross-tag bug)',
	'Medium',
	$method->invoke( null, $full_head, 'og:site_name' )
);

assert_eq(
	'og:description',
	"Here's why you should focus on distribution, not technology.",
	$method->invoke( null, $full_head, 'og:description' )
);

assert_eq(
	'og:url',
	'https://medium.com/@author/dont-build-another-ai-wrapper-abc123',
	$method->invoke( null, $full_head, 'og:url' )
);

assert_eq(
	'og:image',
	'https://miro.medium.com/v2/resize:fit:1200/1*abc.jpeg',
	$method->invoke( null, $full_head, 'og:image' )
);

assert_eq(
	'author with apostrophe (name= attribute)',
	"Jane O'Brien",
	$method->invoke( null, $full_head, 'author' )
);

assert_eq(
	'article:published_time',
	'2026-12-15T10:30:00.000Z',
	$method->invoke( null, $full_head, 'article:published_time' )
);

assert_eq(
	'twitter:card',
	'summary_large_image',
	$method->invoke( null, $full_head, 'twitter:card' )
);

assert_eq(
	'twitter:title',
	"Don't build another AI wrapper",
	$method->invoke( null, $full_head, 'twitter:title' )
);

assert_eq(
	'twitter:creator (content before name)',
	'@janeobrien',
	$method->invoke( null, $full_head, 'twitter:creator' )
);

assert_eq(
	'article:author',
	'https://medium.com/@janeobrien',
	$method->invoke( null, $full_head, 'article:author' )
);

assert_eq(
	'og:type',
	'article',
	$method->invoke( null, $full_head, 'og:type' )
);

echo "\n=== Edge cases ===\n\n";

assert_eq(
	'no match returns empty',
	'',
	$method->invoke( null, $full_head, 'og:nonexistent' )
);

// Single-quoted attributes.
$single_q = "<meta property='og:title' content='AI won&#39;t replace you'>";
assert_eq(
	'single-quoted attributes with entity',
	"AI won't replace you",
	$method->invoke( null, $single_q, 'og:title' )
);

// Empty content value.
$empty_val = '<meta property="og:title" content="">';
assert_eq(
	'empty content value',
	'',
	$method->invoke( null, $empty_val, 'og:title' )
);

// HN-style head with many tags and reversed attribute order for content.
$hn_head = <<<'HTML'
<html>
<head>
<meta http-equiv="Content-Type" content="text/html; charset=utf-8">
<meta name="referrer" content="origin">
<meta content="Hacker News" property="og:site_name">
<meta content="Show HN: I built an AI tool that doesn't suck" property="og:title">
<meta content="https://news.ycombinator.com/item?id=99999" property="og:url">
<meta name="description" content="Hacker News new links">
</head>
</html>
HTML;

assert_eq(
	'HN og:title (content before property)',
	"Show HN: I built an AI tool that doesn't suck",
	$method->invoke( null, $hn_head, 'og:title' )
);

assert_eq(
	'HN og:site_name (content before property)',
	'Hacker News',
	$method->invoke( null, $hn_head, 'og:site_name' )
);

assert_eq(
	'HN og:url (content before property)',
	'https://news.ycombinator.com/item?id=99999',
	$method->invoke( null, $hn_head, 'og:url' )
);

assert_eq(
	'HN description (name= attribute)',
	'Hacker News new links',
	$method->invoke( null, $hn_head, 'description' )
);

echo "\n{$pass} passed, {$fail} failed.\n";
exit( $fail > 0 ? 1 : 0 );
