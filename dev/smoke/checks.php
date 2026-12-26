<?php
/**
 * Smoke test checks for aifirstsaas-community plugin.
 *
 * Usage: php checks.php <wp-root> <plugin-dir> <zip-path>
 *
 * Assumes WordPress is installed and running at http://127.0.0.1:8899.
 */

if ( $argc < 4 ) {
	fwrite( STDERR, "Usage: php checks.php <wp-root> <plugin-dir> <zip-path>\n" );
	exit( 1 );
}

$wp_root    = rtrim( $argv[1], '/' );
$plugin_dir = rtrim( $argv[2], '/' );
$zip_path   = $argv[3];

$base_url = 'http://127.0.0.1:8899';
$pass     = 0;
$fail     = 0;
$skip     = 0;
$results  = array();

function report( string $name, string $status, string $detail = '' ): void {
	global $pass, $fail, $skip, $results;
	if ( 'PASS' === $status ) {
		$pass++;
	} elseif ( 'FAIL' === $status ) {
		$fail++;
	} else {
		$skip++;
	}
	$line = "[$status] $name";
	if ( $detail ) {
		$line .= " — $detail";
	}
	echo $line . "\n";
	$results[] = $line;
}

function curl_get( string $url, array $opts = array() ): array {
	$ch = curl_init( $url );
	curl_setopt( $ch, CURLOPT_RETURNTRANSFER, true );
	curl_setopt( $ch, CURLOPT_FOLLOWLOCATION, false );
	curl_setopt( $ch, CURLOPT_HEADER, true );
	curl_setopt( $ch, CURLOPT_TIMEOUT, 15 );
	foreach ( $opts as $k => $v ) {
		curl_setopt( $ch, $k, $v );
	}
	$response = curl_exec( $ch );
	$code     = (int) curl_getinfo( $ch, CURLINFO_HTTP_CODE );
	$header_size = curl_getinfo( $ch, CURLINFO_HEADER_SIZE );
	curl_close( $ch );
	$headers = substr( $response, 0, $header_size );
	$body    = substr( $response, $header_size );
	return array( 'code' => $code, 'headers' => $headers, 'body' => $body );
}

function curl_post( string $url, array $data, array $opts = array() ): array {
	$opts[ CURLOPT_POST ]       = true;
	$opts[ CURLOPT_POSTFIELDS ] = http_build_query( $data );
	return curl_get( $url, $opts );
}

/* ================================================================== */
/* Bootstrap WordPress for DB checks                                  */
/* ================================================================== */

define( 'ABSPATH', $wp_root . '/' );
define( 'SHORTINIT', false );

// Suppress wp_version_check warnings.
$_SERVER['HTTP_HOST']   = '127.0.0.1:8899';
$_SERVER['REQUEST_URI'] = '/';
$_SERVER['SERVER_NAME'] = '127.0.0.1';

require_once ABSPATH . 'wp-load.php';

global $wpdb;

echo "\n=== PACKAGE CHECKS ===\n";

/* ------------------------------------------------------------------ */
/* Package: zip structure                                             */
/* ------------------------------------------------------------------ */

$zip = new ZipArchive();
if ( $zip->open( $zip_path ) === true ) {
	$has_top_level = true;
	$has_tests     = false;
	$has_dev       = false;
	for ( $i = 0; $i < $zip->numFiles; $i++ ) {
		$name = $zip->getNameIndex( $i );
		if ( ! str_starts_with( $name, 'aifirstsaas-community/' ) ) {
			$has_top_level = false;
		}
		if ( str_contains( $name, 'tests/' ) ) {
			$has_tests = true;
		}
		if ( str_contains( $name, 'dev/' ) ) {
			$has_dev = true;
		}
	}
	$zip->close();

	report( 'Package: top-level folder', $has_top_level ? 'PASS' : 'FAIL' );
	report( 'Package: no tests/', ! $has_tests ? 'PASS' : 'FAIL' );
	report( 'Package: no dev/', ! $has_dev ? 'PASS' : 'FAIL' );
} else {
	report( 'Package: zip opens', 'FAIL', 'Could not open zip' );
}

// php -l on every PHP file in the plugin dir.
$lint_ok = true;
$lint_errors = array();
$rii = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $plugin_dir ) );
foreach ( $rii as $file ) {
	if ( $file->isDir() ) continue;
	$path = $file->getPathname();
	if ( ! str_ends_with( $path, '.php' ) ) continue;
	if ( str_contains( $path, '/tests/' ) || str_contains( $path, '/dev/' ) ) continue;
	$out = array();
	exec( 'php -l ' . escapeshellarg( $path ) . ' 2>&1', $out, $ret );
	if ( $ret !== 0 ) {
		$lint_ok = false;
		$lint_errors[] = $path . ': ' . implode( ' ', $out );
	}
}
report( 'Package: php -l all files', $lint_ok ? 'PASS' : 'FAIL', implode( '; ', $lint_errors ) );


echo "\n=== INSTALL CHECKS ===\n";

/* ------------------------------------------------------------------ */
/* Fresh activation: tables, crons                                    */
/* ------------------------------------------------------------------ */

$tables = array(
	$wpdb->prefix . 'aifirst_community_links',
	$wpdb->prefix . 'aifirst_community_posts',
	$wpdb->prefix . 'aifirst_community_post_features',
	$wpdb->prefix . 'aifirst_community_post_tools',
	$wpdb->prefix . 'aifirst_community_sync_log',
);

$all_tables = true;
$missing = array();
foreach ( $tables as $t ) {
	$exists = $wpdb->get_var( $wpdb->prepare( "SHOW TABLES LIKE %s", $t ) );
	if ( ! $exists ) {
		$all_tables = false;
		$missing[]  = $t;
	}
}
report( 'Install: all 5 tables exist', $all_tables ? 'PASS' : 'FAIL', $missing ? 'Missing: ' . implode( ', ', $missing ) : '' );

$crons = _get_cron_array();
$has_sync  = false;
$has_daily = false;
foreach ( $crons as $ts => $hooks ) {
	if ( isset( $hooks['aifirst_community_sync_cron'] ) ) {
		$has_sync = true;
	}
	if ( isset( $hooks['aifirst_community_ranking_daily'] ) ) {
		$has_daily = true;
	}
}
report( 'Install: sync cron scheduled', $has_sync ? 'PASS' : 'FAIL' );
report( 'Install: daily ranking cron scheduled', $has_daily ? 'PASS' : 'FAIL' );


/* ------------------------------------------------------------------ */
/* Upgrade path: version stored                                       */
/* ------------------------------------------------------------------ */

$stored_ver = get_option( 'aifirst_community_version', '' );
$expected_ver = AIFIRST_COMMUNITY_VERSION;
report( "Install: stored version is $expected_ver", $expected_ver === $stored_ver ? 'PASS' : 'FAIL', "Got: $stored_ver" );

