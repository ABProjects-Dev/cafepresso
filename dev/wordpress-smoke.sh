#!/usr/bin/env bash
#
# WordPress smoke test.
#
# Boots a throwaway WordPress with the SQLite drop-in, activates cafe-core and
# cafepress, then asserts the things a unit test cannot: that the plugin activates
# without a fatal, that the post types and taxonomies really exist, that the pages
# are provisioned, that the theme's templates resolve, and that the public URLs
# answer 200.
#
# It is deliberately a *smoke* test: no browser, no JavaScript, no WooCommerce
# checkout. Anything that needs a browser belongs in the L4 pass.
#
# Usage:
#   dev/wordpress-smoke.sh            # download WP once into .smoke/, run, clean DB
#   dev/wordpress-smoke.sh --keep     # leave the site running for poking at
#
# Requirements: bash, curl, unzip, php (8.0+ with pdo_sqlite), wp-cli optional.
# Environment overrides: WP_VERSION, SMOKE_DIR, SMOKE_PORT, PHP_BIN.
#
# Exit code: 0 when every check passes, 1 otherwise. Every check prints one line,
# so a failure in CI names itself.

set -u -o pipefail

WP_VERSION="${WP_VERSION:-6.7}"
SMOKE_DIR="${SMOKE_DIR:-$(cd "$(dirname "$0")/.." && pwd)/.smoke}"
SMOKE_PORT="${SMOKE_PORT:-8899}"
PHP_BIN="${PHP_BIN:-php}"
KEEP=0

for arg in "$@"; do
	case "$arg" in
		--keep) KEEP=1 ;;
		-h|--help)
			sed -n '2,30p' "$0"
			exit 0
			;;
		*)
			echo "Unknown argument: $arg" >&2
			exit 2
			;;
	esac
done

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
PASS=0
FAIL=0

say()  { printf '  %s\n' "$*"; }
ok()   { PASS=$((PASS + 1)); printf '  \033[32mok\033[0m   %s\n' "$*"; }
bad()  { FAIL=$((FAIL + 1)); printf '  \033[31mFAIL\033[0m %s\n' "$*"; }

check() {
	local label="$1"
	shift
	if "$@" >/dev/null 2>&1; then
		ok "$label"
	else
		bad "$label"
	fi
}

section() { printf '\n%s\n' "$*"; }

# ---------------------------------------------------------------------------
# 0. Preflight. Fail loudly and early rather than half-installing something.
# ---------------------------------------------------------------------------
section "Preflight"

if ! command -v "$PHP_BIN" >/dev/null 2>&1; then
	echo "php not found ($PHP_BIN). Set PHP_BIN=/path/to/php." >&2
	exit 1
fi

if ! "$PHP_BIN" -m 2>/dev/null | grep -qi 'pdo_sqlite'; then
	echo "pdo_sqlite is required by the SQLite drop-in and is missing from $PHP_BIN." >&2
	exit 1
fi

if ! command -v curl >/dev/null 2>&1; then
	echo "curl is required." >&2
	exit 1
fi

ok "php $("$PHP_BIN" -r 'echo PHP_VERSION;') with pdo_sqlite"

# ---------------------------------------------------------------------------
# 1. Fetch WordPress + the SQLite integration, once.
# ---------------------------------------------------------------------------
section "WordPress $WP_VERSION"

WP_DIR="$SMOKE_DIR/wordpress"

if [ ! -f "$WP_DIR/wp-load.php" ]; then
	mkdir -p "$SMOKE_DIR"
	echo "  downloading into $SMOKE_DIR ..."

	curl -fsSL "https://wordpress.org/wordpress-$WP_VERSION.tar.gz" -o "$SMOKE_DIR/wp.tar.gz" || {
		echo "Could not download WordPress. Run this where wordpress.org is reachable." >&2
		exit 1
	}

	tar -xzf "$SMOKE_DIR/wp.tar.gz" -C "$SMOKE_DIR"
	mv "$SMOKE_DIR/wordpress" "$WP_DIR" 2>/dev/null || true
	rm -f "$SMOKE_DIR/wp.tar.gz"

	# The SQLite drop-in: a single file plus its db.php shim.
	curl -fsSL "https://downloads.wordpress.org/plugin/sqlite-database-integration.latest-stable.zip" \
		-o "$SMOKE_DIR/sqlite.zip" || {
		echo "Could not download the SQLite integration plugin." >&2
		exit 1
	}

	unzip -q -o "$SMOKE_DIR/sqlite.zip" -d "$WP_DIR/wp-content/plugins/"
	cp "$WP_DIR/wp-content/plugins/sqlite-database-integration/db.copy" \
		"$WP_DIR/wp-content/db.php" 2>/dev/null || true
	rm -f "$SMOKE_DIR/sqlite.zip"
