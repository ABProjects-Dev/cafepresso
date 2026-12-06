#!/usr/bin/env bash
#
# WordPress smoke test.
#
# Boots a throwaway WordPress with SQLite, Hello Elementor and a small
# WooCommerce stand-in, then asserts plugin activation, plugin-owned templates,
# menu/product integration and public routes without CafePress's former theme.
#
# It is deliberately a *smoke* test: no browser, no JavaScript, no WooCommerce
# checkout. Anything that needs a browser belongs in the L4 pass.
#
# Usage:
#   dev/wordpress-smoke.sh            # download WP once into .smoke/, run, clean DB
#   dev/wordpress-smoke.sh --keep     # leave the site running for poking at
#
# Requirements: bash, curl, php (8.0+ with pdo_sqlite). wp-cli and unzip are
# optional: without them the site is installed through wp_install() and the
# archives are unpacked by PHP's ZipArchive. WordPress itself comes from
# codeload.github.com, so the script runs where wordpress.org is unreachable.
# Environment overrides: WP_VERSION, SMOKE_DIR, SMOKE_PORT, PHP_BIN, WP_MIRROR.
#
# Exit code: 0 when every check passes, 1 otherwise. Every check prints one line,
# so a failure in CI names itself.

set -u -o pipefail

WP_VERSION="${WP_VERSION:-6.7}"
WP_MIRROR="${WP_MIRROR:-https://codeload.github.com}"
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

if ! "$PHP_BIN" -r 'exit(extension_loaded("pdo_sqlite") ? 0 : 1);' 2>/dev/null; then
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

# Guard on the SQLite drop-in, not just wp-load.php: a run that died between the
# two downloads used to leave a WordPress that could never connect to anything.
if [ ! -f "$WP_DIR/wp-load.php" ] || [ ! -f "$WP_DIR/wp-content/db.php" ]; then
	mkdir -p "$SMOKE_DIR"
	echo "  downloading WordPress $WP_VERSION ..."

	# wordpress.org is filtered on plenty of networks (and on this project's own
	# build box). GitHub serves the same release, tagged in the WordPress repo.
	curl -fsSL "$WP_MIRROR/WordPress/WordPress/tar.gz/refs/tags/$WP_VERSION" \
		-o "$SMOKE_DIR/wp.tar.gz" || {
		echo "Could not download WordPress. Set WP_MIRROR or fetch $WP_VERSION by hand." >&2
		exit 1
	}

	tar -xzf "$SMOKE_DIR/wp.tar.gz" -C "$SMOKE_DIR" || {
		echo "Could not unpack WordPress." >&2
		exit 1
	}
	rm -rf "$WP_DIR"
	mv "$SMOKE_DIR/WordPress-$WP_VERSION" "$WP_DIR"
	rm -f "$SMOKE_DIR/wp.tar.gz"

	# The SQLite drop-in: a single directory, copied to wp-content/db.php.
	mkdir -p "$WP_DIR/wp-content/plugins"

	echo "  downloading the SQLite drop-in ..."
	curl -fsSL "$WP_MIRROR/WordPress/sqlite-database-integration/zip/refs/heads/main" \
		-o "$SMOKE_DIR/sqlite.zip" || {
		echo "Could not download the SQLite integration plugin." >&2
		exit 1
	}

	if command -v unzip >/dev/null 2>&1; then
		unzip -q -o "$SMOKE_DIR/sqlite.zip" -d "$WP_DIR/wp-content/plugins/"
	else
		"$PHP_BIN" -r '
			$zip = new ZipArchive();
			if ( true !== $zip->open( $argv[1] ) ) { exit( 1 ); }
			$zip->extractTo( $argv[2] );
			$zip->close();
		' "$SMOKE_DIR/sqlite.zip" "$WP_DIR/wp-content/plugins/"
	fi

	if [ -f "$WP_DIR/wp-content/plugins/sqlite-database-integration-main/db.copy" ]; then
		mv "$WP_DIR/wp-content/plugins/sqlite-database-integration-main" \
			"$WP_DIR/wp-content/plugins/sqlite-database-integration"
	fi

	cp "$WP_DIR/wp-content/plugins/sqlite-database-integration/db.copy" \
		"$WP_DIR/wp-content/db.php" 2>/dev/null || true
	rm -f "$SMOKE_DIR/sqlite.zip"
fi

ok "WordPress present at $WP_DIR"

# ---------------------------------------------------------------------------
# 2. wp-config.php + install, with the plugin linked in place so the test runs
#    the working tree, not a copy. Hello Elementor is fetched as the active theme.
# ---------------------------------------------------------------------------
section "Install"