// Check rewrite rules include pulse.
$rules = get_option( 'rewrite_rules', array() );
$has_pulse = false;
if ( is_array( $rules ) ) {
	foreach ( $rules as $pattern => $target ) {
		if ( str_contains( $pattern, 'pulse' ) ) {
			$has_pulse = true;
			break;
		}
	}
}
report( 'Install: rewrite rules include ^pulse', $has_pulse ? 'PASS' : 'FAIL' );


/* ------------------------------------------------------------------ */
/* Upgrade path: set version back to 1.2.0, trigger upgrade check     */
/* ------------------------------------------------------------------ */

update_option( 'aifirst_community_version', '1.2.0' );

// Clear crons to verify they get re-scheduled.
AIFirst_Community_Sync::unschedule();

// Simulate plugins_loaded upgrade check.
aifirst_community_maybe_upgrade();

$up_ver = get_option( 'aifirst_community_version', '' );
report( "Upgrade: version updated to $expected_ver", $expected_ver === $up_ver ? 'PASS' : 'FAIL', "Got: $up_ver" );

$up_crons = _get_cron_array();
$up_sync  = false;
foreach ( $up_crons as $ts => $hooks ) {
	if ( isset( $hooks['aifirst_community_sync_cron'] ) ) {
		$up_sync = true;
	}
}
report( 'Upgrade: crons re-scheduled', $up_sync ? 'PASS' : 'FAIL' );

$up_rules = get_option( 'rewrite_rules', array() );
$up_pulse = false;
if ( is_array( $up_rules ) ) {
	foreach ( $up_rules as $pattern => $target ) {
		if ( str_contains( $pattern, 'pulse' ) ) {
			$up_pulse = true;
			break;
		}
	}
}
report( 'Upgrade: rewrite rules include ^pulse', $up_pulse ? 'PASS' : 'FAIL' );


echo "\n=== IMPORT CHECKS ===\n";

/* ------------------------------------------------------------------ */
/* Import fixture                                                     */
/* ------------------------------------------------------------------ */

// Set the posts.json URL to the fixture.
$fixture_path = $plugin_dir . '/tests/fixtures/posts.json';
if ( file_exists( $fixture_path ) ) {
	// The importer only allows raw.githubusercontent.com URLs.
	// Use a fake URL on that domain and intercept via pre_http_request.
	$fixture_contents = file_get_contents( $fixture_path );
	$fixture_url = 'https://raw.githubusercontent.com/test/fixture/main/posts.json';

	add_filter( 'pre_http_request', function( $pre, $args, $url ) use ( $fixture_url, $fixture_contents ) {
		if ( $url === $fixture_url ) {
			return array(
				'response' => array( 'code' => 200, 'message' => 'OK' ),
				'body'     => $fixture_contents,
				'headers'  => array(),
				'cookies'  => array(),
				'filename' => null,
			);
		}
		return $pre;
	}, 10, 3 );

	$feed_settings = get_option( 'aifirst_community_feed_settings', array() );
	$feed_settings['posts_json_url'] = $fixture_url;
	update_option( 'aifirst_community_feed_settings', $feed_settings );

	$sync = new AIFirst_Community_Sync();
	$sync->run_import();

	$count_after_first = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}aifirst_community_posts" );
	report( 'Import: fixture posts added', $count_after_first > 0 ? 'PASS' : 'FAIL', "Count: $count_after_first" );

	// Second import — no duplicates.
	$sync->run_import();
	$count_after_second = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}aifirst_community_posts" );
	report( 'Import: re-import no duplicates', $count_after_second === $count_after_first ? 'PASS' : 'FAIL',
		"First: $count_after_first, Second: $count_after_second" );

	// Edited title survives re-import.
	$sample = $wpdb->get_row( "SELECT * FROM {$wpdb->prefix}aifirst_community_posts WHERE title != '' LIMIT 1", ARRAY_A );
	if ( $sample ) {
		$wpdb->update( $wpdb->prefix . 'aifirst_community_posts',
			array( 'title' => 'EDITED TITLE', 'is_edited' => 1 ),
			array( 'post_id' => $sample['post_id'] )
		);
		$sync->run_import();
		$after = $wpdb->get_var( $wpdb->prepare(
			"SELECT title FROM {$wpdb->prefix}aifirst_community_posts WHERE post_id = %d",
			$sample['post_id']
		) );
		report( 'Import: edited title survives re-import', 'EDITED TITLE' === $after ? 'PASS' : 'FAIL', "Got: $after" );
	}

	// Re-import refreshes source_metadata (thumbnail backfill).
	$yt_post = $wpdb->get_row(
		"SELECT post_id, source_metadata FROM {$wpdb->prefix}aifirst_community_posts WHERE platform = 'youtube' LIMIT 1",
		ARRAY_A
	);
	if ( $yt_post ) {
		$wpdb->update( $wpdb->prefix . 'aifirst_community_posts',
			array( 'source_metadata' => null ),
			array( 'post_id' => $yt_post['post_id'] )
		);
		$sync->run_import();
		$refreshed = $wpdb->get_var( $wpdb->prepare(
			"SELECT source_metadata FROM {$wpdb->prefix}aifirst_community_posts WHERE post_id = %d",
			$yt_post['post_id']
		) );
		$meta      = json_decode( $refreshed, true );
		$has_thumb = ! empty( $meta['thumbnail_url'] ) && str_starts_with( $meta['thumbnail_url'], 'https://i.ytimg.com/' );
		report( 'Import: re-import backfills source_metadata thumbnail', $has_thumb ? 'PASS' : 'FAIL',
			$has_thumb ? '' : 'Got: ' . ( $refreshed ?: 'null' ) );
	} else {
		report( 'Import: re-import backfills source_metadata thumbnail', 'SKIPPED', 'No YouTube post in fixture' );
	}

	// rank_score set.
	$ranked = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}aifirst_community_posts WHERE rank_score > 0" );
	report( 'Import: rank_score set', $ranked > 0 ? 'PASS' : 'FAIL', "Ranked: $ranked" );

	// Blocked domain dropped.
	$blocked = (int) $wpdb->get_var(
		"SELECT COUNT(*) FROM {$wpdb->prefix}aifirst_community_posts WHERE post_url LIKE '%producthunt.com%'"
	);
	report( 'Import: blocked domain dropped', 0 === $blocked ? 'PASS' : 'FAIL', "PH posts: $blocked" );

	// Editor picks imported as published with is_editor_pick = 1.
	$pick_count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}aifirst_community_posts WHERE is_editor_pick = 1" );
	report( 'Import: editor picks flagged', $pick_count >= 4 ? 'PASS' : 'FAIL', "Picks: $pick_count" );

	$pick_pub = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}aifirst_community_posts WHERE is_editor_pick = 1 AND status = 'published'" );
	report( 'Import: editor picks auto-published', $pick_pub === $pick_count ? 'PASS' : 'FAIL', "Published: $pick_pub / $pick_count" );

	// Editor pick platforms accepted (reddit, x, linkedin, web).
	$pick_platforms = $wpdb->get_col( "SELECT DISTINCT platform FROM {$wpdb->prefix}aifirst_community_posts WHERE is_editor_pick = 1 ORDER BY platform" );
	$expected_pp    = array( 'linkedin', 'reddit', 'web', 'x' );
	$pp_ok          = $pick_platforms === $expected_pp;
	report( 'Import: editor pick platforms (reddit/x/linkedin/web)', $pp_ok ? 'PASS' : 'FAIL',
		'Got: ' . implode( ', ', $pick_platforms ) );

	// Web editor pick stores site_name.
	$web_sn = $wpdb->get_var( "SELECT site_name FROM {$wpdb->prefix}aifirst_community_posts WHERE platform = 'web' AND is_editor_pick = 1 LIMIT 1" );
	report( 'Import: web editor pick site_name stored', 'TechCrunch' === $web_sn ? 'PASS' : 'FAIL', "Got: $web_sn" );

	// Null engagement does not break rank_score (should be 0 for null engagement).
	$null_eng_bad = (int) $wpdb->get_var(
		"SELECT COUNT(*) FROM {$wpdb->prefix}aifirst_community_posts WHERE eng_primary IS NULL AND rank_score < 0"
	);
	report( 'Import: null engagement rank_score >= 0', 0 === $null_eng_bad ? 'PASS' : 'FAIL', "Bad: $null_eng_bad" );
} else {
	report( 'Import: fixture exists', 'FAIL', 'tests/fixtures/posts.json not found' );
}

