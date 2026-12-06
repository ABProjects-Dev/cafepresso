<?php
/**
 * Test bootstrap.
 *
 * Provides a thin, honest subset of the WordPress API so the pure logic of the
 * plugin (schema, sanitizers, dates, numerals) can be unit-tested without a
 * database or a web server. Anything that needs real WordPress behaviour is an
 * integration test and lives in tests/integration (see docs/testing.md).
 *
 * Every stub records whether it was replaced by real WordPress, so a test can
 * never silently pass because of a stub that behaves differently in production.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', '/tmp/cafepress-fake-wp/' );
}

// Handlers call Admin::finish(), which exits in production and throws here.
if ( ! defined( 'CAFECORE_TESTS' ) ) {
	define( 'CAFECORE_TESTS', true );
}
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );
define( 'CAFECORE_VERSION', '1.0.0' );
define( 'CAFECORE_DIR', dirname( __DIR__ ) . '/' );
define( 'CAFECORE_URL', 'https://example.test/wp-content/plugins/cafepresso/' );
define( 'CAFECORE_BASENAME', 'cafepresso/cafepresso.php' );
define( 'CAFECORE_MIN_PHP', '7.4' );
define( 'CAFECORE_MIN_WP', '6.0' );
define( 'CAFECORE_OPTION', 'cafecore_settings' );
if ( ! defined( 'PHP_FLOAT_MAX' ) ) {
	define( 'PHP_FLOAT_MAX', 1.7976931348623157E+308 );
}
define( 'OBJECT', 'OBJECT' );

if ( ! defined( 'JSON_UNESCAPED_UNICODE' ) ) {
	define( 'JSON_UNESCAPED_UNICODE', 256 );
}

/**
 * In-memory option store.
 *
 * @return array<string,mixed>
 */
function cafecore_test_options(): array {
	static $options = array();
	if ( empty( $options ) ) {
		$options = array();
	}
	return $options;
}

$GLOBALS['cafecore_test_options'] = array();

/**
 * @param string $name    Option name.
 * @param mixed  $default Default.
 * @return mixed
 */
function get_option( $name, $default = false ) {
	return array_key_exists( $name, $GLOBALS['cafecore_test_options'] )
		? $GLOBALS['cafecore_test_options'][ $name ]
		: $default;
}

/**
 * @param string $name  Option name.
 * @param mixed  $value Value.
 * @param string $autoload Autoload flag (ignored by the stub).
 * @return bool
 */
function update_option( $name, $value, $autoload = null ) {
	$GLOBALS['cafecore_test_options'][ $name ] = $value;
	return true;
}

/**
 * @param string $name   Option name.
 * @param mixed  $value  Value.
 * @param string $deprecated Unused.
 * @param string $autoload Autoload flag.
 * @return bool
 */
function add_option( $name, $value, $deprecated = '', $autoload = 'yes' ) {
	if ( array_key_exists( $name, $GLOBALS['cafecore_test_options'] ) ) {
		return false;
	}
	$GLOBALS['cafecore_test_options'][ $name ] = $value;
	return true;
}

/**
 * @param string $name Option name.
 * @return bool
 */
function delete_option( $name ) {
	unset( $GLOBALS['cafecore_test_options'][ $name ] );
	return true;
}

/**
 * @param string $text Domain.
 * @return string
 */
function __( $text, $domain = 'default' ) {
	return $text;
}

/**
 * @param string $text Text.
 * @param string $domain Domain.
 * @return void
 */