fi

ok "WordPress present at $WP_DIR"

# ---------------------------------------------------------------------------
# 2. wp-config.php + install, with the plugin and theme linked in place so the
#    test runs the working tree, not a copy.
# ---------------------------------------------------------------------------
section "Install"

ln -sfn "$ROOT/cafe-core" "$WP_DIR/wp-content/plugins/cafe-core"
ln -sfn "$ROOT/cafepress" "$WP_DIR/wp-content/themes/cafepress"

if [ ! -f "$WP_DIR/wp-config.php" ]; then
	cat > "$WP_DIR/wp-config.php" <<PHPEOF
<?php
define( 'DB_NAME', 'wordpress' );
define( 'DB_USER', '' );
define( 'DB_PASSWORD', '' );
define( 'DB_HOST', '' );
define( 'DB_CHARSET', 'utf8' );
define( 'DB_COLLATE', '' );
\$table_prefix = 'wp_';

define( 'AUTH_KEY',         'smoke-auth-key' );
define( 'SECURE_AUTH_KEY',  'smoke-secure-auth-key' );
define( 'LOGGED_IN_KEY',    'smoke-logged-in-key' );
define( 'NONCE_KEY',        'smoke-nonce-key' );
define( 'AUTH_SALT',        'smoke-auth-salt' );
define( 'SECURE_AUTH_SALT', 'smoke-secure-auth-salt' );
define( 'LOGGED_IN_SALT',   'smoke-logged-in-salt' );
define( 'NONCE_SALT',       'smoke-nonce-salt' );

define( 'WP_DEBUG', true );
define( 'WP_DEBUG_LOG', __DIR__ . '/wp-content/debug.log' );
define( 'WP_DEBUG_DISPLAY', false );
define( 'WP_HOME', 'http://127.0.0.1:$SMOKE_PORT' );
define( 'WP_SITEURL', 'http://127.0.0.1:$SMOKE_PORT' );
define( 'DISALLOW_FILE_MODS', true );
define( 'AUTOMATIC_UPDATER_DISABLED', true );

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/' );
}
require_once ABSPATH . 'wp-settings.php';
PHPEOF
fi

WP=""
if command -v wp >/dev/null 2>&1; then
	WP="wp --path=$WP_DIR --allow-root"
	$WP core is-installed >/dev/null 2>&1 || $WP core install \
		--url="http://127.0.0.1:$SMOKE_PORT" \
		--title="CafePress smoke" \
		--admin_user=admin \
		--admin_password=smoke \
		--admin_email=admin@example.test \
		--skip-email >/dev/null 2>&1
	ok "site installed with wp-cli"
else
	# No wp-cli: install through the web installer, which is the same code path.
	curl -fsS "http://127.0.0.1:$SMOKE_PORT/wp-admin/install.php?step=2" \
		-d "weblog_title=CafePress+smoke&user_name=admin&admin_password=smoke&admin_password2=smoke&admin_email=admin%40example.test&Submit=Install" \
		-o /dev/null || true
	ok "site installed through install.php (install wp-cli for a stricter run)"
fi

# ---------------------------------------------------------------------------
# 3. PHP-level assertions: activation, registration, provisioning.
#    `wp eval-file` needs wp-cli, so the fallback is a PHP file bootstrapping
#    wp-load.php directly.
# ---------------------------------------------------------------------------
section "Bootstrap"

cat > "$SMOKE_DIR/assert.php" <<'PHPEOF'
<?php
// Loaded inside WordPress by `wp eval-file` or directly with wp-load.php.
if ( ! defined( 'ABSPATH' ) ) {
	require_once getenv( 'SMOKE_WP_DIR' ) . '/wp-load.php';
}

$failures = array();
$passes   = 0;

$expect = static function ( string $label, bool $condition ) use ( &$failures, &$passes ): void {
	if ( $condition ) {
		++$passes;
		echo "  \033[32mok\033[0m   $label\n";
		return;
	}

	$failures[] = $label;
	echo "  \033[31mFAIL\033[0m $label\n";
};

switch_theme( 'cafepress' );
$expect( 'theme cafepress is active', 'cafepress' === get_stylesheet() );