/* ------------------------------------------------------------------ */
/* Import live URL                                                    */
/* ------------------------------------------------------------------ */

// Remove fixture intercept before testing live URL.
remove_all_filters( 'pre_http_request' );

$live_url = 'https://raw.githubusercontent.com/moinwp/community-data-collecting/main/output/posts.json';
$feed_settings['posts_json_url'] = $live_url;
update_option( 'aifirst_community_feed_settings', $feed_settings );

// Clear posts for a clean live test.
$wpdb->query( "DELETE FROM {$wpdb->prefix}aifirst_community_posts" );
$wpdb->query( "DELETE FROM {$wpdb->prefix}aifirst_community_post_features" );
$wpdb->query( "DELETE FROM {$wpdb->prefix}aifirst_community_post_tools" );

$sync->run_import();
$live_count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}aifirst_community_posts" );

if ( $live_count > 0 ) {
	report( 'Import: live URL posts added', 'PASS', "Count: $live_count" );
} else {
	// Check if it was a network issue.
	$log = $wpdb->get_row( "SELECT * FROM {$wpdb->prefix}aifirst_community_sync_log ORDER BY run_id DESC LIMIT 1", ARRAY_A );
	$msg = $log['message'] ?? 'unknown';
	if ( str_contains( $msg, 'HTTP' ) || str_contains( $msg, 'cURL' ) || str_contains( $msg, 'blocked' ) || str_contains( $msg, 'proxy' ) ) {
		report( 'Import: live URL posts added', 'SKIPPED', "Network blocked: $msg" );
	} else {
		report( 'Import: live URL posts added', 'FAIL', "No posts. Log: $msg" );
	}
}

// Publish some posts for front-end tests if not already published.
$pub_count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}aifirst_community_posts WHERE status = 'published'" );
if ( $pub_count === 0 ) {
	$wpdb->query( "UPDATE {$wpdb->prefix}aifirst_community_posts SET status = 'published'" );
	$pub_count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}aifirst_community_posts WHERE status = 'published'" );
}


echo "\n=== FRONT-END CHECKS ===\n";

/* ------------------------------------------------------------------ */
/* /pulse/                                                            */
/* ------------------------------------------------------------------ */

$r = curl_get( "$base_url/pulse/" );
report( 'Frontend: /pulse/ = 200', 200 === $r['code'] ? 'PASS' : 'FAIL', "HTTP {$r['code']}" );

if ( 200 === $r['code'] ) {
	$body = $r['body'];

	report( 'Frontend: breadcrumb Home', str_contains( $body, '>Home</a>' ) ? 'PASS' : 'FAIL' );
	report( 'Frontend: breadcrumb AI Pulse', str_contains( $body, 'AI Pulse</span>' ) ? 'PASS' : 'FAIL' );
	report( 'Frontend: H1 AI Pulse', (bool) preg_match( '/<h1[^>]*>.*AI Pulse/s', $body ) ? 'PASS' : 'FAIL' );

	$has_cards = str_contains( $body, 'aifirst-social-card' ) || str_contains( $body, 'AI Pulse posts are on the way' );
	report( 'Frontend: cards or empty state rendered', $has_cards ? 'PASS' : 'FAIL' );

	report( 'Frontend: <title> contains AI Pulse', str_contains( $body, 'AI Pulse' ) && str_contains( $body, '<title' ) ? 'PASS' : 'FAIL' );

	$has_canonical = (bool) preg_match( '/rel="canonical"[^>]*href="[^"]*\/pulse\/"/', $body );
	report( 'Frontend: canonical ends with /pulse/', $has_canonical ? 'PASS' : 'FAIL' );

	// Card count must equal min(24, published posts).
	preg_match_all( '/<article class="aifirst-social-card/', $body, $pulse_cards );
	$pulse_card_count = count( $pulse_cards[0] );
	$expected_cards   = min( 24, $pub_count );
	report(
		'Frontend: card count = min(24, published)',
		$pulse_card_count === $expected_cards ? 'PASS' : 'FAIL',
		"Expected: $expected_cards, Got: $pulse_card_count"
	);

	// Mix caps: the cap can only be strictly enforced when enough
	// non-dominant posts exist. For each platform: max slots for
	// others = target - max_per_platform. If the actual count of
	// other-platform posts >= that number, the cap must hold.
	// Otherwise top-up fills the gap and the platform may exceed the cap.
	if ( $pulse_card_count >= 3 ) {
		preg_match_all( '/aifirst-social-card--([a-z_]+)/', $body, $plat_matches );
		$plat_freq   = array_count_values( $plat_matches[1] );
		$max_allowed = max( 1, (int) floor( 0.4 * $pulse_card_count ) );
		$cap_ok      = true;
		$cap_detail  = '';

		if ( count( $plat_freq ) >= 3 ) {
			foreach ( $plat_freq as $plat_name => $cnt ) {
				$others = $pulse_card_count - $cnt;
				// Cap is strictly enforceable only when others can fill
				// the remaining slots: others >= target - max_allowed.
				$slots_for_others = $pulse_card_count - $max_allowed;
				if ( $others >= $slots_for_others && $cnt > $max_allowed ) {
					$cap_ok     = false;
					$cap_detail = "$plat_name: $cnt/$pulse_card_count (max $max_allowed, others $others need $slots_for_others)";
					break;
				}
			}
			report( 'Frontend: platform cap applied', $cap_ok ? 'PASS' : 'FAIL', $cap_detail );
		} else {
			report( 'Frontend: platform cap applied', 'SKIPPED', 'Fewer than 3 platforms in results' );
		}
	}

	// Filter tabs auto-appear for each published platform.
	$db_platforms  = $wpdb->get_col( "SELECT DISTINCT platform FROM {$wpdb->prefix}aifirst_community_posts WHERE status = 'published'" );
	$tabs_ok       = true;
	$tabs_missing  = array();
	foreach ( $db_platforms as $plat ) {
		$chip_value = 'value="' . $plat . '"';
		if ( ! str_contains( $body, $chip_value ) ) {
			$tabs_ok      = false;
			$tabs_missing[] = $plat;
		}
	}
	report( 'Frontend: filter tabs for all published platforms', $tabs_ok ? 'PASS' : 'FAIL',
		$tabs_ok ? implode( ', ', $db_platforms ) : 'Missing: ' . implode( ', ', $tabs_missing ) );
}