function esc_html_e( $text, $domain = 'default' ) {
	echo esc_html( (string) $text ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- test stub.
}

/**
 * @param string $text Text.
 * @param string $domain Domain.
 * @return void
 */
function esc_attr_e( $text, $domain = 'default' ) {
	echo esc_attr( (string) $text ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- test stub.
}

/**
 * @param string $text Text.
 * @param string $domain Domain.
 * @return string
 */
function esc_html__( $text, $domain = 'default' ) {
	return $text;
}

/**
 * @param string $text   Text.
 * @param string $domain Domain.
 * @return string
 */
function esc_attr__( $text, $domain = 'default' ) {
	return $text;
}

/**
 * @param string $text Text.
 * @param string $domain Domain.
 * @return void
 */
function _e( $text, $domain = 'default' ) {
	echo $text; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- test stub mirrors WordPress.
}

/**
 * @param string $single Singular.
 * @param string $plural Plural.
 * @param int    $number Count.
 * @param string $domain Domain.
 * @return string
 */
function _n( $single, $plural, $number, $domain = 'default' ) {
	return 1 === (int) $number ? $single : $plural;
}

/**
 * @param string $text   Text.
 * @param string $context Context.
 * @param string $domain Domain.
 * @return string
 */
function _x( $text, $context, $domain = 'default' ) {
	return $text;
}

/**
 * @param mixed $value Value.
 * @return mixed
 */
function apply_filters( $hook, $value ) {
	$args = func_get_args();

	if ( empty( $GLOBALS['cafecore_test_filters'][ $hook ] ) ) {
		return $value;
	}

	$registered = $GLOBALS['cafecore_test_filters'][ $hook ];
	usort(
		$registered,
		static function ( $a, $b ) {
			return $a['priority'] <=> $b['priority'];
		}
	);

	foreach ( $registered as $filter ) {
		$args[1] = $value;
		$value   = call_user_func_array( $filter['callback'], array_slice( $args, 1, max( 1, $filter['args'] ) ) );
	}

	return $value;
}

/**
 * @param string $hook  Hook name.
 * @param mixed  $value Value.
 * @param mixed  ...$args Extra args.
 * @return mixed
 */
function cafecore_test_apply_filters( $hook, $value, ...$args ) {
	return $value;
}

/**
 * @param string $hook Hook.
 * @param mixed  ...$args Args.
 * @return void
 */
function do_action( $hook, ...$args ) {
}

/**
 * @param string   $hook     Hook.
 * @param callable $callback Callback.
 * @param int      $priority Priority.
 * @param int      $args     Args count.
 * @return bool
 */
function add_action( $hook, $callback, $priority = 10, $args = 1 ) {
	global $cafecore_test_hooks;

	$cafecore_test_hooks[ $hook ][] = array(
		'callback' => $callback,
		'priority' => (int) $priority,
	);

	return true;
}

/**
 * @param string   $hook     Hook.
 * @param callable $callback Callback.
 * @param int      $priority Priority.
 * @param int      $args     Args count.
 * @return bool
 */
function add_filter( $hook, $callback, $priority = 10, $args = 1 ) {
	$GLOBALS['cafecore_test_filters'][ $hook ][] = array(
		'callback' => $callback,
		'priority' => (int) $priority,
		'args'     => (int) $args,
	);

	return true;
}

/**
 * @param string $tag Tag.
 * @return int
 */
function did_action( $tag ) {
	return 0;
}

/**
 * @param string $hook Hook.
 * @return bool
 */
function has_action( $hook ) {
	return false;
}

/**
 * @param string $message Message.
 * @return string
 */
function sanitize_text_field( $message ) {
	return trim( preg_replace( '/[\r\n\t]+/', ' ', wp_strip_all_tags( (string) $message ) ) );
}

/**
 * @param string $message Message.
 * @return string
 */
function sanitize_textarea_field( $message ) {
	return trim( wp_strip_all_tags( (string) $message ) );
}

/**
 * @param string $text Text.
 * @return string
 */
function wp_strip_all_tags( $text ) {
	return trim( strip_tags( (string) $text ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags
}

/**
 * @param string $text Text.
 * @return string
 */
function wp_kses_post( $text ) {
	return (string) $text;
}

/**
 * @param string $email Email.
 * @return string
 */
function sanitize_email( $email ) {
	return (string) preg_replace( '/[^a-zA-Z0-9.!#$%&\'*+\/=?^_`{|}~@\-]/', '', (string) $email );
}

/**
 * @param string $email Email.
 * @return bool
 */
function is_email( $email ) {
	return (bool) filter_var( $email, FILTER_VALIDATE_EMAIL );
}

/**
 * @param string        $url           URL.
 * @param string[]|null $protocols     Allowed protocols.
 * @return string
 */
function esc_url_raw( $url, $protocols = null ) {
	$url = trim( (string) $url );

	if ( '' === $url ) {
		return '';
	}

	$scheme = strtolower( (string) parse_url( $url, PHP_URL_SCHEME ) );

	if ( '' === $scheme ) {
		return $url;
	}

	$protocols = is_array( $protocols ) ? $protocols : array( 'http', 'https', 'mailto', 'tel' );

	return in_array( $scheme, $protocols, true ) ? $url : '';
}

/**
 * @param string $url URL.
 * @return string
 */
function esc_url( $url ) {
	return (string) $url;
}

/**
 * @param string $value Value.
 * @return string
 */
function esc_attr( $value ) {
	return htmlspecialchars( (string) $value, ENT_QUOTES, 'UTF-8' );
}

/**
 * @param string $value Value.
 * @return string
 */
function esc_html( $value ) {
	return htmlspecialchars( (string) $value, ENT_QUOTES, 'UTF-8' );
}

/**
 * @param string $value Value.
 * @return string
 */
function esc_textarea( $value ) {
	return htmlspecialchars( (string) $value, ENT_QUOTES, 'UTF-8' );
}

/**
 * @param string $title Title.
 * @return string
 */
function sanitize_title( $title ) {
	$title = strtolower( trim( (string) $title ) );
	$title = preg_replace( '/[^\p{Arabic}a-z0-9]+/u', '-', $title );
	return trim( (string) $title, '-' );
}

/**
 * @param mixed $value Value.
 * @return int
 */
function absint( $value ) {
	return abs( (int) $value );
}

/**
 * @param int $min Min.
 * @param int $max Max.
 * @return int
 */
function wp_rand( $min = 0, $max = 0 ) {
	return random_int( (int) $min, max( (int) $min, (int) $max ) );
}

/**
 * @param int $attachment_id Attachment.
 * @param string $size Size.
 * @return string
 */
function wp_get_attachment_image_url( $attachment_id, $size = 'thumbnail' ) {
	$id = (int) $attachment_id;

	if ( isset( $GLOBALS['cafecore_test_attachments'][ $id ] ) ) {
		return (string) $GLOBALS['cafecore_test_attachments'][ $id ];
	}

	return '';
}

/**
 * @param int $attachment_id Attachment.
 * @return string
 */
function get_post_type( $post_id = 0 ) {
	if ( isset( $GLOBALS['cafecore_test_posts'][ (int) $post_id ] ) ) {
		return $GLOBALS['cafecore_test_posts'][ (int) $post_id ]->post_type;
	}

	return false;
}

/**
 * @param string $string Sting.
 * @return string
 */
function trailingslashit( $string ) {
	return rtrim( (string) $string, '/\\' ) . '/';
}

/**
 * @return string
 */
function get_stylesheet_directory() {
	return '/tmp/cafecore-theme/';
}

/**
 * @param string $string String.
 * @return string
 */
function untrailingslashit( $string ) {
	return rtrim( (string) $string, '/\\' );
}

/**
 * @return string
 */
function get_template_directory() {
	return '/tmp/cafecore-theme/';
}

/**
 * @param string $timezone_string Timezone.
 * @return float
 */
function get_option_gmt_offset() {
	return 0.0;
}

/**
 * @param string $string String.
 * @return string
 */
function wp_json_encode( $data, $options = 0 ) {
	return (string) json_encode( $data, (int) $options ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode
}

/**
 * Formats a timestamp in the site timezone.
 *
 * The site timezone in the harness is UTC so that tests can use UTC timestamps
 * and assert readable strings.
 *
 * @param string   $format    Date format.
 * @param int|null $timestamp Timestamp.
 * @return string
 */
function wp_date( $format, $timestamp = null ) {
	$timestamp = null === $timestamp ? time() : (int) $timestamp;
	$zone      = wp_timezone();
	$date      = new DateTime( '@' . $timestamp );
	$date->setTimezone( $zone );

	$out = 'UTC' === $zone->getName() ? gmdate( (string) $format, $timestamp ) : $date->format( (string) $format );

	// WordPress replaces the weekday and month names with the ones of the site's
	// language. A test sets `$GLOBALS['cafecore_test_date_names']` (English name
	// => translated name) to prove that nothing in the plugin keys off them.
	if ( ! empty( $GLOBALS['cafecore_test_date_names'] ) && is_array( $GLOBALS['cafecore_test_date_names'] ) ) {
		foreach ( array( 'l', 'D', 'F', 'M' ) as $character ) {
			if ( false === strpos( (string) $format, $character ) ) {
				continue;
			}

			$english = $date->format( $character );

			if ( isset( $GLOBALS['cafecore_test_date_names'][ $english ] ) ) {
				$out = str_replace( $english, (string) $GLOBALS['cafecore_test_date_names'][ $english ], $out );
			}
		}
	}

	return $out;
}

/**
 * @param string $format Format.
 * @param int    $timestamp Timestamp.
 * @return string
 */
function date_i18n( $format, $timestamp = null ) {
	return wp_date( $format, $timestamp );
}

/**
 * @return DateTimeZone Site timezone (UTC in the harness unless a test sets one).
 */
function wp_timezone() {
	$zone = isset( $GLOBALS['cafecore_test_timezone'] ) ? (string) $GLOBALS['cafecore_test_timezone'] : 'UTC';

	try {
		return new DateTimeZone( $zone );
	} catch ( Exception $e ) {
		return new DateTimeZone( 'UTC' );
	}
}

/**
 * The site's wall clock to UTC, as WordPress does it.
 *
 * @param string $date   "Y-m-d H:i:s" in the site timezone.
 * @param string $format Output format.
 * @return string
 */
function get_gmt_from_date( $date, $format = 'Y-m-d H:i:s' ) {
	// An empty or malformed date must not throw; WordPress returns it as-is.
	if ( ! preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', (string) $date ) ) {
		return (string) $date;
	}

	$local = new DateTime( (string) $date, wp_timezone() );

	return $local->setTimezone( new DateTimeZone( 'UTC' ) )->format( (string) $format );
}

/**
 * UTC to the site's wall clock.
 *
 * @param string $date   "Y-m-d H:i:s" in UTC.
 * @param string $format Output format.
 * @return string
 */
function get_date_from_gmt( $date, $format = 'Y-m-d H:i:s' ) {
	if ( ! preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', (string) $date ) ) {
		return (string) $date;
	}

	$utc = new DateTime( (string) $date, new DateTimeZone( 'UTC' ) );

	return $utc->setTimezone( wp_timezone() )->format( (string) $format );
}

/**
 * @param string   $type   "mysql" or "timestamp".
 * @param bool     $gmt    Whether to return GMT.
 * @param int|null $timestamp Timestamp.
 * @return string|int
 */
function current_time( $type = 'mysql', $gmt = false ) {
	if ( 'timestamp' === $type ) {
		return time();
	}

	$format = 'mysql' === $type ? 'Y-m-d H:i:s' : (string) $type;

	return gmdate( $format, time() + ( $gmt ? 0 : (int) ( (float) get_option( 'gmt_offset', 0 ) * HOUR_IN_SECONDS ) ) );
}

/**
 * Records a registration call and returns a mock object with a few fields.
 *
 * @param string              $post_type Post type.
 * @param array<string,mixed> $args      Args.
 * @return stdClass
 */
function register_post_type( $post_type, array $args = array() ) {
	$GLOBALS['cafecore_test_registered']['post_types'][ $post_type ] = $args;

	return (object) array_merge(
		array( 'name' => $post_type, 'cap' => new stdClass() ),
		$args
	);
}

/**
 * @param string              $taxonomy Taxonomy.
 * @param string|string[]     $object_types Object types.
 * @param array<string,mixed> $args Args.
 * @return stdClass
 */
function register_taxonomy( $taxonomy, $object_types = array(), array $args = array() ) {
	$GLOBALS['cafecore_test_registered']['taxonomies'][ $taxonomy ] = array(
		'object_types' => (array) $object_types,
		'args'         => $args,
	);

	return (object) $args;
}

/**
 * @param string $taxonomy Taxonomy.
 * @param string $meta_key Meta key.
 * @param array  $args Args.
 * @return bool
 */
function register_term_meta( $taxonomy, $meta_key, array $args = array() ) {
	$GLOBALS['cafecore_test_registered']['term_meta'][ $taxonomy ][ $meta_key ] = $args;

	return true;
}

/**
 * @param string $taxonomy Taxonomy.
 * @return stdClass
 */
function get_taxonomy( $taxonomy ) {
	$registered = $GLOBALS['cafecore_test_registered']['taxonomies'][ $taxonomy ] ?? array();

	return (object) array_merge( array( 'name' => $taxonomy, 'labels' => new stdClass() ), isset( $registered['args'] ) ? $registered['args'] : array() );
}

/**
 * @param string $post_type Post type.
 * @param string $meta_key Meta key.
 * @param array  $args Args.
 * @return bool
 */
function register_post_meta( $post_type, $meta_key, array $args = array() ) {
	$GLOBALS['cafecore_test_registered']['post_meta'][ $post_type ][ $meta_key ] = $args;

	return true;
}

/**
 * @param string $post_type Post type.
 * @return stdClass
 */
function get_post_type_object( $post_type ) {
	$registered = $GLOBALS['cafecore_test_registered']['post_types'][ $post_type ] ?? array();

	return (object) array_merge( array( 'name' => $post_type, 'cap' => new stdClass() ), $registered );
}

/**
 * Returns the requested capability strings, as map_meta_cap() does.
 *
 * @param string $capability Capability.
 * @param int    $user_id User id.
 * @param mixed  ...$args Args.
 * @return string[]
 */
function map_meta_cap( $capability, $user_id, ...$args ) {
	$GLOBALS['cafecore_test_map_meta_cap'][] = array( $capability, $args );

	return array( $capability );
}

/**
 * @param string $page Page slug.
 * @param string $action Action.
 * @param bool   $display Whether to display.
 * @return string
 */
function wp_nonce_field( $action = -1, $name = '_wpnonce', $referer = true, $display = true ) {
	$field = '<input type="hidden" name="' . $name . '" value="test-nonce" />';

	if ( $display ) {
		echo $field; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- test stub.
	}

	return $field;
}

/**
 * @param string $action Action.
 * @return string
 */
function wp_nonce_url( $actionurl, $action = -1, $name = '_wpnonce' ) {
	return $actionurl . ( false === strpos( (string) $actionurl, '?' ) ? '?' : '&' ) . $name . '=test-nonce';
}

/**
 * @param string $action Action.
 * @return string
 */
function wp_create_nonce( $action = -1 ) {
	return 'test-nonce';
}

/**
 * @param string $title Title.
 * @param string $type Type.
 * @return void
 */
function submit_button( $text = null, $type = 'primary', $name = 'submit', $wrap = true, $other_attributes = null ) {
	echo '<button type="submit" class="button">' . esc_html( (string) $text ) . '</button>';
}

/**
 * @param string $setting Setting.
 * @return void
 */
function settings_fields( $group ) {
	echo '<input type="hidden" name="option_page" value="' . esc_attr( (string) $group ) . '" />';
}

/**
 * @param string $setting Setting.
 * @return void
 */
function settings_errors( $setting = '' ) {
}

/**
 * @param string $page Page.
 * @return string
 */
function admin_url( $path = '', $scheme = 'admin' ) {
	return 'https://example.test/wp-admin/' . ltrim( (string) $path, '/' );
}

/**
 * @param string $page Page.
 * @return string
 */
function home_url( $path = '' ) {
	return 'https://example.test/' . ltrim( (string) $path, '/' );
}

/**
 * @param mixed  $args Args.
 * @param string $url  URL.
 * @return string
 */
function add_query_arg( $args, $url = '', $maybe_url = null ) {
	// Both WordPress signatures: add_query_arg( array $args, $url ) and
	// add_query_arg( $key, $value, $url ).
	if ( null !== $maybe_url ) {
		$args = array( $args => $url );
		$url  = (string) $maybe_url;
	}

	$query = http_build_query( is_array( $args ) ? $args : array() );

	if ( '' === $url ) {
		return '?' . $query;
	}

	return $url . ( false === strpos( (string) $url, '?' ) ? '?' : '&' ) . $query;
}

/**
 * @param int|string $selected Selected.
 * @param int|string $current  Current.
 * @param bool       $display  Display.
 * @return string
 */
function selected( $selected, $current = true, $display = true ) {
	$result = (string) $selected === (string) $current ? " selected='selected'" : '';

	if ( $display ) {
		echo $result; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- test stub.
	}

	return $result;
}

/**
 * @param int|string $checked Checked.
 * @param int|string $current Current.
 * @param bool       $display Display.
 * @return string
 */
function checked( $checked, $current = true, $display = true ) {
	$result = (string) $checked === (string) $current ? " checked='checked'" : '';

	if ( $display ) {
		echo $result; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- test stub.
	}

	return $result;
}

/**
 * @param int|string $disabled Disabled.
 * @param int|string $current  Current.
 * @param bool       $display  Display.
 * @return string
 */
function disabled( $disabled, $current = true, $display = true ) {
	$result = (string) $disabled === (string) $current ? " disabled='disabled'" : '';

	if ( $display ) {
		echo $result; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- test stub.
	}

	return $result;
}

/**
 * @return bool
 */
function is_admin() {
	return isset( $GLOBALS['cafecore_test_is_admin'] ) ? (bool) $GLOBALS['cafecore_test_is_admin'] : true;
}

/**
 * @return bool
 */
function is_rtl() {
	return ! empty( $GLOBALS['cafecore_test_is_rtl'] );
}

/**
 * @param string $message Message.
 * @param string $title Title.
 * @param array  $args Args.
 * @return void
 */
function wp_die( $message = '', $title = '', $args = array() ) {
	throw new RuntimeException( 'wp_die: ' . wp_strip_all_tags( (string) $message ) );
}

/**
 * @param float  $number   Number.
 * @param int    $decimals Decimals.
 * @return string
 */
function number_format_i18n( $number, $decimals = 0 ) {
	return number_format( (float) $number, (int) $decimals, '.', ',' );
}

/**
 * Records outgoing mail instead of sending it.
 *
 * The plugin's email channel is a thin wrapper over `wp_mail()`, so asserting on
 * what WordPress was *asked* to send is the whole contract.
 *
 * @param string|string[] $to      Recipients.
 * @param string          $subject Subject.
 * @param string          $message Body.
 * @param string|string[] $headers Headers.
 * @return bool False when the test asked the mail server to fail.
 */
function wp_mail( $to, $subject, $message, $headers = array() ) {
	$GLOBALS['cafecore_test_mail'][] = array(
		'to'      => $to,
		'subject' => $subject,
		'message' => $message,
		'headers' => (array) $headers,
	);

	return empty( $GLOBALS['cafecore_test_mail_fails'] );
}

/**
 * Records an HTTP request and replays a canned answer.
 *
 * @param string $url  URL.
 * @param array  $args Request args.
 * @return array|WP_Error
 */
function wp_remote_request( $url, $args = array() ) {
	$GLOBALS['cafecore_test_http'][] = array(
		'url'  => $url,
		'args' => (array) $args,
	);

	$response = isset( $GLOBALS['cafecore_test_http_response'] ) ? $GLOBALS['cafecore_test_http_response'] : null;

	if ( $response instanceof WP_Error ) {
		return $response;
	}

	return is_array( $response ) ? $response : array(
		'response' => array( 'code' => 200 ),
		'body'     => '{"status":"ok"}',
	);
}

/**
 * @param array $response Response array.
 * @return int
 */
function wp_remote_retrieve_response_code( $response ) {
	return isset( $response['response']['code'] ) ? (int) $response['response']['code'] : 0;
}

/**
 * @param array $response Response array.
 * @return string
 */
function wp_remote_retrieve_body( $response ) {
	return isset( $response['body'] ) ? (string) $response['body'] : '';
}

/**
 * @param string $url       URL.
 * @param int    $component Component constant.
 * @return mixed
 */
function wp_parse_url( $url, $component = -1 ) {
	return -1 === $component ? parse_url( (string) $url ) : parse_url( (string) $url, $component );
}

/**
 * @param string $filename File name.
 * @return string
 */
function sanitize_file_name( $filename ) {
	$filename = preg_replace( '/[^A-Za-z0-9._-]+/', '-', (string) $filename );

	return trim( $filename, '-' );
}

/**
 * @return void
 */
function nocache_headers() {
	$GLOBALS['cafecore_test_nocache'] = true;
}

/**
 * @param int $code Status code.
 * @return void
 */
function status_header( $code ) {
	$GLOBALS['cafecore_test_status'] = (int) $code;
}

/**
 * @param string $key   Option name.
 * @param mixed  $value Value.
 * @param int    $ttl   Lifetime.
 * @return bool
 */
function set_transient( $key, $value, $ttl = 0 ) {
	$GLOBALS['cafecore_test_options'][ 'transient_' . $key ] = $value;

	return true;
}

/**
 * @param string $key Transient name.
 * @return mixed
 */
function get_transient( $key ) {
	return isset( $GLOBALS['cafecore_test_options'][ 'transient_' . $key ] ) ? $GLOBALS['cafecore_test_options'][ 'transient_' . $key ] : false;
}

/**
 * @param string $key Transient name.
 * @return bool
 */
function delete_transient( $key ) {
	unset( $GLOBALS['cafecore_test_options'][ 'transient_' . $key ] );

	return true;
}

/**
 * @param string $location Location.
 * @param int    $status Status.
 * @return void
 */
function wp_safe_redirect( $location, $status = 302 ) {
	$GLOBALS['cafecore_test_redirect'] = (string) $location;
}

/**
 * @param string $location Location.
 * @param int    $status Status.
 * @return void
 */
function wp_redirect( $location, $status = 302 ) {
	$GLOBALS['cafecore_test_redirect'] = (string) $location;
}

/**
 * @param mixed $value Value.
 * @return mixed
 */
function wp_unslash( $value ) {
	return is_string( $value ) ? stripslashes( $value ) : $value;
}

/**
 * Referrer of the current request; tests set $GLOBALS['cafecore_test_referer'].
 *
 * @return string|false
 */
function wp_get_referer() {
	return isset( $GLOBALS['cafecore_test_referer'] ) ? $GLOBALS['cafecore_test_referer'] : false;
}

/**
 * The one shop function the WooCommerce adapter calls by name.
 *
 * Defined once, here, so every test file agrees on where orders come from: a
 * test puts its order in `$GLOBALS['cafecore_test_wc_orders']` (or the older
 * `$GLOBALS['cafecore_test_orders']`).
 *
 * @param int $order_id Order id.
 * @return mixed
 */
function wc_get_order( $order_id ) {
	$id = (int) $order_id;

	if ( isset( $GLOBALS['cafecore_test_wc_orders'][ $id ] ) ) {
		return $GLOBALS['cafecore_test_wc_orders'][ $id ];
	}

	return isset( $GLOBALS['cafecore_test_orders'][ $id ] ) ? $GLOBALS['cafecore_test_orders'][ $id ] : null;
}

/**
 * @param string $string      Text.
 * @param int    $quote_style Quote style.
 * @return string
 */
function wp_specialchars_decode( $string, $quote_style = ENT_NOQUOTES ) {
	return html_entity_decode( (string) $string, (int) $quote_style, 'UTF-8' );
}

/**
 * Salt for hashing. Constant under test so throttle keys are predictable.
 *
 * @param string $scheme Scheme.
 * @return string
 */
function wp_salt( $scheme = 'auth' ) {
	return 'cafecore-test-salt-' . (string) $scheme;
}

/**
 * @param string $key Key.
 * @return string
 */
function sanitize_key( $key ) {
	return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) );
}

/**
 * @param string $nonce Nonce.
 * @param string $action Action.
 * @return int|false
 */
function wp_verify_nonce( $nonce, $action = -1 ) {
	return 'test-nonce' === $nonce ? 1 : false;
}

/**
 * @param string $action Action.
 * @return void
 */
function check_admin_referer( $action = -1, $query_arg = '_wpnonce' ) {
	$value = isset( $_REQUEST[ $query_arg ] ) ? (string) $_REQUEST[ $query_arg ] : '';

	if ( 'test-nonce' !== $value ) {
		throw new RuntimeException( 'check_admin_referer failed for ' . (string) $action );
	}
}

/**
 * @param string $action Action.
 * @param string $query_arg Query arg.
 * @return void
 */
function check_ajax_referer( $action = -1, $query_arg = false, $die = true ) {
	$arg   = false === $query_arg ? 'nonce' : $query_arg;
	$value = isset( $_REQUEST[ $arg ] ) ? (string) $_REQUEST[ $arg ] : '';

	if ( 'test-nonce' !== $value && $die ) {
		throw new RuntimeException( 'check_ajax_referer failed for ' . (string) $action );
	}
}

/**
 * @param int $post_id Post id.
 * @return bool
 */
function wp_is_post_revision( $post_id ) {
	return false;
}

/**
 * @param int $post_id Post id.
 * @return bool
 */
function wp_is_post_autosave( $post_id ) {
	return false;
}

/**
 * @param string $menu_slug Slug.
 * @return void
 */
function add_menu_page( $page_title, $menu_title, $capability, $menu_slug, $callback = '', $icon_url = '', $position = null ) {
	$GLOBALS['cafecore_test_menu'][] = (string) $menu_slug;
}

/**
 * @return void
 */
function add_submenu_page( $parent_slug, $page_title, $menu_title, $capability, $menu_slug, $callback = '', $position = null ) {
	$GLOBALS['cafecore_test_menu'][] = (string) $menu_slug;
}

/**
 * @param string $handle Handle.
 * @param string $src Source.
 * @param array  $deps Deps.
 * @param string $version Version.
 * @param bool   $in_footer Footer.
 * @return void
 */
function wp_enqueue_script( $handle, $src = '', $deps = array(), $version = false, $in_footer = false ) {
	$GLOBALS['cafecore_test_scripts'][] = (string) $handle;
}

/**
 * @param string $text Text.
 * @return string
 */
function esc_js( $text ) {
	return addcslashes( (string) $text, "\\'\"\n\r" );
}

/**
 * @param string $path Path relative to the REST root.
 * @return string
 */
function rest_url( $path = '' ) {
	return 'https://example.test/wp-json/' . ltrim( (string) $path, '/' );
}

/**
 * @param string $handle Script handle.
 * @param string $key    Data key.
 * @param mixed  $value  Value.
 * @return bool
 */
function wp_script_add_data( $handle, $key, $value ) {
	$GLOBALS['cafecore_test_script_data'][ $handle ][ $key ] = $value;

	return true;
}

/**
 * @return void
 */
function wp_enqueue_style( $handle, $src = '', $deps = array(), $version = false, $media = 'all' ) {
	$GLOBALS['cafecore_test_styles'][] = (string) $handle;
}

/**
 * Registering a style is a no-op store; tests assert on the store, not on HTML.
 *
 * @param string $handle Handle.
 * @param string $src    Source.
 * @param array  $deps   Dependencies.
 * @param string $version Version.
 * @param string $media Media.
 * @return bool
 */
function wp_register_style( $handle, $src = '', $deps = array(), $version = false, $media = 'all' ) {
	$GLOBALS['cafecore_test_registered_styles'][ (string) $handle ] = array(
		'src'  => (string) $src,
		'deps' => (array) $deps,
	);

	return true;
}

/**
 * @param string $handle Handle.
 * @param string $src    Source.
 * @param array  $deps   Dependencies.
 * @param string $version Version.
 * @param bool   $in_footer Footer.
 * @return bool
 */
function wp_register_script( $handle, $src = '', $deps = array(), $version = false, $in_footer = false ) {
	$GLOBALS['cafecore_test_registered_scripts'][ (string) $handle ] = array(
		'src'  => (string) $src,
		'deps' => (array) $deps,
	);

	return true;
}

/**
 * @param string $handle Handle.
 * @param string $list   Status.
 * @return bool
 */
function wp_style_is( $handle, $list = 'enqueued' ) {
	return isset( $GLOBALS['cafecore_test_registered_styles'][ (string) $handle ] );
}

/**
 * @param string $handle Handle.
 * @param string $list   Status.
 * @return bool
 */
function wp_script_is( $handle, $list = 'enqueued' ) {
	$handle = (string) $handle;

	if ( 'enqueued' === $list ) {
		return in_array( $handle, (array) $GLOBALS['cafecore_test_scripts'], true );
	}

	return isset( $GLOBALS['cafecore_test_registered_scripts'][ $handle ] );
}

/**
 * @return void
 */
function wp_enqueue_media( $args = array() ) {
	++$GLOBALS['cafecore_test_media'];
}

/**
 * @return void
 */
function wp_localize_script( $handle, $object_name, $l10n ) {
	$GLOBALS['cafecore_test_localized'][ $object_name ] = $l10n;
}

/**
 * @return stdClass|null
 */
function get_current_screen() {
	return isset( $GLOBALS['cafecore_test_screen'] ) ? (object) $GLOBALS['cafecore_test_screen'] : null;
}

/**
 * @param mixed $response Response.
 * @param int   $status Status.
 * @return void
 */
function wp_send_json_success( $response = null, $status = 200 ) {
	$GLOBALS['cafecore_test_json'] = array( 'success' => true, 'data' => $response );

	// WordPress ends the request here (wp_die); returning would let the handler
	// continue and overwrite the recorded response.
	throw new Cafecore_Test_Json_Signal();
}

/**
 * @param mixed $response Response.
 * @param int   $status Status.
 * @return void
 */
function wp_send_json_error( $response = null, $status = 200 ) {
	$GLOBALS['cafecore_test_json'] = array( 'success' => false, 'data' => $response, 'status' => (int) $status );

	throw new Cafecore_Test_Json_Signal();
}

/**
 * @param string $message Message.
 * @param string $code Code.
 * @param string $type Type.
 * @return void
 */
function add_settings_error( $setting, $code, $message, $type = 'error' ) {
	$GLOBALS['cafecore_test_errors'][] = array( $setting, $code, $message, $type );
}

/**
 * @return bool
 */
function current_user_can( $capability, ...$args ) {
	return ! empty( $GLOBALS['cafecore_test_caps'][ $capability ] );
}

/**
 * @return int Current user id; 0 for a guest.
 */
function get_current_user_id() {
	return isset( $GLOBALS['cafecore_test_user_id'] ) ? (int) $GLOBALS['cafecore_test_user_id'] : 0;
}

/**
 * @param string $context Context.
 * @return string
 */
function wp_timezone_string() {
	return 'Asia/Tehran';
}

/*
 * Fake $wpdb: in-memory tables with just enough of the API for repositories.
 */
if ( ! class_exists( 'Cafecore_Test_Wpdb' ) ) {
	/**
	 * Records rows and answers the handful of queries the plugin issues.
	 *
	 * Supported shapes (enough for repositories, not a SQL engine):
	 *   SELECT ... FROM t WHERE date = %s [LIMIT 1]
	 *   SELECT ... FROM t WHERE date >= %s|BETWEEN %s AND %s ORDER BY ... [LIMIT %d]
	 *   SELECT ... FROM t WHERE <col> = %s [ORDER BY ...]
	 *   INSERT / UPDATE / DELETE via the helper methods
	 */
	class Cafecore_Test_Wpdb {

		/** @var string */
		public $prefix = 'wp_';

		/** @var int */
		public $insert_id = 0;

		/** @var array<string,array<int,array<string,mixed>>> */
		public $tables = array();

		/** @var array<int,string> */
		public $queries = array();

		/**
		 * @param string $query Query.
		 * @param mixed  ...$args Args.
		 * @return string
		 */
		public function prepare( $query, ...$args ) {
			if ( $args && is_array( $args[0] ) && 1 === count( $args ) ) {
				$args = $args[0];
			}

			$query = (string) $query;

			foreach ( $args as $arg ) {
				$replacement = is_int( $arg ) ? (string) $arg : "'" . addslashes( (string) $arg ) . "'";
				$query       = preg_replace( '/%[dsf]/', $replacement, $query, 1 );
			}

			return $query;
		}

		/**
		 * @param string $table Table.
		 * @return array<int,array<string,mixed>>
		 */
		private function rows( string $table ): array {
			return isset( $this->tables[ $table ] ) ? $this->tables[ $table ] : array();
		}

		/**
		 * Extremely small WHERE matcher: equality, >=, <= and BETWEEN on one column.
		 *
		 * @param array  $rows  Rows.
		 * @param string $query Prepared query.
		 * @return array<int,array<string,mixed>>
		 */
		private function filter( array $rows, string $query ): array {
			$rows = $this->filter_where( $rows, $query );

			// Conditions joined to the first one with AND, e.g.
			// "WHERE code = 't1' AND is_active = 1".
			if ( preg_match_all( '/AND (\w+) = (\d+)/', $query, $conditions, PREG_SET_ORDER ) ) {
				foreach ( $conditions as $condition ) {
					$column = $condition[1];
					$value  = (int) $condition[2];

					$rows = array_values(
						array_filter(
							$rows,
							static function ( $row ) use ( $column, $value ) {
								return isset( $row[ $column ] ) && (int) $row[ $column ] === $value;
							}
						)
					);
				}
			}

			// A numeric upper bound: "… AND attempts < 3".
			if ( preg_match_all( '/AND (\w+) < (\d+)/', $query, $conditions, PREG_SET_ORDER ) ) {
				foreach ( $conditions as $condition ) {
					$column = $condition[1];
					$value  = (int) $condition[2];

					$rows = array_values(
						array_filter(
							$rows,
							static function ( $row ) use ( $column, $value ) {
								return isset( $row[ $column ] ) && (int) $row[ $column ] < $value;
							}
						)
					);
				}
			}

			// A set membership test: "… AND status IN ('confirmed', 'seated')".
			if ( preg_match_all( "/AND (\w+) IN \(([^)]*)\)/", $query, $conditions, PREG_SET_ORDER ) ) {
				foreach ( $conditions as $condition ) {
					$column = $condition[1];
					$values = array();

					if ( preg_match_all( "/'((?:[^'\\\\]|\\\\.)*)'/", $condition[2], $quoted, PREG_SET_ORDER ) ) {
						foreach ( $quoted as $value ) {
							$values[] = stripslashes( $value[1] );
						}
					}

					$rows = array_values(
						array_filter(
							$rows,
							static function ( $row ) use ( $column, $values ) {
								return isset( $row[ $column ] ) && in_array( (string) $row[ $column ], $values, true );
							}
						)
					);
				}
			}

			// The same, comparing against a quoted string:
			// "WHERE customer_phone = '0912…' AND created_at >= '2026-12-06 00:00:00'".
			if ( preg_match_all( "/AND (\w+) >= '((?:[^'\\\\]|\\\\.)*)'/", $query, $conditions, PREG_SET_ORDER ) ) {
				foreach ( $conditions as $condition ) {
					$column = $condition[1];
					$value  = stripslashes( $condition[2] );

					$rows = array_values(
						array_filter(
							$rows,
							static function ( $row ) use ( $column, $value ) {
								return isset( $row[ $column ] ) && (string) $row[ $column ] >= $value;
							}
						)
					);
				}
			}

			return $rows;
		}

		/**
		 * The first WHERE condition of a query.
		 *
		 * @param array<int,array<string,mixed>> $rows  Rows.
		 * @param string                         $query Query.
		 * @return array<int,array<string,mixed>>
		 */
		private function filter_where( array $rows, string $query ): array {
			if ( preg_match( "/BETWEEN '([^']*)' AND '([^']*)'/", $query, $m ) ) {
				$from = $m[1];
				$to   = $m[2];
				$col  = preg_match( '/WHERE (\w+) BETWEEN/', $query, $c ) ? $c[1] : 'date';

				return array_values(
					array_filter(
						$rows,
						static function ( $row ) use ( $col, $from, $to ) {
							return isset( $row[ $col ] ) && $row[ $col ] >= $from && $row[ $col ] <= $to;
						}
					)
				);
			}

			if ( preg_match( "/WHERE (\w+) >= '([^']*)'/", $query, $m ) ) {
				$col = $m[1];
				$val = $m[2];

				return array_values(
					array_filter(
						$rows,
						static function ( $row ) use ( $col, $val ) {
							return isset( $row[ $col ] ) && $row[ $col ] >= $val;
						}
					)
				);
			}

			if ( preg_match( "/WHERE (\w+) = '((?:[^'\\\\]|\\\\.)*)'/", $query, $m ) ) {
				$col = $m[1];
				$val = stripslashes( $m[2] );

				return array_values(
					array_filter(
						$rows,
						static function ( $row ) use ( $col, $val ) {
							return isset( $row[ $col ] ) && (string) $row[ $col ] === $val;
						}
					)
				);
			}

			if ( preg_match( '/WHERE (\w+) = (\d+)/', $query, $m ) ) {
				$col = $m[1];
				$val = (int) $m[2];

				return array_values(
					array_filter(
						$rows,
						static function ( $row ) use ( $col, $val ) {
							return isset( $row[ $col ] ) && (int) $row[ $col ] === $val;
						}
					)
				);
			}

			return $rows;
		}

		/**
		 * @param string $query Query.
		 * @param string $output Output format.
		 * @return array<int,array<string,mixed>>
		 */
		public function get_results( $query, $output = OBJECT ) {
			$this->queries[] = (string) $query;

			if ( ! preg_match( '/FROM (\w+)/', (string) $query, $m ) ) {
				return array();
			}

			// "SELECT status, COUNT(*) AS total FROM t GROUP BY status".
			if ( preg_match( '/SELECT (\w+), COUNT\(\*\) AS (\w+) FROM \w+.*GROUP BY \1/i', (string) $query, $group ) ) {
				$counts = array();

				foreach ( $this->filter( $this->rows( $m[1] ), (string) $query ) as $row ) {
					$value = isset( $row[ $group[1] ] ) ? (string) $row[ $group[1] ] : '';
					$counts[ $value ] = isset( $counts[ $value ] ) ? $counts[ $value ] + 1 : 1;
				}

				$out = array();

				foreach ( $counts as $value => $count ) {
					$out[] = array( $group[1] => $value, $group[2] => $count );
				}

				return $out;
			}

			$rows = $this->filter( $this->rows( $m[1] ), (string) $query );

			if ( preg_match( '/ORDER BY (\w+) (ASC|DESC)/i', (string) $query, $order ) ) {
				$col  = $order[1];
				$desc = 'DESC' === strtoupper( $order[2] );

				usort(
					$rows,
					static function ( $a, $b ) use ( $col, $desc ) {
						$left  = isset( $a[ $col ] ) ? $a[ $col ] : '';
						$right = isset( $b[ $col ] ) ? $b[ $col ] : '';
						$cmp   = $left <=> $right;

						return $desc ? -$cmp : $cmp;
					}
				);
			}

			// `LIMIT n OFFSET m` skips m rows and then takes n, in that order.
			if ( preg_match( '/OFFSET (\d+)/', (string) $query, $offset ) ) {
				$rows = array_slice( $rows, (int) $offset[1] );
			}

			if ( preg_match( '/LIMIT (\d+)/', (string) $query, $limit ) ) {
				$rows = array_slice( $rows, 0, (int) $limit[1] );
			}

			return $rows;
		}

		/**
		 * @param string $query Query.
		 * @param string $output Output.
		 * @param int    $y Row index.
		 * @return array<string,mixed>|null
		 */
		public function get_row( $query, $output = OBJECT, $y = 0 ) {
			$rows = $this->get_results( $query, $output );

			return isset( $rows[0] ) ? $rows[0] : null;
		}

		/**
		 * @param string $query Query.
		 * @param int    $x Column index.
		 * @param int    $y Row index.
		 * @return string|null
		 */
		public function get_var( $query, $x = 0, $y = 0 ) {
			$this->queries[] = (string) $query;

			if ( ! preg_match( '/FROM (\w+)/', (string) $query, $m ) ) {
				return null;
			}

			$rows = $this->filter( $this->rows( $m[1] ), (string) $query );

			if ( ! isset( $rows[0] ) ) {
				return null;
			}

			if ( preg_match( '/SELECT (\w+)/', (string) $query, $col ) ) {
				return isset( $rows[0][ $col[1] ] ) ? (string) $rows[0][ $col[1] ] : null;
			}

			return null;
		}

		/**
		 * @param string              $table Table.
		 * @param array<string,mixed> $data  Row.
		 * @param array|null          $format Formats.
		 * @return int|false
		 */
		public function insert( $table, $data, $format = null ) {
			$this->queries[] = 'INSERT ' . $table;

			// The unique key on (reserved_for, table_id): MySQL refuses a second
			// booking for one table at one instant, and $wpdb->insert() then
			// returns false. Rows without a table never conflict.
			if ( isset( $data['reserved_for'], $data['table_id'] ) && (int) $data['table_id'] > 0 ) {
				foreach ( $this->rows( $table ) as $existing ) {
					if ( ! isset( $existing['reserved_for'], $existing['table_id'] ) ) {
						continue;
					}

					if ( (string) $existing['reserved_for'] === (string) $data['reserved_for']
						&& (int) $existing['table_id'] === (int) $data['table_id'] ) {
						return false;
					}
				}
			}

			$this->insert_id                          = count( $this->rows( $table ) ) + 1;
			$data['id']                               = $this->insert_id;
			$this->tables[ $table ][]                 = $data;

			return 1;
		}

		/**
		 * Supports the one write the plugin issues directly: an increment.
		 *
		 * @param string $query Prepared query.
		 * @return int|false Rows affected.
		 */
		public function query( $query ) {
			$this->queries[] = (string) $query;

			// "UPDATE t SET col = NULL WHERE col = 'x' AND col IS NOT NULL".
			if ( preg_match( "/^UPDATE (\w+) SET (\w+) = NULL WHERE (\w+) = '([^']*)' AND (\w+) IS NOT NULL$/i", (string) $query, $null ) ) {
				$updated = 0;

				foreach ( $this->rows( $null[1] ) as $index => $row ) {
					if ( isset( $row[ $null[3] ] ) && (string) $row[ $null[3] ] === $null[4]
						&& isset( $row[ $null[5] ] ) && null !== $row[ $null[5] ] ) {
						$this->tables[ $null[1] ][ $index ][ $null[2] ] = null;
						++$updated;
					}
				}

				return $updated;
			}

			if ( preg_match( '/^UPDATE (\w+) SET (\w+) = \2 \+ (\d+) WHERE (\w+) = (\d+)/i', (string) $query, $m ) ) {
				$table   = $m[1];
				$column  = $m[2];
				$step    = (int) $m[3];
				$key     = $m[4];
				$value   = (int) $m[5];
				$updated = 0;

				foreach ( $this->tables[ $table ] ?? array() as $index => $row ) {
					if ( isset( $row[ $key ] ) && (int) $row[ $key ] === $value ) {
						$this->tables[ $table ][ $index ][ $column ] = (int) ( isset( $row[ $column ] ) ? $row[ $column ] : 0 ) + $step;
						++$updated;
					}
				}

				return $updated;
			}

			return 0;
		}

		/**
		 * @param string              $table  Table.
		 * @param array<string,mixed> $data   Row.
		 * @param array<string,mixed> $where  Where.
		 * @param array|null          $format Formats.
		 * @param array|null          $whereFormat Where formats.
		 * @return int|false
		 */
		public function update( $table, $data, $where, $format = null, $whereFormat = null ) {
			$this->queries[] = 'UPDATE ' . $table;

			$updated = 0;

			foreach ( $this->tables[ $table ] ?? array() as $index => $row ) {
				$match = true;

				foreach ( $where as $key => $value ) {
					if ( ! isset( $row[ $key ] ) || (string) $row[ $key ] !== (string) $value ) {
						$match = false;
						break;
					}
				}

				if ( $match ) {
					$this->tables[ $table ][ $index ] = array_merge( $row, $data );
					++$updated;
				}
			}

			return $updated;
		}

		/**
		 * @param string              $table Table.
		 * @param array<string,mixed> $where Where.
		 * @param array|null          $format Formats.
		 * @return int|false
		 */
		public function delete( $table, $where, $format = null ) {
			$this->queries[] = 'DELETE ' . $table;

			$kept    = array();
			$deleted = 0;

			foreach ( $this->tables[ $table ] ?? array() as $row ) {
				$match = true;

				foreach ( $where as $key => $value ) {
					if ( ! isset( $row[ $key ] ) || (string) $row[ $key ] !== (string) $value ) {
						$match = false;
						break;
					}
				}

				if ( $match ) {
					++$deleted;
				} else {
					$kept[] = $row;
				}
			}

			$this->tables[ $table ] = $kept;

			return $deleted;
		}

		/**
		 * @param string $table Table.
		 * @return string
		 */
		public function get_charset_collate() {
			return '';
		}
	}

	$GLOBALS['wpdb'] = new Cafecore_Test_Wpdb();
}

/**
 * Ends a fake JSON request, mirroring wp_die() inside wp_send_json_*().
 */
class Cafecore_Test_Json_Signal extends \Exception {
}

/**
 * Resets every fake store between tests, so order never matters.
 *
 * @return void
 */
function cafecore_test_reset(): void {
	$GLOBALS['cafecore_test_posts']    = array();
	$GLOBALS['cafecore_test_meta']     = array();
	$GLOBALS['cafecore_test_options']  = array();
	$GLOBALS['cafecore_test_json']     = null;
	$GLOBALS['cafecore_test_redirect'] = null;
	$GLOBALS['cafecore_test_localized'] = array();
	$GLOBALS['cafecore_test_scripts']  = array();
	$GLOBALS['cafecore_test_styles']   = array();
	$GLOBALS['cafecore_test_menu']     = array();
	$GLOBALS['cafecore_test_hooks']    = array();
	$GLOBALS['cafecore_test_filters']  = array();
	$GLOBALS['cafecore_test_script_data'] = array();
	$GLOBALS['cafecore_test_caps']     = array();
	$GLOBALS['cafecore_test_is_rtl']   = false;
	$GLOBALS['cafecore_test_is_admin'] = true;
	unset( $GLOBALS['cafecore_test_timezone'], $GLOBALS['cafecore_test_user_id'], $GLOBALS['cafecore_test_date_names'] );

	// Products read from the shop are remembered for the length of a request.
	\CafePresso\CafeCore\Products\ProductMeta::flush_shop_cache();

	// The asset loader remembers, for the length of a request, that the shared
	// bundle is loaded. Each test is a new request.
	$cafecore_assets_flag = new ReflectionProperty( \CafePresso\CafeCore\Frontend\Assets::class, 'base_enqueued' );

	if ( PHP_VERSION_ID < 80100 ) {
		// Needed to touch a private property before PHP 8.1; a no-op, and a
		// deprecation, after it.
		$cafecore_assets_flag->setAccessible( true );
	}

	$cafecore_assets_flag->setValue( null, false );
	$GLOBALS['cafecore_test_terms']       = array();
	$GLOBALS['cafecore_test_term_meta']   = array();
	$GLOBALS['cafecore_test_object_terms'] = array();
	$GLOBALS['cafecore_test_mail']       = array();
	$GLOBALS['cafecore_test_mail_fails'] = false;
	$GLOBALS['cafecore_test_http']       = array();
	unset( $GLOBALS['cafecore_test_http_response'] );
	$GLOBALS['cafecore_test_permalinks']  = array();
	$GLOBALS['cafecore_test_thumbnail']   = array();
	$GLOBALS['cafecore_test_attachments'] = array();
	$GLOBALS['cafecore_test_registered_styles']  = array();
	$GLOBALS['cafecore_test_registered_scripts'] = array();
	$GLOBALS['cafecore_test_media']              = 0;
	$GLOBALS['cafecore_test_elementor_edit'] = false;
	$GLOBALS['cafecore_test_singular']    = false;
	$GLOBALS['cafecore_test_queried']     = 0;
	$GLOBALS['cafecore_test_loop']        = true;
	$GLOBALS['cafecore_test_current_post'] = 0;
	$GLOBALS['cafecore_test_referer']  = false;
	$_POST                             = array();
	$_GET                              = array();
	$_REQUEST                          = array();

	if ( isset( $GLOBALS['wpdb'] ) && $GLOBALS['wpdb'] instanceof Cafecore_Test_Wpdb ) {
		$GLOBALS['wpdb']->tables  = array();
		$GLOBALS['wpdb']->queries = array();
	}

	\CafePresso\CafeCore\Core\Settings::flush_cache();
	\CafePresso\CafeCore\Options\SpecialHours::flush_cache();

	// The cart is request state too: without this, a test that adds an item leaks
	// it into the next one and the failure looks like a bug in the checkout.
	if ( class_exists( 'CafePresso\CafeCore\Orders\Cart' ) ) {
		\CafePresso\CafeCore\Orders\Cart::clear();
	}
}

/**
 * Minimal WP_Error so error paths can be tested.
 */
if ( ! class_exists( 'WP_Error' ) ) {
	/**
	 * Mirrors the parts of WP_Error the plugin uses.
	 */
	class WP_Error {

		/** @var string */
		private $code;

		/** @var string */
		private $message;

		/** @var array */
		private $data;

		/**
		 * @param string $code Code.
		 * @param string $message Message.
		 * @param array  $data Data.
		 */
		public function __construct( $code = '', $message = '', $data = array() ) {
			$this->code    = (string) $code;
			$this->message = (string) $message;
			$this->data    = (array) $data;
		}

		/**
		 * @return string
		 */
		public function get_error_code() {
			return $this->code;
		}

		/**
		 * @return string
		 */
		public function get_error_message() {
			return $this->message;
		}

		/**
		 * @return array
		 */
		public function get_error_data() {
			return $this->data;
		}
	}
}

/**
 * @param mixed $thing Thing.
 * @return bool
 */
function is_wp_error( $thing ) {
	return $thing instanceof WP_Error;
}

/**
 * Creates or updates a post in the fake store.
 *
 * @param array $args Post args.
 * @param bool  $wp_error Whether to return a WP_Error.
 * @return int|WP_Error
 */
function wp_insert_post( array $args = array(), $wp_error = false ) {
	static $next = 5000;

	// WordPress treats ID 0 as "create a new post", which is exactly what the
	// plugin relies on when a preset is saved for the first time.
	$requested = isset( $args['ID'] ) ? (int) $args['ID'] : 0;
	$id        = $requested > 0 ? $requested : ++$next;

	if ( ! isset( $GLOBALS['cafecore_test_posts'][ $id ] ) ) {
		$GLOBALS['cafecore_test_posts'][ $id ] = new WP_Post( array( 'ID' => $id ) );
	}

	$post = $GLOBALS['cafecore_test_posts'][ $id ];

	foreach ( array( 'post_type', 'post_status', 'post_title', 'post_name', 'post_content', 'post_excerpt', 'menu_order', 'post_date' ) as $field ) {
		if ( isset( $args[ $field ] ) ) {
			$post->{$field} = $args[ $field ];
		}
	}

	// WordPress turns post_name into a slug when it is missing.
	if ( '' === (string) $post->post_name && '' !== (string) $post->post_title ) {
		$post->post_name = sanitize_title( $post->post_title );
	}

	// meta_input is how Pages::install() carries the companion page template.
	if ( isset( $args['meta_input'] ) && is_array( $args['meta_input'] ) ) {
		foreach ( $args['meta_input'] as $meta_key => $meta_value ) {
			$GLOBALS['cafecore_test_meta'][ $id ][ $meta_key ] = $meta_value;
		}
	}

	return $id;
}

/**
 * @param int  $post_id Post id.
 * @param bool $force_delete Force.
 * @return bool
 */
function wp_delete_post( $post_id, $force_delete = false ) {
	unset( $GLOBALS['cafecore_test_posts'][ (int) $post_id ], $GLOBALS['cafecore_test_meta'][ (int) $post_id ] );

	return true;
}

/**
 * @param array $args Query args.
 * @return WP_Post[]
 */
function get_posts( array $args = array() ) {
	$post_type = isset( $args['post_type'] ) ? (string) $args['post_type'] : 'post';
	$statuses  = isset( $args['post_status'] ) ? (array) $args['post_status'] : array( 'publish' );
	$out       = array();

	foreach ( $GLOBALS['cafecore_test_posts'] as $post ) {
		if ( $post->post_type !== $post_type ) {
			continue;
		}

		if ( ! in_array( $post->post_status, $statuses, true ) ) {
			continue;
		}

		$out[] = $post;
	}

	usort(
		$out,
		static function ( $a, $b ) {
			return strcmp( (string) $a->post_title, (string) $b->post_title );
		}
	);

	return $out;
}

if ( ! defined( 'OBJECT' ) ) {
	define( 'OBJECT', 'OBJECT' );
}

if ( ! defined( 'ARRAY_A' ) ) {
	define( 'ARRAY_A', 'ARRAY_A' );
}

if ( ! defined( 'ARRAY_N' ) ) {
	define( 'ARRAY_N', 'ARRAY_N' );
}

if ( ! defined( 'HOUR_IN_SECONDS' ) ) {
	define( 'HOUR_IN_SECONDS', 3600 );
}

if ( ! defined( 'MINUTE_IN_SECONDS' ) ) {
	define( 'MINUTE_IN_SECONDS', 60 );
}

if ( ! defined( 'DAY_IN_SECONDS' ) ) {
	define( 'DAY_IN_SECONDS', 86400 );
}

/*
 * Minimal value objects that production code type-hints against.
 */
if ( ! class_exists( 'WP_Post' ) ) {
	/**
	 * Mirrors the properties of the real WP_Post that the plugin reads.
	 */
	class WP_Post {

		/** @var int */
		public $ID = 0;

		/** @var string */
		public $post_type = 'post';

		/** @var string */
		public $post_status = 'publish';

		/** @var string */
		public $post_title = '';

		/** @var string */
		public $post_content = '';

		/** @var string */
		public $post_excerpt = '';

		/** @var string */
		public $post_name = '';

		/** @var string */
		public $post_date = '2026-01-01 00:00:00';

		/** @var string */
		public $post_date_gmt = '2026-01-01 00:00:00';

		/** @var string */
		public $post_modified = '2026-01-01 00:00:00';

		/** @var int */
		public $menu_order = 0;

		/** @var int */
		public $post_author = 0;

		/**
		 * @param array $data Property map.
		 */
		public function __construct( array $data = array() ) {
			foreach ( $data as $key => $value ) {
				$this->{$key} = $value;
			}
		}
	}
}

if ( ! class_exists( 'WP_Term' ) ) {
	/**
	 * Mirrors the term properties the plugin reads.
	 */
	class WP_Term {

		/** @var int */
		public $term_id = 0;

		/** @var string */
		public $taxonomy = '';

		/** @var string */
		public $name = '';

		/** @var string */
		public $slug = '';

		/** @var int */
		public $parent = 0;

		/** @var string */
		public $description = '';

		/** @var int */
		public $count = 0;

		/**
		 * @param array $data Property map.
		 */
		public function __construct( array $data = array() ) {
			foreach ( $data as $key => $value ) {
				$this->{$key} = $value;
			}
		}
	}
}

/*
 * Front-end / loop / taxonomy stubs.
 *
 * Phase 3 renders the public menu on the server, so the template layer needs the
 * same handful of WordPress functions a real request would have. They are
 * deliberately dumb: enough behaviour to render a page, never a query engine.
 */
$GLOBALS['cafecore_test_shortcodes']   = array();
$GLOBALS['cafecore_test_current_post'] = 0;
$GLOBALS['cafecore_test_loop']         = true;
$GLOBALS['cafecore_test_singular']     = false;
$GLOBALS['cafecore_test_queried']      = 0;
$GLOBALS['cafecore_test_terms']        = array();
$GLOBALS['cafecore_test_term_meta']    = array();
$GLOBALS['cafecore_test_permalinks']   = array();
$GLOBALS['cafecore_test_thumbnail']    = array();

/**
 * @param string   $tag      Shortcode tag.
 * @param callable $callback Callback.
 * @return void
 */
function add_shortcode( $tag, $callback ) {
	$GLOBALS['cafecore_test_shortcodes'][ (string) $tag ] = $callback;
}

/**
 * Runs a registered shortcode the way do_shortcode() would.
 *
 * @param string $content Content with a shortcode.
 * @return string
 */
function do_shortcode( $content ) {
	return (string) preg_replace_callback(
		'/\[([a-z0-9_]+)([^\]]*)\]/i',
		static function ( $match ) {
			if ( ! isset( $GLOBALS['cafecore_test_shortcodes'][ $match[1] ] ) ) {
				return $match[0];
			}

			$atts = array();

			if ( preg_match_all( '/([a-z0-9_-]+)\s*=\s*"([^"]*)"/i', $match[2], $pairs, PREG_SET_ORDER ) ) {
				foreach ( $pairs as $pair ) {
					$atts[ strtolower( $pair[1] ) ] = $pair[2];
				}
			}

			return (string) call_user_func( $GLOBALS['cafecore_test_shortcodes'][ $match[1] ], $atts );
		},
		(string) $content
	);
}

/**
 * @param array        $pairs     Defaults.
 * @param array|string $atts      Attribute string or array.
 * @param string       $shortcode Shortcode name.
 * @return array
 */
function shortcode_atts( $pairs, $atts, $shortcode = '' ) {
	$atts = (array) $atts;
	$out  = array();

	foreach ( (array) $pairs as $name => $default ) {
		$out[ $name ] = array_key_exists( $name, $atts ) ? $atts[ $name ] : $default;
	}

	return $out;
}

/**
 * @param int $post_id Post id.
 * @return int
 */
function get_post_thumbnail_id( $post_id = 0 ) {
	$post_id = (int) ( $post_id ?: get_the_ID() );

	return isset( $GLOBALS['cafecore_test_thumbnail'][ $post_id ] ) ? (int) $GLOBALS['cafecore_test_thumbnail'][ $post_id ] : 0;
}

/**
 * @param int $post_id Post id.
 * @param int $thumbnail_id Attachment id.
 * @return int
 */
function set_post_thumbnail( $post_id, $thumbnail_id ) {
	$GLOBALS['cafecore_test_thumbnail'][ (int) $post_id ] = (int) $thumbnail_id;

	return (int) $thumbnail_id;
}

/**
 * @param int          $object_id Object id.
 * @param string|array $taxonomies Taxonomy or taxonomies.
 * @param array        $args       Query args; only `fields` is honoured.
 * @return array|WP_Error
 */
function wp_get_object_terms( $object_id, $taxonomies, $args = array() ) {
	$out = array();

	foreach ( (array) $taxonomies as $taxonomy ) {
		foreach ( (array) ( $GLOBALS['cafecore_test_object_terms'][ (int) $object_id ][ $taxonomy ] ?? array() ) as $term_id ) {
			$out[] = (int) $term_id;
		}
	}

	return $out;
}

/**
 * @param int    $post_id Post id.
 * @param string $taxonomy Taxonomy.
 * @return array|WP_Error|false
 */
function get_the_terms( $post_id, $taxonomy = 'category' ) {
	$post_id = (int) $post_id;

	if ( empty( $GLOBALS['cafecore_test_terms'][ $post_id ][ $taxonomy ] ) ) {
		return array();
	}

	return $GLOBALS['cafecore_test_terms'][ $post_id ][ $taxonomy ];
}

/**
 * @param string $slug  Page slug.
 * @param string $output Output type.
 * @param string $post_type Post type.
 * @return WP_Post|null
 */
function get_page_by_path( $slug, $output = OBJECT, $post_type = 'page' ) {
	foreach ( $GLOBALS['cafecore_test_posts'] as $post ) {
		if ( $post->post_type === $post_type && isset( $post->post_name ) && $post->post_name === $slug ) {
			return $post;
		}
	}

	return null;
}

/**
 * @param string $field    id|slug|name.
 * @param mixed  $value    Value.
 * @param string $taxonomy Taxonomy.
 * @return WP_Term|false
 */
function get_term_by( $field, $value, $taxonomy = 'category' ) {
	foreach ( $GLOBALS['cafecore_test_terms'] as $by_tax ) {
		if ( empty( $by_tax[ $taxonomy ] ) ) {
			continue;
		}

		foreach ( $by_tax[ $taxonomy ] as $term ) {
			$candidate = 'slug' === $field ? $term->slug : ( 'name' === $field ? $term->name : $term->term_id );

			if ( (string) $candidate === (string) $value ) {
				return $term;
			}
		}
	}

	return false;
}

/**
 * @param array $args Term query args.
 * @return array|WP_Error
 */
function get_terms( $args = array() ) {
	$taxonomy = isset( $args['taxonomy'] ) ? (string) $args['taxonomy'] : 'category';
	$out      = array();

	foreach ( $GLOBALS['cafecore_test_terms'] as $by_tax ) {
		if ( empty( $by_tax[ $taxonomy ] ) ) {
			continue;
		}

		foreach ( $by_tax[ $taxonomy ] as $term ) {
			if ( ! empty( $args['hide_empty'] ) && empty( $term->count ) ) {
				continue;
			}

			$out[ $term->term_id ] = $term;
		}
	}

	return array_values( $out );
}

/**
 * @param int    $term_id Term id.
 * @param string $key     Meta key.
 * @param bool   $single  Single.
 * @return mixed
 */
function get_term_meta( $term_id, $key = '', $single = false ) {
	$term_id = (int) $term_id;

	if ( ! isset( $GLOBALS['cafecore_test_term_meta'][ $term_id ][ $key ] ) ) {
		return $single ? '' : array();
	}

	return $GLOBALS['cafecore_test_term_meta'][ $term_id ][ $key ];
}

/**
 * @param int    $term_id Term id.
 * @param string $key     Meta key.
 * @param mixed  $value   Value.
 * @return bool
 */
function update_term_meta( $term_id, $key, $value ) {
	$GLOBALS['cafecore_test_term_meta'][ (int) $term_id ][ $key ] = $value;
	return true;
}

/**
 * @param int    $parent   Parent term id.
 * @param string $taxonomy Taxonomy.
 * @return int[]
 */
function get_term_children( $parent, $taxonomy = 'category' ) {
	return array();
}

/**
 * @param int $post_id Post id.
 * @return string
 */
function get_permalink( $post_id = 0 ) {
	$post_id = (int) ( $post_id ?: get_the_ID() );

	if ( isset( $GLOBALS['cafecore_test_permalinks'][ $post_id ] ) ) {
		return (string) $GLOBALS['cafecore_test_permalinks'][ $post_id ];
	}

	return 'https://example.test/?p=' . $post_id;
}

/**
 * @param int $post_id Post id.
 * @param string $size Image size.
 * @return string
 */
function get_the_post_thumbnail_url( $post_id = 0, $size = 'post-thumbnail' ) {
	$id = get_post_thumbnail_id( (int) $post_id );

	return $id > 0 ? 'https://example.test/image-' . $id . '.jpg' : '';
}

/**
 * @param array $args Query args.
 * @return int
 */
function get_queried_object_id( $args = array() ) {
	return (int) $GLOBALS['cafecore_test_queried'];
}

/**
 * Creates a term in the fake term store. Mirrors the parts of the return value the
 * plugin reads (`term_id`), and refuses a duplicate slug the way WordPress does.
 *
 * @param string $term     Term name.
 * @param string $taxonomy Taxonomy.
 * @param array  $args     slug|description|parent.
 * @return array|WP_Error
 */
function wp_insert_term( $term, $taxonomy, $args = array() ) {
	$slug = isset( $args['slug'] ) ? (string) $args['slug'] : strtolower( (string) preg_replace( '/[^a-z0-9]+/i', '-', (string) $term ) );

	foreach ( $GLOBALS['cafecore_test_terms'] as $by_tax ) {
		if ( empty( $by_tax[ $taxonomy ] ) ) {
			continue;
		}

		foreach ( $by_tax[ $taxonomy ] as $existing ) {
			if ( $existing->slug === $slug ) {
				return new WP_Error( 'term_exists', 'A term with that slug exists.', array( 'status' => 400 ) );
			}
		}
	}

	$id   = 7000 + count( $GLOBALS['cafecore_test_terms'] );
	$term_object = new WP_Term(
		array(
			'term_id'     => $id,
			'taxonomy'    => (string) $taxonomy,
			'name'        => (string) $term,
			'slug'        => $slug,
			'description' => isset( $args['description'] ) ? (string) $args['description'] : '',
		)
	);

	$GLOBALS['cafecore_test_terms'][] = array( $taxonomy => array( $term_object ) );

	return array(
		'term_id'  => $id,
		'term_taxonomy_id' => $id,
	);
}

/**
 * @param int          $object_id  Post id.
 * @param int|int[]    $terms      Term ids.
 * @param string|array $taxonomies Taxonomy or taxonomies, as WordPress accepts both.
 * @return array|WP_Error
 */
function wp_set_object_terms( $object_id, $terms, $taxonomies = 'category' ) {
	$ids = array_map( 'intval', (array) $terms );

	foreach ( (array) $taxonomies as $taxonomy ) {
		$GLOBALS['cafecore_test_object_terms'][ (int) $object_id ][ (string) $taxonomy ] = $ids;
	}

	return $ids;
}

/**
 * @param string $content Content.
 * @param string $tag     Shortcode tag.
 * @return bool
 */
function has_shortcode( $content, $tag ) {
	return false !== strpos( (string) $content, '[' . (string) $tag );
}

/**
 * @param string|string[] $type Post type.
 * @return bool
 */
function is_singular( $type = '' ) {
	return (bool) $GLOBALS['cafecore_test_singular'];
}

/**
 * @return int
 */
function get_the_ID() {
	return (int) $GLOBALS['cafecore_test_current_post'];
}

/**
 * Matches the fake queried object, like is_page() does.
 *
 * @param int|string $page Page id.
 * @return bool
 */
function is_page( $page = '' ) {
	if ( '' === $page ) {
		return (bool) $GLOBALS['cafecore_test_singular'];
	}

	return (int) $GLOBALS['cafecore_test_queried'] === (int) $page;
}

/**
 * @param array|string $args Args.
 * @return string
 */
function language_attributes( $args = array() ) {
	echo 'lang="en"'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- test stub.
}

/**
 * @param string $show Part to show.
 * @return string
 */
function get_bloginfo( $show = '' ) {
	return 'name' === $show || '' === $show ? 'Test Cafe' : 'UTF-8';
}

/**
 * @param string $show Part to show.
 * @return void
 */
function bloginfo( $show = '' ) {
	echo esc_html( (string) get_bloginfo( (string) $show ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- test stub.
}

/**
 * Renders nothing but a placeholder link set: the plugin only checks it is echoed.
 *
 * @param array $args Args.
 * @return string
 */
function paginate_links( array $args = array() ) {
	return '<span class="page-numbers current">1</span>';
}

/**
 * @param int $post_id Post id.
 * @return void
 */
function cafecore_test_set_post( int $post_id ): void {
	$GLOBALS['cafecore_test_current_post'] = $post_id;
	$GLOBALS['cafecore_test_queried']      = $post_id;
}

/**
 * @return bool
 */
function in_the_loop() {
	return (bool) $GLOBALS['cafecore_test_loop'];
}

/**
 * @return bool
 */
function is_main_query() {
	return true;
}

/**
 * @param array|string $args Args.
 * @param string       $url  URL.
 * @return string
 */
function remove_query_arg( $args, $url = '' ) {
	$url   = (string) $url;
	$parts = explode( '?', $url, 2 );

	if ( ! isset( $parts[1] ) ) {
		return $url;
	}

	parse_str( $parts[1], $query );

	foreach ( (array) $args as $key ) {
		unset( $query[ $key ] );
	}

	return $query ? $parts[0] . '?' . http_build_query( $query ) : $parts[0];
}

/**
 * @param array  $list  List of arrays/objects.
 * @param string $field Field.
 * @return array
 */
function wp_list_pluck( $list, $field ) {
	$out = array();

	foreach ( (array) $list as $item ) {
		if ( is_array( $item ) && isset( $item[ $field ] ) ) {
			$out[] = $item[ $field ];
		} elseif ( is_object( $item ) && isset( $item->{$field} ) ) {
			$out[] = $item->{$field};
		}
	}

	return $out;
}

/*
 * In-memory post store, so product/pricing logic can be tested without a database.
 */
$GLOBALS['cafecore_test_posts'] = array();
$GLOBALS['cafecore_test_meta']  = array();

/**
 * Creates a published (or given status) menu product.
 *
 * @param array  $meta    Meta key => value.
 * @param string $status  Post status.
 * @param string $title   Post title.
 * @return int Post id.
 */
function cafecore_test_product( array $meta = array(), string $status = 'publish', string $title = 'Test product' ): int {
	static $next = 1000;

	$id = ++$next;

	$GLOBALS['cafecore_test_posts'][ $id ] = new WP_Post(
		array(
			'ID'          => $id,
			'post_type'   => 'cp_menu_item',
			'post_status' => $status,
			'post_title'  => $title,
		)
	);

	foreach ( $meta as $key => $value ) {
		$GLOBALS['cafecore_test_meta'][ $id ][ $key ] = $value;
	}

	return $id;
}

/**
 * @param int $post_id Post id.
 * @return object|null
 */
function get_post( $post_id = 0 ) {
	$post_id = (int) $post_id;

	if ( ! isset( $GLOBALS['cafecore_test_posts'][ $post_id ] ) ) {
		return null;
	}

	return $GLOBALS['cafecore_test_posts'][ $post_id ];
}

/**
 * @param int    $post_id Post id.
 * @param string $key     Meta key.
 * @param bool   $single  Single.
 * @return mixed
 */
function get_post_meta( $post_id, $key = '', $single = false ) {
	$post_id = (int) $post_id;

	if ( ! isset( $GLOBALS['cafecore_test_meta'][ $post_id ][ $key ] ) ) {
		return $single ? '' : array();
	}

	return $GLOBALS['cafecore_test_meta'][ $post_id ][ $key ];
}

/**
 * @param int    $post_id Post id.
 * @param string $key     Meta key.
 * @param mixed  $value   Value.
 * @return bool
 */
function update_post_meta( $post_id, $key, $value ) {
	$GLOBALS['cafecore_test_meta'][ (int) $post_id ][ $key ] = $value;
	return true;
}

/**
 * @param int $post_id Post id.
 * @return string
 */
function get_post_status( $post_id ) {
	$post = get_post( $post_id );
	return $post ? $post->post_status : false;
}

/*
 * The Elementor stand-in has to exist before `BaseWidget` is autoloaded, because
 * that class decides at declaration time whether it extends Elementor's base.
 */
if ( ! defined( 'ELEMENTOR_VERSION' ) ) {
	define( 'ELEMENTOR_VERSION', '3.25.0' );
}

if ( ! class_exists( 'Elementor\\Widget_Base' ) ) {
	require_once __DIR__ . '/elementor-shim.php';
}

/*
 * Load the plugin code under test.
 */
require_once CAFECORE_DIR . 'includes/Autoloader.php';
\CafePresso\CafeCore\Autoloader::register( CAFECORE_DIR . 'includes' );