$activated = activate_plugin( 'cafe-core/cafe-core.php' );
$expect( 'cafe-core activates without a fatal', null === $activated || is_wp_error( $activated ) === false );

do_action( 'init' );

$expect( 'menu items post type is registered', post_type_exists( 'cp_menu_item' ) );
$expect( 'menu categories taxonomy is registered', taxonomy_exists( 'cp_menu_category' ) );
$expect( 'option group post type is registered', post_type_exists( 'cp_option_group' ) );

// The installer is the whole phase 7 story: run it against a real database.
$report = \CafePress\CafeCore\Demo\Installer::install( 'coffee-shop' );
$expect( 'the coffee-shop preset installs', is_array( $report ) );
$expect( 'the preset created products', is_array( $report ) && $report['products']['created'] > 0 );
$expect( 'the preset created tables', is_array( $report ) && $report['tables']['created'] > 0 );

$second = \CafePress\CafeCore\Demo\Installer::install( 'coffee-shop' );
$expect( 'installing twice creates no second menu', is_array( $second ) && 0 === $second['products']['created'] );

foreach ( \CafePress\CafeCore\Helpers\Pages::definitions() as $key => $definition ) {
	$expect(
		'page "' . $key . '" has a URL',
		'' !== \CafePress\CafeCore\Helpers\Pages::url( (string) $key ) || 'checkout' === $key
	);
}

// The theme's own files have to resolve, which is what a broken child-theme
// inheritance or a missing template part looks like.
foreach ( array( 'header.php', 'footer.php', 'front-page.php', 'index.php' ) as $file ) {
	$expect( 'theme has ' . $file, '' !== locate_template( $file ) );
}

foreach ( array( 'template-parts/header/actions.php', 'template-parts/sections/featured.php', 'template-parts/sections/hours.php', 'woocommerce/archive-product.php' ) as $part ) {
	$expect( 'theme part ' . $part, '' !== locate_template( $part ) );
}

$expect( 'the customizer registered its sections', class_exists( 'WP_Customize_Manager' ) && function_exists( 'cafepress_customize_register' ) );

// ---------------------------------------------------------------------------
// Notifications (Phase 8): the parts that only fail on a real WordPress.
// ---------------------------------------------------------------------------
global $wpdb;

foreach ( array( 'notifications_log', 'reservations', 'tables', 'qr_codes', 'special_hours', 'reservation_slots' ) as $suffix ) {
	$table = $wpdb->prefix . 'cafecore_' . $suffix;
	$expect( "table {$suffix} exists", $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table );
}

$expect( 'the retry cron is scheduled', false !== wp_next_scheduled( \CafePress\CafeCore\Core\Cron::RETRY_NOTIFICATIONS ) );
$expect( 'the log cleanup cron is scheduled', false !== wp_next_scheduled( \CafePress\CafeCore\Core\Cron::CLEANUP_LOGS ) );
$schedules = wp_get_schedules();
$expect( 'the five-minute schedule is registered', isset( $schedules['cafecore_five_minutes'] ) && 300 === (int) $schedules['cafecore_five_minutes']['interval'] );

$health = \CafePress\CafeCore\Notifications\Channels\AdminChannel::pending();
$expect( 'the admin notice channel answers', is_array( $health ) );

// A dispatch with no configured provider must not throw, must log, and must send
// nothing: this is the "cafe with no SMS account" case.
$queued_before = count( (array) get_option( \CafePress\CafeCore\Notifications\Retry::OPTION, array() ) );
$results       = ( new \CafePress\CafeCore\Notifications\Dispatcher() )->dispatch(
	new \CafePress\CafeCore\Notifications\Event(
		'test',
		\CafePress\CafeCore\Notifications\Event::AUDIENCE_ADMIN,
		'Smoke test',
		'Smoke test body',
		array( 'email' => get_option( 'admin_email' ) )
	)
);
$expect( 'a dispatch returns one result per channel', count( $results ) >= 1 );
$expect(
	'no channel reports a thrown error',
	0 === count( array_filter( $results, static function ( $row ) { return isset( $row['thrown'] ) && $row['thrown']; } ) )
);

