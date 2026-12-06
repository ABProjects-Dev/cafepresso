<?php
/**
 * Input sanitizers.
 *
 * Every value that enters the database passes through one of these methods. They
 * are pure functions of their input (plus WordPress helpers), which makes them
 * unit-testable without a database.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\Helpers;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Typed sanitizers returning a safe value or null when the input is unusable.
 */
final class Sanitizer {

	/**
	 * Single line text.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function text( $value ): string {
		if ( ! is_scalar( $value ) ) {
			return '';
		}

		return sanitize_text_field( (string) $value );
	}

	/**
	 * Multi line text (no HTML).
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function textarea( $value ): string {
		if ( ! is_scalar( $value ) ) {
			return '';
		}

		return sanitize_textarea_field( (string) $value );
	}

	/**
	 * Rich text limited to post-safe HTML.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function html( $value ): string {
		if ( ! is_scalar( $value ) ) {
			return '';
		}

		return wp_kses_post( (string) $value );
	}

	/**
	 * Email address, or empty string when invalid.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function email( $value ): string {
		if ( ! is_scalar( $value ) ) {
			return '';
		}

		$email = sanitize_email( trim( (string) $value ) );
		return is_email( $email ) ? $email : '';
	}

	/**
	 * URL, or empty string when the scheme is not allowed.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function url( $value ): string {
		if ( ! is_scalar( $value ) ) {
			return '';
		}

		return (string) esc_url_raw( trim( (string) $value ), array( 'http', 'https', 'tel', 'mailto' ) );
	}

	/**
	 * Phone number normalised to E.164-ish digits.
	 *
	 * Accepts `+98 912 123 4567`, `00989121234567`, `0912-123-4567`, Persian
	 * digits and stray spaces/parentheses. Iranian numbers are canonicalised to
	 * the domestic `09xxxxxxxxx` form; other numbers keep their country code.
	 *
	 * @param mixed $value Raw value.
	 * @return string Digits only, or empty string when clearly invalid.
	 */
	public static function phone( $value ): string {
		if ( ! is_scalar( $value ) ) {
			return '';
		}

		$raw      = Numbers::to_latin_digits( (string) $value );
		$has_plus = 0 === strpos( trim( $raw ), '+' );
		$digits   = (string) preg_replace( '/\D+/', '', $raw );

		if ( '' === $digits ) {
			return '';
		}

		if ( $has_plus && 0 === strpos( $digits, '98' ) && 12 === strlen( $digits ) ) {
			$digits = '0' . substr( $digits, 2 );
		} elseif ( 0 === strpos( $digits, '0098' ) && 14 === strlen( $digits ) ) {
			$digits = '0' . substr( $digits, 4 );
		} elseif ( 0 === strpos( $digits, '98' ) && 12 === strlen( $digits ) && '9' === $digits[2] ) {
			$digits = '0' . substr( $digits, 2 );
		}

		if ( strlen( $digits ) < 7 || strlen( $digits ) > 15 ) {
			return '';
		}

		return $digits;
	}

	/**
	 * WhatsApp number: like phone(), but keeps an international form suitable for
	 * wa.me links (no leading zero, country code present).
	 *
	 * @param mixed  $value       Raw value.
	 * @param string $default_cc  Country calling code used when the number is national.
	 * @return string Digits only, or empty string.
	 */
	public static function whatsapp( $value, string $default_cc = '98' ): string {
		$phone = self::phone( $value );
		if ( '' === $phone ) {
			return '';
		}

		if ( 0 === strpos( $phone, '00' ) ) {
			return substr( $phone, 2 );
		}

		if ( 0 === strpos( $phone, '0' ) ) {
			return $default_cc . substr( $phone, 1 );
		}

		return $phone;
	}

	/**
	 * Hex colour (#rgb or #rrggbb). Returns the default when invalid.
	 *
	 * @param mixed  $value   Raw value.
	 * @param string $default Fallback colour.
	 * @return string
	 */
	public static function color( $value, string $default = '' ): string {
		if ( ! is_scalar( $value ) ) {
			return $default;
		}

		$color = strtolower( trim( (string) $value ) );
		if ( '' !== $color && '#' !== $color[0] ) {
			$color = '#' . $color;
		}

		if ( preg_match( '/^#([a-f0-9]{3}|[a-f0-9]{6})$/', $color ) ) {
			return $color;
		}

		return $default;
	}

