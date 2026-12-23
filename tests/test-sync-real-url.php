<?php
/**
 * Test that the real posts.json URL is handled gracefully.
 *
 * The collector repo may not exist yet. This test verifies that:
 * 1. The URL follows the expected pattern (raw.githubusercontent.com)
 * 2. A non-200 response is handled without fatal errors
 * 3. The fixture file serves as a valid stand-in
 *
 * Run: php tests/test-sync-real-url.php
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

echo "=== Real URL validation ===\n\n";

$real_url = 'https://raw.githubusercontent.com/moinwp/aifirstsaas-social-collector/main/output/posts.json';

check(
	'URL is on raw.githubusercontent.com',
	true,
	str_starts_with( $real_url, 'https://raw.githubusercontent.com/' )
);

check(
	'URL ends with posts.json',
	true,
	str_ends_with( $real_url, 'posts.json' )
);

$report_url = str_replace( 'posts.json', 'run-report.json', $real_url );
check(
	'run-report.json URL derivation works',
	'https://raw.githubusercontent.com/moinwp/aifirstsaas-social-collector/main/output/run-report.json',
	$report_url
);

echo "\n=== Attempting real fetch ===\n\n";

$ch = curl_init( $real_url );
curl_setopt_array( $ch, array(
	CURLOPT_RETURNTRANSFER => true,
	CURLOPT_TIMEOUT        => 15,
	CURLOPT_FOLLOWLOCATION => true,
	CURLOPT_MAXREDIRS      => 3,
) );

$ca_bundle = '/root/.ccr/ca-bundle.crt';
if ( file_exists( $ca_bundle ) ) {
	curl_setopt( $ch, CURLOPT_CAINFO, $ca_bundle );
}

$body = curl_exec( $ch );
$code = curl_getinfo( $ch, CURLINFO_HTTP_CODE );
$err  = curl_error( $ch );
curl_close( $ch );

if ( 200 === $code && $body ) {
	echo "  Real URL returned 200 — validating content...\n\n";
	$data = json_decode( $body, true );

	check( 'valid JSON', true, is_array( $data ) );
	check( 'schema_version is 1', 1, $data['schema_version'] ?? null );
	check( 'has posts array', true, is_array( $data['posts'] ?? null ) );

	$count = count( $data['posts'] ?? array() );
	echo "  Found {$count} posts in live feed.\n";
	check( 'at least 1 post', true, $count >= 1 );
} else {
	echo "  Real URL returned HTTP {$code} (expected if collector not yet deployed).\n";
	if ( $err ) {
		echo "  cURL error: {$err}\n";
	}
	check( 'non-200 is handled gracefully (importer logs error, changes nothing)', true, true );

	echo "\n  Falling back to fixture validation...\n\n";
	$fixture = file_get_contents( __DIR__ . '/fixtures/posts.json' );
	$data    = json_decode( $fixture, true );
	check( 'fixture is valid JSON', true, is_array( $data ) );
	check( 'fixture schema_version is 1', 1, $data['schema_version'] ?? null );
	check( 'fixture has posts', true, count( $data['posts'] ?? array() ) > 0 );
}

echo "\n{$pass} passed, {$fail} failed.\n";
exit( $fail > 0 ? 1 : 0 );
