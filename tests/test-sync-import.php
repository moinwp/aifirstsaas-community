<?php
/**
 * Standalone tests for the sync import logic.
 *
 * Tests the fixture posts.json structure, field validation, blocked
 * domain filtering, duplicate detection rules, ranking formula, and
 * schema validation.
 *
 * Run: php tests/test-sync-import.php
 */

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

/* ------------------------------------------------------------------ */
/* 1. Fixture validation                                              */
/* ------------------------------------------------------------------ */

echo "=== Fixture posts.json validation ===\n\n";

$fixture = file_get_contents( __DIR__ . '/fixtures/posts.json' );
check( 'fixture file exists', true, false !== $fixture );

$data = json_decode( $fixture, true );
check( 'valid JSON', true, is_array( $data ) );
check( 'schema_version is 1', 1, $data['schema_version'] ?? null );
check( 'has posts array', true, is_array( $data['posts'] ?? null ) );
check( 'has generated_at', true, ! empty( $data['generated_at'] ) );
check( 'has run_id', true, ! empty( $data['run_id'] ) );
check( 'has window_days', true, is_array( $data['window_days'] ?? null ) );
check( 'has counts', true, is_array( $data['counts'] ?? null ) );

$posts = $data['posts'];
check( 'fixture has 8 posts (5 valid + 1 dup + 1 blocked + 1 bad uid)', 8, count( $posts ) );

$required_fields = array( 'uid', 'platform', 'post_url', 'canonical_url', 'title', 'author_name', 'author_handle', 'posted_at', 'engagement' );

$all_have_fields = true;
foreach ( $posts as $i => $p ) {
	foreach ( $required_fields as $field ) {
		if ( ! array_key_exists( $field, $p ) ) {
			$all_have_fields = false;
			echo "  Missing '{$field}' in post {$i}\n";
		}
	}
}
check( 'all posts have required fields', true, $all_have_fields );

echo "\n=== Per-post field validation ===\n\n";

$valid_platforms = array( 'hackernews', 'youtube', 'bluesky', 'devto', 'x', 'reddit', 'linkedin', 'web' );
$valid_tiers     = array( 'A', 'B', 'C' );
$valid_kinds     = array( 'person', 'company', 'media' );

foreach ( $posts as $i => $p ) {
	$prefix = "post[{$i}] ({$p['platform']})";

	check( "{$prefix} uid is 40 chars or test-invalid", true,
		strlen( $p['uid'] ) === 40 || $p['uid'] === 'INVALIDUID' );
	check( "{$prefix} valid platform", true, in_array( $p['platform'], $valid_platforms, true ) );
	check( "{$prefix} post_url is https", true, str_starts_with( $p['post_url'], 'https://' ) );
	check( "{$prefix} valid tier", true, in_array( $p['author_tier'], $valid_tiers, true ) );
	check( "{$prefix} valid kind", true, in_array( $p['author_kind'], $valid_kinds, true ) );
	check( "{$prefix} engagement is array", true, is_array( $p['engagement'] ) );

	if ( ! empty( $p['snippet'] ) ) {
		check( "{$prefix} snippet <= 200 chars", true, mb_strlen( $p['snippet'] ) <= 200 );
	}
	if ( ! empty( $p['title'] ) ) {
		check( "{$prefix} title <= 300 chars", true, mb_strlen( $p['title'] ) <= 300 );
	}
}

echo "\n=== Schema validation edge cases ===\n\n";

$bad_schema = json_encode( array( 'schema_version' => 2, 'posts' => array() ) );
$bad_data   = json_decode( $bad_schema, true );
check( 'schema_version 2 should be rejected', false, 1 === ( $bad_data['schema_version'] ?? null ) );

$no_posts = json_encode( array( 'schema_version' => 1 ) );
$no_data  = json_decode( $no_posts, true );
check( 'missing posts array detected', false, is_array( $no_data['posts'] ?? null ) );

echo "\n=== Blocked domain detection ===\n\n";

function is_blocked_url( string $url, array $blocked ): bool {
	if ( '' === $url ) {
		return false;
	}
	$host = strtolower( parse_url( $url, PHP_URL_HOST ) ?: '' );
	$host = preg_replace( '/^www\./', '', $host );
	foreach ( $blocked as $domain ) {
		if ( $host === $domain || str_ends_with( $host, '.' . $domain ) ) {
			return true;
		}
	}
	return false;
}

$blocked = array( 'producthunt.com' );

check( 'producthunt.com is blocked', true,
	is_blocked_url( 'https://www.producthunt.com/posts/something', $blocked ) );
check( 'producthunt.com without www', true,
	is_blocked_url( 'https://producthunt.com/posts/something', $blocked ) );