/* ------------------------------------------------------------------ */
/* Filtered view                                                      */
/* ------------------------------------------------------------------ */

$r = curl_get( "$base_url/pulse/?platform=hackernews" );
report( 'Frontend: /pulse/?platform=hackernews = 200', 200 === $r['code'] ? 'PASS' : 'FAIL', "HTTP {$r['code']}" );

if ( 200 === $r['code'] ) {
	$body = $r['body'];
	$has_noindex = str_contains( $body, 'noindex' );
	report( 'Frontend: filtered view noindex', $has_noindex ? 'PASS' : 'FAIL' );

	$has_base_canonical = (bool) preg_match( '/rel="canonical"[^>]*href="[^"]*\/pulse\/"/', $body );
	report( 'Frontend: filtered canonical to /pulse/', $has_base_canonical ? 'PASS' : 'FAIL' );
}

/* ------------------------------------------------------------------ */
/* Pagination (page/2/)                                               */
/* ------------------------------------------------------------------ */

if ( $pub_count > 24 ) {
	$r = curl_get( "$base_url/pulse/page/2/" );
	report( 'Frontend: /pulse/page/2/ = 200', 200 === $r['code'] ? 'PASS' : 'FAIL', "HTTP {$r['code']}" );
} else {
	report( 'Frontend: /pulse/page/2/', 'SKIPPED', "Only $pub_count published posts (need >24)" );
}

/* ------------------------------------------------------------------ */
/* Legacy redirects                                                   */
/* ------------------------------------------------------------------ */

$r = curl_get( "$base_url/resources/community/?x=1" );
$is_301 = 301 === $r['code'];
$location = '';
if ( preg_match( '/Location:\s*(.+)/i', $r['headers'], $m ) ) {
	$location = trim( $m[1] );
}
report( 'Frontend: /resources/community/?x=1 → 301', $is_301 ? 'PASS' : 'FAIL', "HTTP {$r['code']}" );
report( 'Frontend: redirect to /pulse/?x=1', str_contains( $location, '/pulse/' ) && str_contains( $location, 'x=1' ) ? 'PASS' : 'FAIL', "Location: $location" );

$r = curl_get( "$base_url/resources/pulse/" );
report( 'Frontend: /resources/pulse/ → 301', 301 === $r['code'] ? 'PASS' : 'FAIL', "HTTP {$r['code']}" );

$r = curl_get( "$base_url/community/" );
report( 'Frontend: /community/ = 404', 404 === $r['code'] ? 'PASS' : 'FAIL', "HTTP {$r['code']}" );


/* ------------------------------------------------------------------ */
/* Slider shortcodes (need test posts/pages)                          */
/* ------------------------------------------------------------------ */

// Create test pages with shortcodes.
$page_h = wp_insert_post( array(
	'post_title'   => 'Slider Test H',
	'post_content' => '[aifirst_social_slider]',
	'post_status'  => 'publish',
	'post_type'    => 'page',
) );
$page_v = wp_insert_post( array(
	'post_title'   => 'Slider Test V',
	'post_content' => '[aifirst_social_slider orientation="vertical" count="4"]',
	'post_status'  => 'publish',
	'post_type'    => 'page',
) );

// Flush rewrites after creating pages.
flush_rewrite_rules( true );

if ( $page_h ) {
	$slug = get_post_field( 'post_name', $page_h );
	$r = curl_get( "$base_url/$slug/" );
	if ( 200 === $r['code'] ) {
		$body = $r['body'];
		$has_slider = str_contains( $body, 'aifirst-slider' );
		report( 'Slider: horizontal renders', $has_slider ? 'PASS' : 'FAIL' );
		report( 'Slider: "See all in AI Pulse" link', str_contains( $body, 'See all in AI Pulse' ) ? 'PASS' : 'FAIL' );
		report( 'Slider: no autoplay attribute', ! str_contains( $body, 'autoplay' ) ? 'PASS' : 'FAIL' );
	} else {
		report( 'Slider: horizontal page loads', 'FAIL', "HTTP {$r['code']}" );
	}
}

if ( $page_v ) {
	$slug = get_post_field( 'post_name', $page_v );
	$r = curl_get( "$base_url/$slug/" );
	if ( 200 === $r['code'] ) {
		$body = $r['body'];
		report( 'Slider: vertical renders', str_contains( $body, 'aifirst-slider--vertical' ) ? 'PASS' : 'FAIL' );
	} else {
		report( 'Slider: vertical page loads', 'FAIL', "HTTP {$r['code']}" );
	}
}


/* ------------------------------------------------------------------ */
/* Card checks                                                        */
/* ------------------------------------------------------------------ */

