#!/usr/bin/env bash
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "$0")" && pwd)"
PLUGIN_DIR="$(cd "$SCRIPT_DIR/../.." && pwd)"
WORK_DIR="/tmp/smoke-$$"
WP_ROOT="$WORK_DIR/wordpress"
PORT=8899

echo "=== aifirstsaas-community smoke test ==="
echo "Plugin dir: $PLUGIN_DIR"
echo "Work dir:   $WORK_DIR"
echo ""

cleanup() {
    echo ""
    echo "--- Cleaning up ---"
    # Kill the PHP server if running.
    if [[ -n "${PHP_PID:-}" ]] && kill -0 "$PHP_PID" 2>/dev/null; then
        kill "$PHP_PID" 2>/dev/null || true
        wait "$PHP_PID" 2>/dev/null || true
    fi
    # Remove work dir.
    rm -rf "$WORK_DIR"
    echo "Done."
}
trap cleanup EXIT

mkdir -p "$WORK_DIR"

# ---------------------------------------------------------------
# 1. Get WordPress
# ---------------------------------------------------------------
echo "--- Cloning WordPress ---"
git clone --depth 1 https://github.com/WordPress/WordPress "$WP_ROOT" 2>&1 | tail -1

# ---------------------------------------------------------------
# 2. SQLite database integration
# ---------------------------------------------------------------
echo "--- Setting up SQLite database ---"
git clone --depth 1 https://github.com/WordPress/sqlite-database-integration "$WORK_DIR/sqlite-di" 2>&1 | tail -1

# Copy the plugin subdirectory (cp -rL to resolve symlinks).
cp -rL "$WORK_DIR/sqlite-di/packages/plugin-sqlite-database-integration" \
    "$WP_ROOT/wp-content/plugins/sqlite-database-integration"

# Create db.php from the copy template.
SQLITE_PLUGIN_DIR="$WP_ROOT/wp-content/plugins/sqlite-database-integration"
DB_COPY="$SQLITE_PLUGIN_DIR/db.copy"

if [[ -f "$DB_COPY" ]]; then
    sed \
        -e "s|{SQLITE_IMPLEMENTATION_FOLDER_PATH}|$SQLITE_PLUGIN_DIR|g" \
        -e "s|{SQLITE_PLUGIN}|sqlite-database-integration/load.php|g" \
        "$DB_COPY" > "$WP_ROOT/wp-content/db.php"
    echo "db.php created."
else
    echo "ERROR: db.copy not found at $DB_COPY"
    exit 1
fi

# ---------------------------------------------------------------
# 3. wp-config.php
# ---------------------------------------------------------------
echo "--- Writing wp-config.php ---"
cat > "$WP_ROOT/wp-config.php" <<'WPCONFIG'
<?php
define( 'DB_NAME', 'wp' );
define( 'DB_USER', '' );
define( 'DB_PASSWORD', '' );
define( 'DB_HOST', '' );
define( 'DB_CHARSET', 'utf8' );
define( 'DB_COLLATE', '' );

$table_prefix = 'wp_';

define( 'AUTH_KEY',         'smoke-test-key-1' );
define( 'SECURE_AUTH_KEY',  'smoke-test-key-2' );
define( 'LOGGED_IN_KEY',    'smoke-test-key-3' );
define( 'NONCE_KEY',        'smoke-test-key-4' );
define( 'AUTH_SALT',        'smoke-test-salt-1' );
define( 'SECURE_AUTH_SALT', 'smoke-test-salt-2' );
define( 'LOGGED_IN_SALT',   'smoke-test-salt-3' );
define( 'NONCE_SALT',       'smoke-test-salt-4' );

define( 'WP_DEBUG', true );
define( 'WP_DEBUG_LOG', __DIR__ . '/wp-content/debug.log' );
define( 'WP_DEBUG_DISPLAY', false );
define( 'DISABLE_WP_CRON', true );
define( 'WP_HOME', 'http://127.0.0.1:8899' );
define( 'WP_SITEURL', 'http://127.0.0.1:8899' );

if ( ! defined( 'ABSPATH' ) ) {
    define( 'ABSPATH', __DIR__ . '/' );
}

require_once ABSPATH . 'wp-settings.php';
WPCONFIG

echo "wp-config.php written."

# ---------------------------------------------------------------
# 4. Symlink the plugin
# ---------------------------------------------------------------
echo "--- Linking plugin ---"
ln -s "$PLUGIN_DIR" "$WP_ROOT/wp-content/plugins/aifirstsaas-community"

# ---------------------------------------------------------------
# 5. TLS mu-plugin for sandbox proxy
# ---------------------------------------------------------------
echo "--- Adding TLS CA mu-plugin ---"
mkdir -p "$WP_ROOT/wp-content/mu-plugins"

CA_BUNDLE="/root/.ccr/ca-bundle.crt"
if [[ -f "$CA_BUNDLE" ]]; then
    cat > "$WP_ROOT/wp-content/mu-plugins/smoke-tls.php" <<TLSPHP
<?php
// Dev-only: point WP HTTP at system CA bundle for sandbox proxy.
add_filter( 'http_request_args', function( \$args ) {
    \$args['sslcertificates'] = '$CA_BUNDLE';
    return \$args;
}, 1 );
TLSPHP
    echo "TLS CA mu-plugin installed."
else
    echo "WARN: No CA bundle found at $CA_BUNDLE — HTTPS may fail."
fi