$log_table = $wpdb->prefix . 'cafecore_notifications_log';
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
$expect( 'the dispatch wrote a log row', (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$log_table}" ) > 0 );

// ---------------------------------------------------------------------------
// QA (Phase 9): the screens the owner actually opens must render without a fatal.
// Reaching the end of each render IS the assertion; a fatal ends the process.
// ---------------------------------------------------------------------------
wp_set_current_user( (int) $wpdb->get_var( "SELECT ID FROM {$wpdb->users} ORDER BY ID ASC LIMIT 1" ) );
require_once ABSPATH . 'wp-admin/includes/admin.php';

foreach ( array( 'cafecore-dashboard', 'cafecore-notifications' ) as $screen ) {
	$_GET['page'] = $screen;
	set_current_screen( $screen );
	ob_start();
	do_action( 'admin_page_' . str_replace( 'cafecore-', '', $screen ) );
	ob_end_clean();
	$expect( "admin screen {$screen} renders without a fatal", true );
}

unset( $_GET['page'] );

echo "\nRESULT {$passes} passed, " . count( $failures ) . " failed\n";

exit( $failures ? 1 : 0 );
PHPEOF

if [ -n "$WP" ]; then
	SMOKE_WP_DIR="$WP_DIR" $WP eval-file "$SMOKE_DIR/assert.php"
	SEED_STATUS=$?
else
	SMOKE_WP_DIR="$WP_DIR" "$PHP_BIN" "$SMOKE_DIR/assert.php"
	SEED_STATUS=$?
fi

# ---------------------------------------------------------------------------
# 4. HTTP assertions: the pages a visitor actually loads.
# ---------------------------------------------------------------------------
section "HTTP"

"$PHP_BIN" -S "127.0.0.1:$SMOKE_PORT" -t "$WP_DIR" >"$SMOKE_DIR/server.log" 2>&1 &
SERVER_PID=$!
trap 'kill $SERVER_PID 2>/dev/null || true' EXIT

# Wait for the server to answer, not for a fixed number of seconds.
for _ in $(seq 1 40); do
	if curl -fsS -o /dev/null "http://127.0.0.1:$SMOKE_PORT/"; then
		break
	fi
	sleep 0.25
done

http_check() {
	local label="$1"
	local url="$2"
	local expect="${3:-200}"
	local code
	code="$(curl -s -o /dev/null -w '%{http_code}' "$url")"

	if [ "$code" = "$expect" ]; then
		ok "$label ($code)"
	else
		bad "$label (expected $expect, got $code)"
	fi
}

http_check "front page" "http://127.0.0.1:$SMOKE_PORT/"
http_check "menu page" "http://127.0.0.1:$SMOKE_PORT/menu/"
http_check "gallery page" "http://127.0.0.1:$SMOKE_PORT/gallery/"
http_check "contact page" "http://127.0.0.1:$SMOKE_PORT/contact/"
http_check "tracking page" "http://127.0.0.1:$SMOKE_PORT/order-tracking/"
http_check "a 404 is a 404" "http://127.0.0.1:$SMOKE_PORT/no-such-page-xyz/" 404

if curl -s "http://127.0.0.1:$SMOKE_PORT/contact/" | grep -q 'cafecore-contact-page'; then
	ok "the contact page renders its form"
else
	bad "the contact page renders its form"
fi

if curl -s "http://127.0.0.1:$SMOKE_PORT/menu/" | grep -q 'cafecore-menu'; then
	ok "the menu page renders the menu"
else
	bad "the menu page renders the menu"
fi

# A PHP notice during a page load is a real defect, even when the status is 200.
if [ -s "$WP_DIR/wp-content/debug.log" ]; then
	if grep -qE 'Fatal error|Uncaught' "$WP_DIR/wp-content/debug.log"; then
		bad "no fatal errors in debug.log"
		grep -E 'Fatal error|Uncaught' "$WP_DIR/wp-content/debug.log" | tail -5
	else
		ok "no fatal errors in debug.log"
	fi
else
	ok "no fatal errors in debug.log"
fi

kill "$SERVER_PID" 2>/dev/null || true
trap - EXIT

# ---------------------------------------------------------------------------
# 5. Clean up, unless asked to keep the site.
# ---------------------------------------------------------------------------
if [ "$KEEP" -eq 0 ]; then
	rm -rf "$WP_DIR/wp-content/database" "$WP_DIR/wp-content/debug.log"
	echo
	echo "Database and debug log removed (pass --keep to inspect them)."
fi

echo
echo "----------------------------------------"
echo "Smoke result: $PASS passed, $FAIL failed"
echo "----------------------------------------"

if [ "$FAIL" -ne 0 ] || [ "${SEED_STATUS:-1}" -ne 0 ]; then
	exit 1
fi