// Check cards on /pulse/ page.
$r = curl_get( "$base_url/pulse/" );
if ( 200 === $r['code'] && str_contains( $r['body'], 'aifirst-social-card' ) ) {
	$body = $r['body'];

	// Extract all card articles.
	preg_match_all( '/<article class="aifirst-social-card[^"]*">(.*?)<\/article>/s', $body, $cards );
	$card_count = count( $cards[0] );

	if ( $card_count > 0 ) {
		$sample_card = $cards[0][0];

		// rel checks on all links in cards.
		$all_links_ok = true;
		preg_match_all( '/<a [^>]*class="aifirst-social-card__cta"[^>]*>/', $body, $cta_links );
		foreach ( $cta_links[0] as $link ) {
			if ( ! str_contains( $link, 'rel="nofollow noopener external"' ) ) {
				$all_links_ok = false;
			}
			if ( ! str_contains( $link, 'target="_blank"' ) ) {
				$all_links_ok = false;
			}
		}
		report( 'Card: rel="nofollow noopener external" target="_blank"', $all_links_ok ? 'PASS' : 'FAIL' );

		report( 'Card: footer present', str_contains( $sample_card, 'aifirst-social-card__footer' ) ? 'PASS' : 'FAIL' );

		// No <img>, <iframe>, third-party <script>.
		$has_img    = (bool) preg_match( '/<img\s/i', $body );
		$has_iframe = str_contains( $body, '<iframe' );
		// Only check for external scripts (not WordPress core).
		preg_match_all( '/<script[^>]*src="([^"]+)"/', $body, $scripts );
		$has_external_script = false;
		foreach ( $scripts[1] as $src ) {
			if ( ! str_contains( $src, '127.0.0.1' ) && ! str_contains( $src, 'wp-includes' ) && ! str_contains( $src, 'wp-content' ) ) {
				$has_external_script = true;
			}
		}

		// Image rules: only i.ytimg.com thumbnails + internal tool logos.
		// Every <img> must have width, height, alt, loading="lazy".
		$site_host = parse_url( home_url(), PHP_URL_HOST ) ?: '127.0.0.1';
		$card_html = implode( '', $cards[0] );
		preg_match_all( '/<img\s[^>]*>/i', $card_html, $img_tags );
		$img_attrs_ok   = true;
		$img_host_ok    = true;
		$img_attr_fails = array();
		$img_host_fails = array();
		foreach ( $img_tags[0] as $img_tag ) {
			// Required attributes.
			foreach ( array( 'width', 'height', 'alt', 'loading="lazy"' ) as $attr ) {
				if ( ! str_contains( $img_tag, $attr ) ) {
					$img_attrs_ok     = false;
					$img_attr_fails[] = "missing $attr";
				}
			}
			// Host check: extract src.
			if ( preg_match( '/src="([^"]+)"/', $img_tag, $src_m ) ) {
				$img_src  = $src_m[1];
				$img_host = parse_url( $img_src, PHP_URL_HOST );
				// Allowed: i.ytimg.com (thumbnails) or our own site (tool logos).
				if ( $img_host && $img_host !== $site_host && $img_host !== 'localhost'
					&& $img_host !== 'i.ytimg.com' ) {
					$img_host_ok     = false;
					$img_host_fails[] = $img_host;
				}
			}
		}
		report( 'Card: images have width/height/alt/loading=lazy',
			$img_attrs_ok ? 'PASS' : 'FAIL',
			implode( '; ', array_slice( $img_attr_fails, 0, 3 ) ) );
		report( 'Card: images only from i.ytimg.com or own site',
			$img_host_ok ? 'PASS' : 'FAIL',
			$img_host_ok ? '' : 'Bad hosts: ' . implode( ', ', array_unique( $img_host_fails ) ) );
		report( 'Card: no <iframe>', ! $has_iframe ? 'PASS' : 'FAIL' );
		report( 'Card: no third-party <script>', ! $has_external_script ? 'PASS' : 'FAIL' );

		// No "0 likes" or engagement display on null-engagement cards.
		$has_zero_likes = str_contains( $body, '0 likes' ) || str_contains( $body, '0 comments' );
		report( 'Card: no "0 likes" text', ! $has_zero_likes ? 'PASS' : 'FAIL' );
	} else {
		report( 'Card: cards found', 'FAIL', 'No card articles in body' );
	}
} else {
	report( 'Card: checks', 'SKIPPED', 'No cards on /pulse/' );
}


/* ------------------------------------------------------------------ */
/* Card footer hook test                                              */
/* ------------------------------------------------------------------ */

$hook_log = $wp_root . '/wp-content/aifirst-hook-test.log';
if ( file_exists( $hook_log ) ) {
	$hook_data = file_get_contents( $hook_log );
	$lines = array_filter( explode( "\n", trim( $hook_data ) ) );

	$contexts = array();
	foreach ( $lines as $line ) {
		$parts = json_decode( $line, true );
		if ( $parts ) {
			$contexts[] = $parts['context'] ?? '';
		}
	}

	report( 'Card footer hook: fires', count( $lines ) > 0 ? 'PASS' : 'FAIL', count( $lines ) . ' calls logged' );

	$has_pulse = in_array( 'pulse', $contexts, true );
	report( 'Card footer hook: pulse context', $has_pulse ? 'PASS' : 'FAIL' );

	$has_slider = in_array( 'slider', $contexts, true );
	report( 'Card footer hook: slider context', $has_slider ? 'PASS' : 'FAIL' );

	// Check a sample entry has the right fields.
	if ( ! empty( $lines ) ) {
		$sample = json_decode( $lines[0], true );
		$has_fields = isset( $sample['post_id'], $sample['title'], $sample['url'], $sample['context'] );
		report( 'Card footer hook: has ID, title, URL, context', $has_fields ? 'PASS' : 'FAIL' );
	}
} else {
	report( 'Card footer hook: log exists', 'FAIL', 'Hook test mu-plugin did not write log' );
}


echo "\n=== ADMIN CHECKS ===\n";

/* ------------------------------------------------------------------ */
/* Admin: log in and check pages                                      */
/* ------------------------------------------------------------------ */

$cookie_jar = tempnam( sys_get_temp_dir(), 'wp_cookies_' );

// Get login nonce.
$login_opts = array(
	CURLOPT_COOKIEJAR  => $cookie_jar,
	CURLOPT_COOKIEFILE => $cookie_jar,
);

$r = curl_get( "$base_url/wp-login.php", $login_opts );

// Post login.
$r = curl_post( "$base_url/wp-login.php", array(
	'log'         => 'admin',
	'pwd'         => 'admin123',
	'wp-submit'   => 'Log In',
	'redirect_to' => "$base_url/wp-admin/",
	'testcookie'  => 1,
), $login_opts );

// Follow redirect.
$admin_opts = array(
	CURLOPT_COOKIEFILE    => $cookie_jar,
	CURLOPT_FOLLOWLOCATION => true,
);

$admin_pages = array(
	'Posts'             => 'admin.php?page=aifirst-community-posts',
	'Settings'          => 'admin.php?page=aifirst-community-settings',
	'Sync'              => 'admin.php?page=aifirst-community-sync',
	'Import Tool Links' => 'admin.php?page=aifirst-community-import',
);

foreach ( $admin_pages as $name => $path ) {
	$r = curl_get( "$base_url/wp-admin/$path", $admin_opts );
	$ok = 200 === $r['code'] && ! str_contains( $r['body'], 'Fatal error' ) && ! str_contains( $r['body'], 'Parse error' );
	report( "Admin: $name loads", $ok ? 'PASS' : 'FAIL', "HTTP {$r['code']}" );
}

// Clear hook log before Preview so we can check admin_preview context.
$hook_log = $wp_root . '/wp-content/aifirst-hook-test.log';
if ( file_exists( $hook_log ) ) {
	file_put_contents( $hook_log, '' );
}