ln -sfn "$ROOT/cafepresso" "$WP_DIR/wp-content/plugins/cafepresso"

# This throwaway site may be reused from the old two-package smoke. Ensure its
# retired theme is not left installed and accidentally masks a dependency.
rm -rf "$WP_DIR/wp-content/themes/cafepress"

HELLO_DIR="$WP_DIR/wp-content/themes/hello-elementor"
if [ ! -f "$HELLO_DIR/style.css" ]; then
	mkdir -p "$WP_DIR/wp-content/themes"
	echo "  downloading Hello Elementor ..."
	curl -fsSL "$WP_MIRROR/elementor/hello-theme/tar.gz/refs/heads/main" -o "$SMOKE_DIR/hello-elementor.tar.gz" || {
		echo "Could not download Hello Elementor from codeload.github.com." >&2
		exit 1
	}
	tar -xzf "$SMOKE_DIR/hello-elementor.tar.gz" -C "$SMOKE_DIR" || {
		echo "Could not unpack Hello Elementor." >&2
		exit 1
	}
	rm -rf "$HELLO_DIR"
	mv "$SMOKE_DIR/hello-theme-main" "$HELLO_DIR"
	rm -f "$SMOKE_DIR/hello-elementor.tar.gz"
fi

# A small WooCommerce stand-in exercises the dependency and linked-product API
# without downloading or shipping WooCommerce into the smoke environment.
mkdir -p "$WP_DIR/wp-content/plugins/woocommerce"
cat > "$WP_DIR/wp-content/plugins/woocommerce/woocommerce.php" <<'PHPEOF'
<?php
/**
 * Plugin Name: WooCommerce
 * Version: 9.0.0
 */
class WooCommerce {}

class CafePresso_Smoke_WC_Product {
	public function get_id() { return 9001; }
	public function get_type() { return 'simple'; }
	public function get_status() { return 'publish'; }
	public function get_meta( $key, $single = true ) { return ''; }
	public function get_name() { return 'Live Woo product'; }
	public function get_short_description() { return 'Read from WooCommerce.'; }
	public function get_description() { return 'Long description.'; }
	public function get_price() { return '3.50'; }
	public function get_regular_price() { return '4.50'; }
	public function is_on_sale() { return true; }
	public function is_in_stock() { return true; }
	public function is_purchasable() { return true; }
	public function get_image_id() { return 0; }
}

function wc_get_product( $product_id ) {
	return 9001 === (int) $product_id ? new CafePresso_Smoke_WC_Product() : null;
}

function wc_get_products( $args = array() ) {
	return array( new CafePresso_Smoke_WC_Product() );
}

function get_woocommerce_currency() {
	return 'EUR';
}
PHPEOF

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

# The install itself runs through wp_install(): the same function the browser
# installer calls, so no wp-cli is needed and the SQLite drop-in is exercised on
# the path a real site takes. WP_INSTALLING stops wp-load.php redirecting to
# /wp-admin/install.php before the tables exist.
cat > "$SMOKE_DIR/install.php" <<'PHPEOF'
<?php
// SMOKE_WP_DIR is exported by the caller; quoting the heredoc keeps PHP's own
// $variables out of bash's hands.
define( 'WP_INSTALLING', true );
require getenv( 'SMOKE_WP_DIR' ) . '/wp-load.php';
require ABSPATH . 'wp-admin/includes/upgrade.php';

if ( ! is_blog_installed() ) {
	$result = wp_install( 'CafePresso smoke', 'admin', 'admin@example.test', true, '', 'smoke-pass' );
	echo 'installed user_id=' . $result['user_id'] . "\n";
} else {
	echo "already installed\n";
}

echo 'version=' . get_bloginfo( 'version' ) . "\n";
exit( is_blog_installed() ? 0 : 1 );
PHPEOF

if [ -f "$WP_DIR/wp-content/database/.ht.sqlite" ]; then
	rm -f "$WP_DIR/wp-content/database/.ht.sqlite"
fi

if SMOKE_WP_DIR="$WP_DIR" "$PHP_BIN" "$SMOKE_DIR/install.php"; then
	ok "site installed through wp_install()"
else
	bad "site installed through wp_install()"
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

// wp-cli loads the admin includes; a plain wp-load.php run does not, and
// activate_plugin()/switch_theme() live there.
require_once ABSPATH . 'wp-admin/includes/plugin.php';
require_once ABSPATH . 'wp-admin/includes/theme.php';

$blocked = activate_plugin( 'cafepresso/cafepresso.php' );
$expect( 'CafePresso refuses activation without WooCommerce', is_wp_error( $blocked ) && ! is_plugin_active( 'cafepresso/cafepresso.php' ) );

