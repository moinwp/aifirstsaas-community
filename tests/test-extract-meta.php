<?php
/**
 * Unit test for AIFirst_Community_Quick_Add::extract_meta().
 *
 * Run: php tests/test-extract-meta.php
 *
 * This is a standalone test that does not require PHPUnit or WordPress.
 * It stubs sanitize_text_field() and calls the method via reflection.
 */

// Stub WordPress functions so the class can load.
if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', '/tmp/' );
}

if ( ! function_exists( 'sanitize_text_field' ) ) {
	function sanitize_text_field( string $str ): string {
		return trim( strip_tags( $str ) );
	}
}

// We only need the extract_meta static method; load the class and use reflection.
// Suppress the constructor auto-hook since we have no WP.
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
		echo "    expected: {$expected}\n";
		echo "    actual:   {$actual}\n";
		++$fail;
	}
}

echo "=== extract_meta tests ===\n\n";

// 1. Apostrophe inside a double-quoted content value.
$html1 = '<html><head><meta property="og:title" content="Don\'t build another SaaS" /></head></html>';
assert_eq(
	'apostrophe in double-quoted value',
	"Don't build another SaaS",
	$method->invoke( null, $html1, 'og:title' )
);

// 2. Double quote inside a single-quoted content value.
$html2 = "<html><head><meta property='og:description' content='She said &quot;hello&quot; to everyone' /></head></html>";
assert_eq(
	'double quote (entity) in single-quoted value',
	'She said "hello" to everyone',
	$method->invoke( null, $html2, 'og:description' )
);

// 3. content attribute before property attribute.
$html3 = '<html><head><meta content="Reversed Order Title" property="og:title" /></head></html>';
assert_eq(
	'content before property',
	'Reversed Order Title',
	$method->invoke( null, $html3, 'og:title' )
);

// 4. name= instead of property= (some sites use this for OG tags).
$html4 = '<html><head><meta name="og:site_name" content="My Site Name" /></head></html>';
assert_eq(
	'name= instead of property=',
	'My Site Name',
	$method->invoke( null, $html4, 'og:site_name' )
);

// 5. article:published_time (normal case, property before content).
$html5 = '<html><head><meta property="article:published_time" content="2026-12-20T14:30:00Z" /></head></html>';
assert_eq(
	'article:published_time normal',
	'2026-12-20T14:30:00Z',
	$method->invoke( null, $html5, 'article:published_time' )
);

// 6. article:author with content-before-property and apostrophe.
$html6 = '<html><head><meta content="O\'Brien" name="article:author" /></head></html>';
assert_eq(
	'article:author content-first with apostrophe',
	"O'Brien",
	$method->invoke( null, $html6, 'article:author' )
);

// 7. No match returns empty string.
$html7 = '<html><head><meta property="og:image" content="https://example.com/img.png" /></head></html>';
assert_eq(
	'no match returns empty',
	'',
	$method->invoke( null, $html7, 'og:title' )
);

echo "\n{$pass} passed, {$fail} failed.\n";
exit( $fail > 0 ? 1 : 0 );