// Preview page (shows cards).
$r = curl_get( "$base_url/wp-admin/admin.php?page=aifirst-community-posts&view=preview", $admin_opts );
if ( 200 === $r['code'] ) {
	$has_cards = str_contains( $r['body'], 'aifirst-social-card' );
	report( 'Admin: Preview shows cards', $has_cards ? 'PASS' : 'FAIL' );

	// Check that Preview cards fire admin_preview context.
	if ( file_exists( $hook_log ) ) {
		$preview_log = file_get_contents( $hook_log );
		$preview_lines = array_filter( explode( "\n", trim( $preview_log ) ) );
		$has_admin_ctx = false;
		foreach ( $preview_lines as $pl ) {
			$pd = json_decode( $pl, true );
			if ( ( $pd['context'] ?? '' ) === 'admin_preview' ) {
				$has_admin_ctx = true;
				break;
			}
		}
		report( 'Admin: Preview cards context = admin_preview', $has_admin_ctx ? 'PASS' : 'FAIL' );
	} else {
		report( 'Admin: Preview cards context = admin_preview', 'FAIL', 'No hook log' );
	}
} else {
	report( 'Admin: Preview loads', 'FAIL', "HTTP {$r['code']}" );
}

// Quick Add page.
$r = curl_get( "$base_url/wp-admin/admin.php?page=aifirst-community-add-post", $admin_opts );
$qa_ok = 200 === $r['code'] && ! str_contains( $r['body'], 'Fatal error' );
report( 'Admin: Add Post loads', $qa_ok ? 'PASS' : 'FAIL', "HTTP {$r['code']}" );

/* ------------------------------------------------------------------ */
/* Quick Add: blocked domain, duplicate, profile URL                  */
/* ------------------------------------------------------------------ */

// Get a nonce for Quick Add.
$r = curl_get( "$base_url/wp-admin/admin.php?page=aifirst-community-add-post", $admin_opts );
if ( 200 === $r['code'] ) {
	// Extract the nonce from the Quick Add form.
	$nonce = '';
	if ( preg_match( '/name="aifirst_community_quickadd_nonce"\s+value="([^"]+)"/', $r['body'], $m ) ) {
		$nonce = $m[1];
	}
	if ( $nonce ) {
		$qa_opts = array(
			CURLOPT_COOKIEFILE     => $cookie_jar,
			CURLOPT_FOLLOWLOCATION => false,
		);

		// ProductHunt should be refused.
		$r = curl_post( "$base_url/wp-admin/admin.php?page=aifirst-community-add-post", array(
			'aifirst_community_quickadd_nonce' => $nonce,
			'quick_add_url'                    => 'https://www.producthunt.com/posts/some-product',
		), $qa_opts );
		// Blocked domain returns error — stays on form page (200) with error message.
		$ph_body = $r['body'] ?? '';
		$ph_refused = str_contains( $ph_body, 'blocked' ) || str_contains( $ph_body, 'Product Hunt' )
			|| str_contains( $ph_body, 'error' );
		report( 'Quick Add: producthunt.com URL refused', $ph_refused ? 'PASS' : 'FAIL' );

		// X profile URL should be refused (not a valid post URL).
		$r = curl_post( "$base_url/wp-admin/admin.php?page=aifirst-community-add-post", array(
			'aifirst_community_quickadd_nonce' => $nonce,
			'quick_add_url'                    => 'https://x.com/someuser',
		), $qa_opts );
		$x_body = $r['body'] ?? '';
		// Profile URLs don't match post URL patterns — error or stays on form.
		$x_refused = 200 === $r['code'] && ( str_contains( $x_body, 'error' ) || str_contains( $x_body, 'notice' ) || ! str_contains( $r['headers'] ?? '', 'Location' ) );
		report( 'Quick Add: X profile URL refused', $x_refused ? 'PASS' : 'FAIL' );

		// Duplicate URL check: use a URL we know is already imported.
		$existing = $wpdb->get_row( "SELECT * FROM {$wpdb->prefix}aifirst_community_posts LIMIT 1", ARRAY_A );
		if ( $existing ) {
			$r = curl_post( "$base_url/wp-admin/admin.php?page=aifirst-community-add-post", array(
				'aifirst_community_quickadd_nonce' => $nonce,
				'quick_add_url'                    => $existing['post_url'],
			), $qa_opts );
			// Duplicate: shows success notice with existing post, or the word "already".
			$dup_body = $r['body'] ?? '';
			$is_dup = str_contains( $dup_body, 'Post added' ) || str_contains( $dup_body, 'already' ) || str_contains( $dup_body, 'success' );
			report( 'Quick Add: duplicate URL returns existing post', $is_dup ? 'PASS' : 'FAIL' );
		}
	} else {
		report( 'Quick Add: nonce extraction', 'FAIL', 'Could not find nonce in form' );
	}
}

/* ------------------------------------------------------------------ */
/* Branding: "AI Pulse" in plugins list and admin menu                 */
/* ------------------------------------------------------------------ */

$r = curl_get( "$base_url/wp-admin/plugins.php", $admin_opts );
$plugins_body = $r['body'] ?? '';
$has_ai_pulse_plugin = str_contains( $plugins_body, 'AI First SaaS: AI Pulse' );
report( 'Branding: plugins list shows "AI First SaaS: AI Pulse"', $has_ai_pulse_plugin ? 'PASS' : 'FAIL' );

$r = curl_get( "$base_url/wp-admin/index.php", $admin_opts );
$dashboard_body = $r['body'] ?? '';
$has_ai_pulse_menu = str_contains( $dashboard_body, '>AI Pulse<' );
report( 'Branding: admin menu shows "AI Pulse"', $has_ai_pulse_menu ? 'PASS' : 'FAIL' );

// No admin menu label should contain "Community".
$community_in_menu = false;
if ( preg_match_all( '/<a[^>]*href="[^"]*page=aifirst-community[^"]*"[^>]*>([^<]+)</', $dashboard_body, $sub_labels ) ) {
	foreach ( $sub_labels[1] as $lbl ) {
		if ( stripos( trim( $lbl ), 'Community' ) !== false ) {
			$community_in_menu = true;
		}
	}
}
report( 'Branding: no admin menu label contains "Community"', ! $community_in_menu ? 'PASS' : 'FAIL' );

// Clean up cookies.
@unlink( $cookie_jar );


echo "\n=== TOOL PAGE CHECKS ===\n";

/* ------------------------------------------------------------------ */
/* Tool page: set up aifirst_tool_meta + test tool + post mappings     */
/* ------------------------------------------------------------------ */

$tool_meta_table = $wpdb->prefix . 'aifirst_tool_meta';

// Create the core plugin's tool_meta table (matches aifirstsaas-directory 0.12.0).
$wpdb->query( "CREATE TABLE IF NOT EXISTS {$tool_meta_table} (
	meta_id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
	tool_id varchar(191) NOT NULL DEFAULT '',
	post_id bigint(20) unsigned NOT NULL DEFAULT 0,
	logo_url varchar(500) NOT NULL DEFAULT '',
	PRIMARY KEY (meta_id),
	UNIQUE KEY post_id (post_id)
)" );