	/**
	 * Machine key: lowercase letters, digits, dash and underscore.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function key( $value ): string {
		if ( ! is_scalar( $value ) ) {
			return '';
		}

		return (string) preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $value ) );
	}

	/**
	 * Slug.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function slug( $value ): string {
		return sanitize_title( is_scalar( $value ) ? (string) $value : '' );
	}

	/**
	 * Time of day in 24h `HH:MM`. Returns '' for invalid input.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function time( $value ): string {
		if ( ! is_scalar( $value ) ) {
			return '';
		}

		$raw = Numbers::to_latin_digits( trim( (string) $value ) );
		if ( ! preg_match( '/^(\d{1,2}):(\d{2})$/', $raw, $m ) ) {
			return '';
		}

		$hour   = (int) $m[1];
		$minute = (int) $m[2];

		if ( $hour > 23 || $minute > 59 ) {
			return '';
		}

		return sprintf( '%02d:%02d', $hour, $minute );
	}

	/**
	 * Integer inside a range.
	 *
	 * @param mixed $value Raw value.
	 * @param int   $min   Minimum.
	 * @param int   $max   Maximum.
	 * @param int   $fallback Value returned when invalid.
	 * @return int
	 */
	public static function int_range( $value, int $min, int $max, int $fallback = 0 ): int {
		if ( is_bool( $value ) ) {
			$value = (int) $value;
		}

		$number = Numbers::to_float( $value );
		if ( null === $number ) {
			return $fallback;
		}

		$int = (int) round( $number );
		if ( $int < $min || $int > $max ) {
			return $fallback;
		}

		return $int;
	}

	/**
	 * Boolean from checkbox / "1" / "on" / "true".
	 *
	 * @param mixed $value Raw value.
	 * @return bool
	 */
	public static function bool( $value ): bool {
		if ( is_bool( $value ) ) {
			return $value;
		}

		if ( is_string( $value ) ) {
			return in_array( strtolower( trim( $value ) ), array( '1', 'on', 'yes', 'true' ), true );
		}

		return (bool) $value;
	}

	/**
	 * One value from a whitelist, else the fallback.
	 *
	 * @param mixed    $value    Raw value.
	 * @param string[] $allowed  Allowed values.
	 * @param string   $fallback Fallback.
	 * @return string
	 */
	public static function choice( $value, array $allowed, string $fallback = '' ): string {
		if ( ! is_scalar( $value ) ) {
			return $fallback;
		}

		$value = (string) $value;
		return in_array( $value, $allowed, true ) ? $value : $fallback;
	}

	/**
	 * List of whitelisted values.
	 *
	 * @param mixed    $value   Raw array/string.
	 * @param string[] $allowed Allowed values.
	 * @return string[]
	 */
	public static function choice_list( $value, array $allowed ): array {
		$out = array();
		foreach ( (array) $value as $candidate ) {
			if ( is_scalar( $candidate ) && in_array( (string) $candidate, $allowed, true ) ) {
				$out[] = (string) $candidate;
			}
		}

		return array_values( array_unique( $out ) );
	}

	/**
	 * Attachment id (0 = none).
	 *
	 * @param mixed $value Raw value.
	 * @return int
	 */
	public static function attachment_id( $value ): int {
		$id = absint( is_scalar( $value ) ? $value : 0 );
		if ( $id > 0 && 'attachment' !== get_post_type( $id ) ) {
			return 0;
		}

		return $id;
	}

	/**
	 * Latitude / longitude as a fixed decimal string, or empty.
	 *
	 * @param mixed  $value Raw value.
	 * @param bool   $is_lat Whether the coordinate is a latitude.
	 * @return string
	 */
	public static function coordinate( $value, bool $is_lat = true ): string {
		$number = Numbers::to_float( is_scalar( $value ) ? Numbers::to_latin_digits( (string) $value ) : null );
		if ( null === $number ) {
			return '';
		}

		$limit = $is_lat ? 90.0 : 180.0;
		if ( abs( $number ) > $limit ) {
			return '';
		}

		return (string) round( $number, 7 );
	}
}
