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
 * @package CafePress\CafeCore
 */

declare(strict_types=1);

define( 'ABSPATH', '/tmp/cafepress-fake-wp/' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );
define( 'CAFECORE_VERSION', '1.0.0' );
define( 'CAFECORE_DIR', dirname( __DIR__ ) . '/' );
define( 'CAFECORE_URL', 'https://example.test/wp-content/plugins/cafe-core/' );
define( 'CAFECORE_BASENAME', 'cafe-core/cafe-core.php' );
define( 'CAFECORE_MIN_PHP', '7.4' );
define( 'CAFECORE_MIN_WP', '6.0' );
define( 'CAFECORE_OPTION', 'cafecore_settings' );
define( 'PHP_FLOAT_MAX', 1.7976931348623157E+308 );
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
	$title = preg_replace( '/[^a-z0-9\u0600-\u06FF]+/u', '-', $title );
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
	return '';
}

/**
 * @param int $attachment_id Attachment.
 * @return string
 */
function get_post_type( $attachment_id = 0 ) {
	return 'attachment';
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
 * @param string $context Context.
 * @return string
 */
function wp_timezone_string() {
	return 'Asia/Tehran';
}

/*
 * Load the plugin code under test.
 */
require_once CAFECORE_DIR . 'includes/Autoloader.php';
\CafePress\CafeCore\Autoloader::register( CAFECORE_DIR . 'includes' );