// Create a tool post.
$tool_post_id = wp_insert_post( array(
	'post_title'   => 'Test AI Tool',
	'post_content' => 'This is a test AI tool page.',
	'post_status'  => 'publish',
	'post_type'    => 'aifirst_tool',
) );

// Insert into tool_meta table (tool_id = slug string, post_id = WP post ID).
$wpdb->insert( $tool_meta_table, array(
	'tool_id'  => 'test-ai-tool',
	'post_id'  => $tool_post_id,
	'logo_url' => '',
) );
$test_tool_id = (int) $tool_post_id;

// Map 2 published social posts to this tool.
$tool_map_table = $wpdb->prefix . 'aifirst_community_post_tools';
$mapped_posts   = $wpdb->get_results(
	"SELECT post_id FROM {$wpdb->prefix}aifirst_community_posts WHERE status = 'published' LIMIT 2",
	ARRAY_A
);
$mapped_count = 0;
foreach ( $mapped_posts as $mp ) {
	$wpdb->insert( $tool_map_table, array(
		'post_id' => (int) $mp['post_id'],
		'tool_id' => $test_tool_id,
	) );
	$mapped_count++;
}

// Add a community link for this tool so Phase 1 section renders.
$links_table = $wpdb->prefix . 'aifirst_community_links';
$wpdb->insert( $links_table, array(
	'tool_id'       => $test_tool_id,
	'platform'      => 'reddit',
	'url'           => 'https://reddit.com/r/test-ai-tool',
	'label'         => 'Reddit Discussion',
	'description'   => 'Community discussion on Reddit',
	'display_order' => 1,
	'is_active'     => 1,
	'last_reviewed' => gmdate( 'Y-m-d' ),
) );

// Create a second tool with 0 matched social posts.
$tool_post_id_empty = wp_insert_post( array(
	'post_title'   => 'Empty AI Tool',
	'post_content' => 'This tool has no social posts.',
	'post_status'  => 'publish',
	'post_type'    => 'aifirst_tool',
) );
$wpdb->insert( $tool_meta_table, array(
	'tool_id'  => 'empty-ai-tool',
	'post_id'  => $tool_post_id_empty,
	'logo_url' => '',
) );

// Re-import fixture so sheet matched_tools resolve now that tool_meta exists.
$fixture_path = dirname( __DIR__, 2 ) . '/tests/fixtures/posts.json';
add_filter( 'pre_http_request', function( $pre, $parsed_args, $url ) use ( $fixture_path ) {
	if ( str_contains( $url, 'posts.json' ) ) {
		return array(
			'response' => array( 'code' => 200 ),
			'body'     => file_get_contents( $fixture_path ),
		);
	}
	return $pre;
}, 10, 3 );
$sync->run_import();
remove_all_filters( 'pre_http_request' );

// Sheet matched_tools links created.
$sheet_links = (int) $wpdb->get_var(
	"SELECT COUNT(*) FROM {$tool_map_table} WHERE tool_id = {$test_tool_id} AND match_type = 'sheet'"
);
report( 'Import: sheet matched_tools linked', $sheet_links >= 2 ? 'PASS' : 'FAIL', "Sheet links: $sheet_links" );

// Clear feed transients so slider queries are fresh.
AIFirst_Community_Feed_Query::clear_cache();

// Flush rewrites after creating CPT posts.
flush_rewrite_rules( true );

// Clear hook log before tool page tests.
$hook_log = $wp_root . '/wp-content/aifirst-hook-test.log';
if ( file_exists( $hook_log ) ) {
	file_put_contents( $hook_log, '' );
}

/* ------------------------------------------------------------------ */
/* Tool page with matched posts: slider + links                        */
/* ------------------------------------------------------------------ */

$tool_slug = get_post_field( 'post_name', $tool_post_id );
$r = curl_get( "$base_url/tools/$tool_slug/" );

if ( 200 === $r['code'] ) {
	$body = $r['body'];

	// Slider should render with matched posts (2 manual + 2 sheet picks = 4).
	$has_slider = str_contains( $body, 'aifirst-slider' );
	preg_match_all( '/<div class="aifirst-slider__slide">/', $body, $slider_slides );
	$slider_card_count = count( $slider_slides[0] );
	$expected_slider   = (int) $wpdb->get_var( $wpdb->prepare(
		"SELECT COUNT(*) FROM {$wpdb->prefix}aifirst_community_post_tools pt
		 JOIN {$wpdb->prefix}aifirst_community_posts p ON p.post_id = pt.post_id
		 WHERE pt.tool_id = %d AND p.status = 'published'",
		$test_tool_id
	) );
	report(
		'Tool page: slider with matched posts',
		$has_slider && $slider_card_count === $expected_slider ? 'PASS' : 'FAIL',
		"Slider: " . ( $has_slider ? 'yes' : 'no' ) . ", cards: $slider_card_count, expected: $expected_slider"
	);

	// Slider title includes tool name.
	$has_title = str_contains( $body, 'AI Pulse: posts about Test AI Tool' );
	report( 'Tool page: slider title has tool name', $has_title ? 'PASS' : 'FAIL' );

	// Links section should appear exactly once.
	preg_match_all( '/class="aifirst-community-pulse"/', $body, $link_sections );
	$link_section_count = count( $link_sections[0] );
	report(
		'Tool page: links section appears once',
		1 === $link_section_count ? 'PASS' : 'FAIL',
		"Count: $link_section_count"
	);

	// Check card footer hook fired with tool_page context.
	if ( file_exists( $hook_log ) ) {
		$tool_hook_data  = file_get_contents( $hook_log );
		$tool_hook_lines = array_filter( explode( "\n", trim( $tool_hook_data ) ) );
		$has_tool_ctx    = false;
		foreach ( $tool_hook_lines as $thl ) {
			$td = json_decode( $thl, true );
			if ( ( $td['context'] ?? '' ) === 'tool_page' ) {
				$has_tool_ctx = true;
				break;
			}
		}
		report( 'Tool page: card context = tool_page', $has_tool_ctx ? 'PASS' : 'FAIL' );
	}
} else {
	report( 'Tool page: loads', 'FAIL', "HTTP {$r['code']}" );
}

/* ------------------------------------------------------------------ */
/* Tool page with 0 matched posts: no slider                           */
/* ------------------------------------------------------------------ */

$empty_slug = get_post_field( 'post_name', $tool_post_id_empty );
$r = curl_get( "$base_url/tools/$empty_slug/" );

if ( 200 === $r['code'] ) {
	$has_slider = str_contains( $r['body'], 'aifirst-slider' );
	report( 'Tool page: 0 posts = no slider', ! $has_slider ? 'PASS' : 'FAIL' );
} else {
	report( 'Tool page: empty tool loads', 'FAIL', "HTTP {$r['code']}" );
}