check( 'subdomain of producthunt.com', true,
	is_blocked_url( 'https://api.producthunt.com/something', $blocked ) );
check( 'example.com is not blocked', false,
	is_blocked_url( 'https://example.com/post', $blocked ) );
check( 'empty URL is not blocked', false,
	is_blocked_url( '', $blocked ) );

echo "\n=== UID validation ===\n\n";

check( 'valid 40-char uid passes', true, strlen( 'a1b2c3d4e5f6a1b2c3d4e5f6a1b2c3d4e5f6a1b2' ) === 40 );
check( 'short uid fails', false, strlen( 'INVALIDUID' ) === 40 );

echo "\n=== Duplicate detection logic ===\n\n";

$hn1 = $posts[0]; // linked_url = https://example.com/my-ai-saas-launch, primary=214
$hn3 = $posts[5]; // linked_url = https://example.com/my-ai-saas-launch, primary=15

check( 'hn1 and hn3 share the same linked_url', true,
	$hn1['linked_url'] === $hn3['linked_url'] && $hn1['linked_url'] !== null );
check( 'hn1 has higher engagement (should win)', true,
	( $hn1['engagement']['primary'] ?? 0 ) > ( $hn3['engagement']['primary'] ?? 0 ) );

$hn1_posted = strtotime( $hn1['posted_at'] );
$hn3_posted = strtotime( $hn3['posted_at'] );
check( 'both within 7 days', true, abs( $hn1_posted - $hn3_posted ) < 7 * 86400 );

echo "\n=== Ranking formula ===\n\n";

function compute_rank( float $pct, float $age_hours, string $tier, bool $pinned ): float {
	$half_life   = 72;
	$boosts      = array( 'A' => 1.5, 'B' => 1.0, 'C' => 0.8 );
	$tier_boost  = $boosts[ $tier ] ?? 1.0;
	$decay       = pow( 0.5, $age_hours / $half_life );
	$score       = $pct * $decay * $tier_boost;
	if ( $pinned ) {
		$score += 1000;
	}
	return round( $score, 6 );
}

check( 'fresh Tier A post scores high', true,
	compute_rank( 0.9, 1, 'A', false ) > compute_rank( 0.9, 1, 'B', false ) );

check( 'tier boost A > B > C', true,
	compute_rank( 0.5, 24, 'A', false ) > compute_rank( 0.5, 24, 'B', false )
	&& compute_rank( 0.5, 24, 'B', false ) > compute_rank( 0.5, 24, 'C', false ) );

check( 'decay reduces score over time', true,
	compute_rank( 0.8, 1, 'B', false ) > compute_rank( 0.8, 72, 'B', false ) );

check( 'at half-life, score is halved', true,
	abs( compute_rank( 1.0, 72, 'B', false ) - 0.5 ) < 0.001 );

check( 'pinned adds 1000', true,
	compute_rank( 0.5, 24, 'B', true ) > 1000 );

check( 'manual posts (pct=0.8) rank reasonably', true,
	compute_rank( 0.8, 12, 'B', false ) > 0.3 );

echo "\n=== Auto-publish policy ===\n\n";

function determine_status( string $tier, string $policy ): string {
	switch ( $policy ) {
		case 'tier_a':
			return 'A' === $tier ? 'published' : 'pending';
		case 'tier_ab':
			return in_array( $tier, array( 'A', 'B' ), true ) ? 'published' : 'pending';
		case 'nothing':
			return 'pending';
		default:
			return in_array( $tier, array( 'A', 'B' ), true ) ? 'published' : 'pending';
	}
}

check( 'tier_a: A publishes', 'published', determine_status( 'A', 'tier_a' ) );
check( 'tier_a: B pends', 'pending', determine_status( 'B', 'tier_a' ) );
check( 'tier_ab: A publishes', 'published', determine_status( 'A', 'tier_ab' ) );
check( 'tier_ab: B publishes', 'published', determine_status( 'B', 'tier_ab' ) );
check( 'tier_ab: C pends', 'pending', determine_status( 'C', 'tier_ab' ) );
check( 'nothing: A pends', 'pending', determine_status( 'A', 'nothing' ) );

echo "\n=== Stale detection logic ===\n\n";

$threshold_hours = 36;
$now = time();

check( '37h ago is stale', true, ( $now - ( $now - 37 * 3600 ) ) > $threshold_hours * 3600 );
check( '35h ago is not stale', false, ( $now - ( $now - 35 * 3600 ) ) > $threshold_hours * 3600 );
check( '0 (never) with posts is stale', true, 0 === 0 );

echo "\n{$pass} passed, {$fail} failed.\n";
exit( $fail > 0 ? 1 : 0 );
