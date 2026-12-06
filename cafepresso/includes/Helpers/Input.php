<?php
/**
 * Request input reader.
 *
 * The ONLY place in the codebase that touches $_GET / $_POST directly. Every
 * value is unslashed here and sanitized by the method's contract, so callers get
 * a typed value and the static audit has exactly one file to trust.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\Helpers;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Read-only accessors for request data.
 */
final class Input {

	/**
	 * Raw (unslashed) query value, or null when absent.
	 *
	 * @param string $key Key.
	 * @return mixed
	 */
	private static function raw_get( string $key ) {
		if ( ! isset( $_GET[ $key ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- reader, callers verify nonces.
			return null;
		}

		return wp_unslash( $_GET[ $key ] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized by the caller-specific method.
	}

	/**
	 * Raw (unslashed) body value, or null when absent.
	 *
	 * @param string $key Key.
	 * @return mixed
	 */
	private static function raw_post( string $key ) {
		if ( ! isset( $_POST[ $key ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- reader, callers verify nonces.
			return null;
		}

		return wp_unslash( $_POST[ $key ] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized by the caller-specific method.
	}

	/**
	 * Whether a body field was sent at all.
	 *
	 * For "the form that carries this nonce was submitted" checks, where the
	 * value itself is verified by the caller.
	 *
	 * @param string $key Key.
	 * @return bool
	 */
	public static function has_post( string $key ): bool {
		return isset( $_POST[ $key ] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- presence only, callers verify the nonce.
	}

	/**
	 * Body value as an unslashed string, NOT sanitized.
	 *
	 * For values with their own verifier (a nonce, a signature): sanitizing them
	 * here would change what is compared.
	 *
	 * @param string $key Key.
	 * @return string
	 */
	public static function post_raw( string $key ): string {
		$value = self::raw_post( $key );

		return is_scalar( $value ) ? (string) $value : '';
	}

	/**
	 * Body value, or the query string when the body has none.
	 *
	 * Deliberately not $_REQUEST: that superglobal also carries cookies, so a
	 * cookie of the same name could stand in for a form field.
	 *
	 * @param string $key Key.
	 * @return string
	 */
	public static function request_raw( string $key ): string {
		$value = self::raw_post( $key );

		if ( null === $value ) {
			$value = self::raw_get( $key );
		}

		return is_scalar( $value ) ? (string) $value : '';
	}

	/**
	 * Body list, or the query string list when the body has none. Values are
	 * NOT sanitized here; the consumer sanitizes each leaf.
	 *
	 * @param string $key Key.
	 * @return array<mixed>
	 */
	public static function request_array( string $key ): array {
		$value = self::raw_post( $key );

		if ( null === $value ) {
			$value = self::raw_get( $key );
		}

		return is_array( $value ) ? $value : array();
	}

	/**
	 * The caller's address, for rate-limit buckets.
	 *
	 * Never stored: callers hash it immediately. An unparseable or missing
	 * address is '' rather than a guess, and a bucket keyed on '' still limits.
	 *
	 * @return string
	 */
	public static function client_ip(): string {
		$raw = isset( $_SERVER['REMOTE_ADDR'] ) && is_string( $_SERVER['REMOTE_ADDR'] ) ? $_SERVER['REMOTE_ADDR'] : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- validated below.

		return false !== filter_var( $raw, FILTER_VALIDATE_IP ) ? $raw : '';
	}

	/**
	 * Query string as plain text.
	 *
	 * @param string $key     Key.
	 * @param string $default Fallback.
	 * @return string
	 */
	public static function get_string( string $key, string $default = '' ): string {
		$value = self::raw_get( $key );

		return is_scalar( $value ) ? Sanitizer::text( $value ) : $default;
	}

	/**
	 * Query string as a machine key (lowercase, dash, underscore).
	 *
	 * @param string $key     Key.
	 * @param string $default Fallback.
	 * @return string
	 */
	public static function get_key( string $key, string $default = '' ): string {
		$value = self::raw_get( $key );

		return is_scalar( $value ) ? Sanitizer::key( $value ) : $default;
	}

	/**
	 * Query string as an integer inside a range.
	 *
	 * @param string $key     Key.
	 * @param int    $min     Minimum.
	 * @param int    $max     Maximum.
	 * @param int    $default Fallback when absent or invalid.
	 * @return int
	 */
	public static function get_int( string $key, int $min, int $max, int $default = 0 ): int {
		$value = self::raw_get( $key );

		return null === $value ? $default : Sanitizer::int_range( $value, $min, $max, $default );
	}

	/**
	 * Query string as a list of keys.
	 *
	 * @param string $key Key.
	 * @return string[]
	 */
	public static function get_keys( string $key ): array {
		$value = self::raw_get( $key );

		if ( ! is_array( $value ) ) {
			return array();
		}

		return array_values( array_filter( array_map( array( Sanitizer::class, 'key' ), $value ) ) );
	}

	/**
	 * Body as plain text.
	 *
	 * @param string $key     Key.
	 * @param string $default Fallback.
	 * @return string
	 */
	public static function post_string( string $key, string $default = '' ): string {
		$value = self::raw_post( $key );

		return is_scalar( $value ) ? Sanitizer::text( $value ) : $default;
	}

	/**
	 * Body as raw textarea text.
	 *
	 * @param string $key Key.
	 * @return string
	 */
	public static function post_textarea( string $key ): string {
		$value = self::raw_post( $key );

		return is_scalar( $value ) ? Sanitizer::textarea( $value ) : '';
	}

	/**
	 * Body as a key.
	 *
	 * @param string $key     Key.
	 * @param string $default Fallback.
	 * @return string
	 */
	public static function post_key( string $key, string $default = '' ): string {
		$value = self::raw_post( $key );

		return is_scalar( $value ) ? Sanitizer::key( $value ) : $default;
	}

	/**
	 * Body as an integer inside a range.
	 *
	 * @param string $key     Key.
	 * @param int    $min     Minimum.
	 * @param int    $max     Maximum.
	 * @param int    $default Fallback.
	 * @return int
	 */
	public static function post_int( string $key, int $min, int $max, int $default = 0 ): int {
		$value = self::raw_post( $key );

		return null === $value ? $default : Sanitizer::int_range( $value, $min, $max, $default );
	}

	/**
	 * Body as a boolean (checkbox presence).
	 *
	 * @param string $key Key.
	 * @return bool
	 */
	public static function post_bool( string $key ): bool {
		return Sanitizer::bool( self::raw_post( $key ) );
	}

	/**
	 * Body as an associative array. Values are NOT sanitized here; the consumer
	 * (usually the settings schema) sanitizes each leaf.
	 *
	 * @param string $key Key.
	 * @return array<mixed>
	 */
	public static function post_array( string $key ): array {
		$value = self::raw_post( $key );

		return is_array( $value ) ? $value : array();
	}

	/**
	 * File upload entry, if any. Use wp_handle_upload/media_handle_upload to store.
	 *
	 * @param string $key Key.
	 * @return array<string,mixed>|null
	 */
	public static function file( string $key ): ?array {
		if ( ! isset( $_FILES[ $key ] ) || ! is_array( $_FILES[ $key ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			return null;
		}

		return $_FILES[ $key ]; // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
	}
}