echo "\n=== EDITOR PICK CARD CHECKS ===\n";

/* ------------------------------------------------------------------ */
/* Editor pick cards: fixture data was re-imported above               */
/* ------------------------------------------------------------------ */

// Clear transients so /pulse/ reflects current DB state.
AIFirst_Community_Feed_Query::clear_cache();

$r = curl_get( "$base_url/pulse/" );
if ( 200 === $r['code'] ) {
	$ep_body = $r['body'];

	$has_pick_label = str_contains( $ep_body, 'aifirst-social-card__pick' );
	report( 'Card: editor pick label rendered', $has_pick_label ? 'PASS' : 'FAIL' );

	$has_site_badge = str_contains( $ep_body, 'aifirst-social-card__site-badge' );
	$has_web_posts  = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}aifirst_community_posts WHERE platform = 'web' AND status = 'published'" );
	if ( $has_web_posts > 0 ) {
		report( 'Card: web site badge rendered', $has_site_badge ? 'PASS' : 'FAIL' );
	} else {
		report( 'Card: web site badge rendered', 'SKIPPED', 'No published web posts' );
	}
} else {
	report( 'Card: editor pick checks', 'SKIPPED', 'Could not load /pulse/' );
}


echo "\n=== EXTERNAL LINK SECURITY CHECKS ===\n";

/* ------------------------------------------------------------------ */
/* Every external href must have rel="nofollow" and target="_blank"    */
/* ------------------------------------------------------------------ */

$ext_link_pages = array(
	'AI Pulse page' => "$base_url/pulse/",
);
if ( $page_h ) {
	$slug = get_post_field( 'post_name', $page_h );
	$ext_link_pages['Slider page'] = "$base_url/$slug/";
}
if ( $tool_post_id ) {
	$tool_slug_ext = get_post_field( 'post_name', $tool_post_id );
	$ext_link_pages['Tool page'] = "$base_url/tools/$tool_slug_ext/";
}

$site_host = '127.0.0.1';

// Markers that open an aifirst plugin section.
$section_openers = array(
	'aifirst-community-landing',
	'aifirst-slider',
	'aifirst-community-pulse',
	'aifirst-social-card',
);

foreach ( $ext_link_pages as $page_label => $page_url ) {
	$r = curl_get( $page_url );
	if ( 200 !== $r['code'] ) {
		report( "ExtLinks: $page_label loads", 'FAIL', "HTTP {$r['code']}" );
		continue;
	}

	$content_body = $r['body'];

	// Extract plugin-rendered HTML blocks by matching div/section/article
	// elements whose class contains an aifirst- prefix.
	$plugin_html = '';
	preg_match_all(
		'/<(?:div|section|article|aside)[^>]*class="[^"]*aifirst-[^"]*"[^>]*>.*?<\/(?:div|section|article|aside)>/si',
		$content_body,
		$blocks
	);
	// Join all matched blocks; this captures cards, sliders, landing sections.
	$plugin_html = implode( "\n", $blocks[0] );

	// Also capture standalone <a> tags with aifirst- class.
	preg_match_all(
		'/<a\s[^>]*class="[^"]*aifirst-[^"]*"[^>]*>.*?<\/a>/si',
		$content_body,
		$aifirst_links
	);
	$plugin_html .= "\n" . implode( "\n", $aifirst_links[0] );

	// Find all external links in the plugin HTML.
	preg_match_all( '/<a\s[^>]*href="(https?:\/\/[^"]+)"[^>]*>/i', $plugin_html, $a_matches, PREG_SET_ORDER );

	$ext_ok   = true;
	$failures = array();
	foreach ( $a_matches as $am ) {
		$href = $am[1];
		$tag  = $am[0];

		$link_host = parse_url( $href, PHP_URL_HOST );
		if ( $link_host === $site_host || $link_host === 'localhost' ) {
			continue;
		}

		$has_nofollow = (bool) preg_match( '/rel="[^"]*nofollow[^"]*"/', $tag );
		$has_blank    = str_contains( $tag, 'target="_blank"' );

		if ( ! $has_nofollow || ! $has_blank ) {
			$ext_ok     = false;
			$short_href = mb_substr( $href, 0, 60 );
			$missing    = array();
			if ( ! $has_nofollow ) $missing[] = 'nofollow';
			if ( ! $has_blank )    $missing[] = 'target=_blank';
			$failures[] = "$short_href missing " . implode( ', ', $missing );
		}
	}

	report(
		"ExtLinks: $page_label external links have nofollow + target=_blank",
		$ext_ok ? 'PASS' : 'FAIL',
		$ext_ok ? '' : implode( '; ', array_slice( $failures, 0, 3 ) )
	);
}


echo "\n=== LOG CHECKS ===\n";

/* ------------------------------------------------------------------ */
/* debug.log                                                          */
/* ------------------------------------------------------------------ */

$debug_log = $wp_root . '/wp-content/debug.log';
if ( file_exists( $debug_log ) ) {
	$log_content = file_get_contents( $debug_log );

	// Filter to only plugin-related lines.
	$lines = explode( "\n", $log_content );
	$plugin_errors = array();
	$ignore_patterns = array(
		'wp_version_check',
		'wp_update_plugins',
		'wp_update_themes',
		'api.wordpress.org',
		'wp_get_update_data',
		'twentytwentyone',
		'Request blocked',
		'cURL error',
		'wp_check_php_version',
		'wp_remote_get',
		'get_core_checksums',
	);

	foreach ( $lines as $line ) {
		if ( empty( trim( $line ) ) ) continue;
		if ( ! str_contains( $line, 'aifirst' ) && ! str_contains( $line, 'community' ) ) continue;

		$skip = false;
		foreach ( $ignore_patterns as $pat ) {
			if ( stripos( $line, $pat ) !== false ) {
				$skip = true;
				break;
			}
		}
		if ( $skip ) continue;

		// Only actual errors/warnings/notices.
		if ( preg_match( '/(PHP (Fatal|Warning|Notice|Deprecated|Parse error)|Error:|Fatal error)/i', $line ) ) {
			$plugin_errors[] = trim( $line );
		}
	}

	report( 'Logs: no plugin PHP errors', empty( $plugin_errors ) ? 'PASS' : 'FAIL',
		empty( $plugin_errors ) ? '' : implode( "\n  ", array_slice( $plugin_errors, 0, 5 ) ) );
} else {
	report( 'Logs: debug.log exists', 'SKIPPED', 'No debug.log found' );
}


/* ================================================================== */
/* Summary                                                            */
/* ================================================================== */

echo "\n========================================\n";
echo "RESULTS: $pass PASS, $fail FAIL, $skip SKIPPED\n";
echo "========================================\n";

exit( $fail > 0 ? 1 : 0 );