$woo_activated = activate_plugin( 'woocommerce/woocommerce.php' );
$expect( 'WooCommerce dependency activates', null === $woo_activated || ! is_wp_error( $woo_activated ) );

switch_theme( 'hello-elementor' );
$expect( 'Hello Elementor is the active theme', 'hello-elementor' === get_stylesheet() );
$expect( 'the retired CafePress theme is not installed', ! is_dir( WP_CONTENT_DIR . '/themes/cafepress' ) );

$activated = activate_plugin( 'cafepresso/cafepresso.php' );
$expect( 'CafePresso activates with WooCommerce under Hello Elementor', null === $activated || is_wp_error( $activated ) === false );

do_action( 'init' );

$expect( 'menu items post type is registered', post_type_exists( 'cp_menu_item' ) );
$expect( 'menu categories taxonomy is registered', taxonomy_exists( 'cp_menu_category' ) );
$expect( 'option group post type is registered', post_type_exists( 'cp_option_group' ) );

// Boot completeness (Phase 9). A module name that resolves to a class which does
// not exist is skipped silently by design, so the only way to notice is to ask
// what was skipped. This is the assertion that catches the `Admin\Admin::class`
// typo class of bug on a real site.
$expect( 'every module in the boot list loaded', array() === \CafePresso\CafeCore\Core\Diagnostics::problems() );

global $shortcode_tags;
$expect( 'the front-end shortcodes are registered', isset( $shortcode_tags['cafecore_menu'], $shortcode_tags['cafecore_contact_form'], $shortcode_tags['cafecore_gallery'], $shortcode_tags['cafecore_order_tracking'] ) );
$expect( 'the admin screens are registered', function_exists( 'cafecore_admin_menu' ) || has_action( 'admin_menu' ) );

// The installer is the whole phase 7 story: run it against a real database.
$report = \CafePresso\CafeCore\Demo\Installer::install( 'coffee-shop' );
$expect( 'the coffee-shop preset installs', is_array( $report ) );
$expect( 'the preset created products', is_array( $report ) && $report['products']['created'] > 0 );
$expect( 'the preset created tables', is_array( $report ) && $report['tables']['created'] > 0 );

$second = \CafePresso\CafeCore\Demo\Installer::install( 'coffee-shop' );
$expect( 'installing twice creates no second menu', is_array( $second ) && 0 === $second['products']['created'] );

$linked_menu_id = wp_insert_post(
	array(
		'post_type'   => \CafePresso\CafeCore\Products\ProductPostType::POST_TYPE,
		'post_status' => 'publish',
		'post_title'  => 'Local menu placeholder',
	)
);
update_post_meta( $linked_menu_id, \CafePresso\CafeCore\Products\ProductMeta::WC_PRODUCT_ID, 9001 );
$linked_item  = \CafePresso\CafeCore\Frontend\Menu::normalize( get_post( $linked_menu_id ) );
$linked_price = \CafePresso\CafeCore\Products\PriceResolver::base_price( $linked_menu_id );
$expect( 'linked menu uses WooCommerce product name', 'Live Woo product' === $linked_item['name'] );
$expect( 'linked menu uses WooCommerce sale and regular prices', 3.5 === $linked_item['price'] && 4.5 === $linked_item['regular'] );
$expect( 'linked menu availability follows WooCommerce stock', true === $linked_item['available'] );
$expect( 'linked menu price resolver uses the WooCommerce price', 3.5 === $linked_price['price'] && true === $linked_price['on_sale'] );

foreach ( \CafePresso\CafeCore\Helpers\Pages::definitions() as $key => $definition ) {
	$expect(
		'page "' . $key . '" has a URL',
		'' !== \CafePresso\CafeCore\Helpers\Pages::url( (string) $key ) || 'checkout' === $key
	);
}

// Page wrappers now ship with the plugin and are selected by the plugin's
// template_include filters, so a theme switch must not remove these routes.
foreach ( array( 'page-menu.php', 'page-reservations.php', 'page-checkout.php' ) as $file ) {
	$expect( 'plugin-owned template ' . $file, is_readable( CAFECORE_DIR . 'templates/' . $file ) );
}
$template_hooks = isset( $GLOBALS['wp_filter']['template_include']->callbacks ) ? $GLOBALS['wp_filter']['template_include']->callbacks : array();
$plugin_template_registered = false;
foreach ( $template_hooks as $callbacks ) {
	foreach ( $callbacks as $entry ) {
		$callback = $entry['function'];
		if ( is_array( $callback ) && is_object( $callback[0] ) && $callback[0] instanceof \CafePresso\CafeCore\Frontend\Menu && 'template' === $callback[1] ) {
			$plugin_template_registered = true;
		}
	}
}
$expect( 'menu wrapper is registered independently of the active theme', $plugin_template_registered );