# ---------------------------------------------------------------
# 6. Card footer hook test mu-plugin
# ---------------------------------------------------------------
cat > "$WP_ROOT/wp-content/mu-plugins/smoke-hook-test.php" <<'HOOKPHP'
<?php
// Dev-only: log aifirst_community_card_footer calls.
add_action( 'aifirst_community_card_footer', function( $post_id, $title, $post_url, $post, $context ) {
    $log = WP_CONTENT_DIR . '/aifirst-hook-test.log';
    $entry = json_encode( array(
        'post_id' => $post_id,
        'title'   => $title,
        'url'     => $post_url,
        'has_row' => is_array( $post ) || is_object( $post ),
        'context' => $context,
    ) ) . "\n";
    file_put_contents( $log, $entry, FILE_APPEND | LOCK_EX );
}, 10, 5 );
HOOKPHP
echo "Footer hook test mu-plugin installed."

# ---------------------------------------------------------------
# 6b. Tool CPT mu-plugin (simulates core directory plugin)
# ---------------------------------------------------------------
cat > "$WP_ROOT/wp-content/mu-plugins/smoke-tool-cpt.php" <<'CPTPHP'
<?php
// Dev-only: register aifirst_tool CPT to test tool page integration.
add_action( 'init', function() {
    register_post_type( 'aifirst_tool', array(
        'public'      => true,
        'has_archive' => false,
        'rewrite'     => array( 'slug' => 'tools' ),
        'supports'    => array( 'title', 'editor' ),
        'label'       => 'AI Tools',
    ) );
}, 5 );

// Simulate the core template's action hook on tool single pages.
add_filter( 'the_content', function( $content ) {
    if ( ! is_singular( 'aifirst_tool' ) || ! in_the_loop() ) {
        return $content;
    }
    global $wpdb;
    $post_id = get_the_ID();
    $table   = $wpdb->prefix . 'aifirst_tool_meta';
    $slug    = $wpdb->get_var( $wpdb->prepare(
        "SELECT tool_id FROM {$table} WHERE post_id = %d LIMIT 1", $post_id
    ) );
    ob_start();
    do_action( 'aifirst_after_expert_take', $slug ?: '', $post_id );
    return $content . ob_get_clean();
}, 99 );
CPTPHP
echo "Tool CPT mu-plugin installed."

# ---------------------------------------------------------------
# 7. Install WordPress
# ---------------------------------------------------------------
echo "--- Installing WordPress ---"
php "$SCRIPT_DIR/install-wp.php" "$WP_ROOT"

# ---------------------------------------------------------------
# 8. Activate the plugin
# ---------------------------------------------------------------
echo "--- Activating plugin ---"
php -r "
define('ABSPATH', '$WP_ROOT/');
\$_SERVER['HTTP_HOST'] = '127.0.0.1:8899';
\$_SERVER['REQUEST_URI'] = '/';
\$_SERVER['SERVER_NAME'] = '127.0.0.1';
require_once ABSPATH . 'wp-load.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';
\$result = activate_plugin('aifirstsaas-community/aifirstsaas-community.php');
if (is_wp_error(\$result)) {
    echo 'Activation FAILED: ' . \$result->get_error_message() . PHP_EOL;
    exit(1);
}
echo 'Plugin activated.' . PHP_EOL;
// Flush rewrites.
flush_rewrite_rules(true);
echo 'Rewrites flushed.' . PHP_EOL;
"

# ---------------------------------------------------------------
# 9. Build release zip
# ---------------------------------------------------------------
echo "--- Building release zip ---"
ZIP_PATH="$WORK_DIR/aifirstsaas-community.zip"
cd /home/user
rm -f "$ZIP_PATH"
zip -r "$ZIP_PATH" aifirstsaas-community/ \
    -x "aifirstsaas-community/.git/*" \
    -x "aifirstsaas-community/.github/*" \
    -x "aifirstsaas-community/tests/*" \
    -x "aifirstsaas-community/dev/*" \
    -x "aifirstsaas-community/node_modules/*" \
    -x "aifirstsaas-community/.DS_Store" \
    -x "aifirstsaas-community/*.log" \
    -x "aifirstsaas-community/.claude/*" \
    -x "aifirstsaas-community/CLAUDE.md" \
    -x "aifirstsaas-community/.gitignore" \
    > /dev/null 2>&1
echo "Zip built: $ZIP_PATH"

# ---------------------------------------------------------------
# 10. Start PHP built-in server
# ---------------------------------------------------------------
echo "--- Starting PHP server on port $PORT ---"
php -S 127.0.0.1:$PORT -t "$WP_ROOT" "$SCRIPT_DIR/router.php" > "$WORK_DIR/server.log" 2>&1 &
PHP_PID=$!

# Wait for server to be ready.
for i in $(seq 1 15); do
    if curl -s -o /dev/null http://127.0.0.1:$PORT/ 2>/dev/null; then
        echo "Server ready (PID $PHP_PID)."
        break
    fi
    sleep 1
done

if ! kill -0 "$PHP_PID" 2>/dev/null; then
    echo "ERROR: PHP server failed to start."
    cat "$WORK_DIR/server.log"
    exit 1
fi

# ---------------------------------------------------------------
# 11. Run checks
# ---------------------------------------------------------------
echo ""
echo "=== Running checks ==="
echo ""

php "$SCRIPT_DIR/checks.php" "$WP_ROOT" "$PLUGIN_DIR" "$ZIP_PATH"
EXIT_CODE=$?

# Show debug.log if any failures.
if [[ $EXIT_CODE -ne 0 ]] && [[ -f "$WP_ROOT/wp-content/debug.log" ]]; then
    echo ""
    echo "--- debug.log (last 50 lines) ---"
    tail -50 "$WP_ROOT/wp-content/debug.log"
fi

exit $EXIT_CODE