// ---------------------------------------------------------------------------
// Notifications (Phase 8): the parts that only fail on a real WordPress.
// ---------------------------------------------------------------------------
global $wpdb;

// SHOW TABLES is MySQL-only, so ask the table itself: a SELECT against a
// missing table is exactly what "the installer never ran" looks like.
foreach ( array( 'notifications_log', 'reservations', 'tables', 'qr_codes', 'special_hours', 'reservation_slots' ) as $suffix ) {
	$table            = $wpdb->prefix . 'cafecore_' . $suffix;
	$wpdb->last_error = '';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );
	$expect( "table {$suffix} exists", '' === (string) $wpdb->last_error );
}

$expect( 'the retry cron is scheduled', false !== wp_next_scheduled( \CafePresso\CafeCore\Core\Cron::RETRY_NOTIFICATIONS ) );
$expect( 'the log cleanup cron is scheduled', false !== wp_next_scheduled( \CafePresso\CafeCore\Core\Cron::CLEANUP_LOGS ) );
$schedules = wp_get_schedules();
$expect( 'the five-minute schedule is registered', isset( $schedules['cafecore_five_minutes'] ) && 300 === (int) $schedules['cafecore_five_minutes']['interval'] );

$health = \CafePresso\CafeCore\Notifications\Channels\AdminChannel::pending();
$expect( 'the admin notice channel answers', is_array( $health ) );

// A dispatch with no configured provider must not throw, must log, and must send
// nothing: this is the "cafe with no SMS account" case.
$queued_before = count( (array) get_option( \CafePresso\CafeCore\Notifications\Retry::OPTION, array() ) );
$log_table     = $wpdb->prefix . 'cafecore_notifications_log';
$rows_before   = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$log_table}" );
$results       = ( new \CafePresso\CafeCore\Notifications\Dispatcher() )->dispatch(
	new \CafePresso\CafeCore\Notifications\Event(
		'test',
		\CafePresso\CafeCore\Notifications\Event::AUDIENCE_ADMIN,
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

// A key that is not in the enabled event list is refused before any channel runs,
// and refused silently: the owner turned it off, so a log row per skipped message
// would be noise. Assert the policy, and separately assert that an *enabled*
// event does reach a channel.
$expect(
	'an unknown event is refused, not thrown',
	0 === count( array_filter( $results, static function ( $row ) { return 0 !== (int) ( $row['id'] ?? 0 ); } ) )
);
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
$expect( 'a refused event writes no log row', $rows_before === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$log_table}" ) );

$log_table = $wpdb->prefix . 'cafecore_notifications_log';
$before    = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$log_table}" );
$enabled   = ( new \CafePresso\CafeCore\Notifications\Dispatcher() )->dispatch(
	new \CafePresso\CafeCore\Notifications\Event(
		'contact_message',
		\CafePresso\CafeCore\Notifications\Event::AUDIENCE_ADMIN,
		'Smoke contact',
		'Smoke contact body',
		array( 'email' => get_option( 'admin_email' ) )
	)
);
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
$after = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$log_table}" );
$saved = array_filter( array_map( static function ( $row ) { return $row['status']; }, $enabled ) );
$expect( 'an enabled event reaches a channel', in_array( 'sent', $saved, true ) || in_array( 'queued', $saved, true ) || in_array( 'skipped', $saved, true ) );
$expect( 'an enabled event writes a log row', $after > $before );

// ---------------------------------------------------------------------------
// The guest's contact message (Phase 9 regression, found on this harness).
// With the shipped defaults a message must reach the site admin; the form's own
// wp_mail() fallback is suppressed the moment the notifier claims the message.
// ---------------------------------------------------------------------------
$mails = array();
add_filter(
	'pre_wp_mail',
	static function ( $short_circuit, $atts ) use ( &$mails ) {
		$mails[] = $atts;
		return true;
	},
	10,
	2
);

$handled = apply_filters( 'cafecore/contact/handled', false, 'Smoke Guest', 'guest@example.test', 'A table for six on Friday?' );

$expect( 'a contact message is claimed by the notifier', true === $handled );
$expect( 'a contact message reaches the site admin', count( $mails ) > 0 );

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

// Plain permalinks, deliberately: the PHP built-in server has no rewrite engine,
// so every pretty URL would be answered with the front page and a "200" would
// prove only that PHP started. `?page_id=` is what WordPress itself links to
// before an owner picks a permalink structure, so this is a real, unrewritten
// request path rather than a weakened assertion.
update_option( 'permalink_structure', '' );
// $wp_rewrite was built from the old option during wp-load.php, so it has to be
// re-initialised or get_permalink() keeps handing back pretty URLs.
$GLOBALS['wp_rewrite']->init();
flush_rewrite_rules( false );

// Hand the real permalinks to the HTTP pass. This matters: php-wasm's built-in
// server has no rewrite rules, so a pretty URL like /menu/ is answered with the
// front page and a "200" there would prove nothing. `?page_id=` is what WordPress
// itself links to on a fresh install, so that is what gets requested.
foreach ( array( 'menu', 'reservations', 'gallery', 'contact', 'tracking' ) as $key ) {
	$url = \CafePresso\CafeCore\Helpers\Pages::url( (string) $key );
	echo ( '' !== $url ? 'URL ' . $key . ' ' . $url : 'URL ' . $key . ' MISSING' ) . "\n";
}

echo "\nRESULT {$passes} passed, " . count( $failures ) . " failed\n";

exit( $failures ? 1 : 0 );
PHPEOF

SMOKE_WP_DIR="$WP_DIR" "$PHP_BIN" "$SMOKE_DIR/assert.php" 2>&1 | tee "$SMOKE_DIR/assert.out"
SEED_STATUS=${PIPESTATUS[0]}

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
http_check "a missing post is a 404" "http://127.0.0.1:$SMOKE_PORT/?p=999999" 404

# The five provisioned pages, at the permalinks WordPress itself generated.
for key in menu reservations gallery contact tracking; do
	url="$(grep -o "URL $key .*" "$SMOKE_DIR/assert.out" | sed "s|URL $key ||" | tr -d '\r')"

	if [ -z "$url" ]; then
		bad "the $key page has a permalink"
		continue
	fi

	http_check "the $key page" "$url"

	body="$(curl -s "$url")"

	case "$key" in
		contact) marker='cafecore-contact-page' ;;
		gallery) marker='cafecore-gallery' ;;
		reservations) marker='cafecore-reservation' ;;
		tracking) marker='cafecore-track' ;;
		menu) marker='cafecore-menu' ;;
	esac

	case "$body" in
		*"$marker"*) ok "the $key page renders its own content" ;;
		*) bad "the $key page renders its own content (no $marker)" ;;
	esac
done

# A page that is not ours must not carry the plugin's markup: this catches a
# template that short-circuits every request.
case "$(curl -s "http://127.0.0.1:$SMOKE_PORT/?p=999999")" in
	*cafecore-contact-page*) bad "a 404 does not render the contact page" ;;
	*) ok "a 404 does not render the contact page" ;;
esac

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

# Removing WooCommerce after activation deactivates only the plugin; the
# independent Hello Elementor theme remains active. Use a new request so the
# process does not retain WooCommerce's already-loaded classes.
cat > "$SMOKE_DIR/deactivate-woocommerce.php" <<'PHPEOF'
<?php
require getenv( 'SMOKE_WP_DIR' ) . '/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';
deactivate_plugins( 'woocommerce/woocommerce.php' );
echo "WooCommerce deactivated\n";
PHPEOF

cat > "$SMOKE_DIR/check-required-deactivation.php" <<'PHPEOF'
<?php
require getenv( 'SMOKE_WP_DIR' ) . '/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';
do_action( 'admin_init' );
$hello_active  = 'hello-elementor' === get_stylesheet();
$plugin_active = is_plugin_active( 'cafepresso/cafepresso.php' );
echo 'hello_active=' . ( $hello_active ? 'yes' : 'no' ) . "\n";
echo 'plugin_active=' . ( $plugin_active ? 'yes' : 'no' ) . "\n";
exit( ! $hello_active || $plugin_active ? 1 : 0 );
PHPEOF

if SMOKE_WP_DIR="$WP_DIR" "$PHP_BIN" "$SMOKE_DIR/deactivate-woocommerce.php" >/dev/null 2>&1 \
	&& SMOKE_WP_DIR="$WP_DIR" "$PHP_BIN" "$SMOKE_DIR/check-required-deactivation.php" >"$SMOKE_DIR/dependency.out" 2>&1; then
	ok "deactivating WooCommerce deactivates CafePresso while Hello Elementor stays active"
else
	bad "deactivating WooCommerce deactivates CafePresso while Hello Elementor stays active"
	cat "$SMOKE_DIR/dependency.out" 2>/dev/null || true
fi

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
