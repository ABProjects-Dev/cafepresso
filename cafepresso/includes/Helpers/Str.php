<?php
/**
 * String helpers.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\Helpers;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Multibyte-safe string utilities (mbstring is a declared requirement).
 */
final class Str {

	/**
	 * Length in characters.
	 *
	 * @param string $value String.
	 * @return int
	 */
	public static function length( string $value ): int {
		return (int) mb_strlen( $value, 'UTF-8' );
	}

	/**
	 * Truncates to a number of characters, appending an ellipsis.
	 *
	 * @param string $value  String.
	 * @param int    $limit  Max characters.
	 * @param string $suffix Appended when truncated.
	 * @return string
	 */
	public static function limit( string $value, int $limit, string $suffix = '…' ): string {
		if ( $limit <= 0 ) {
			return '';
		}

		if ( self::length( $value ) <= $limit ) {
			return $value;
		}

		return rtrim( mb_substr( $value, 0, $limit, 'UTF-8' ) ) . $suffix;
	}

	/**
	 * PHP 7.4-safe str_contains().
	 *
	 * @param string $haystack Haystack.
	 * @param string $needle   Needle.
	 * @return bool
	 */
	public static function contains( string $haystack, string $needle ): bool {
		return '' === $needle || false !== mb_strpos( $haystack, $needle, 0, 'UTF-8' );
	}

	/**
	 * PHP 7.4-safe str_starts_with().
	 *
	 * @param string $haystack Haystack.
	 * @param string $needle   Needle.
	 * @return bool
	 */
	public static function starts_with( string $haystack, string $needle ): bool {
		return 0 === mb_strpos( $haystack, $needle, 0, 'UTF-8' );
	}

	/**
	 * PHP 7.4-safe str_ends_with().
	 *
	 * @param string $haystack Haystack.
	 * @param string $needle   Needle.
	 * @return bool
	 */
	public static function ends_with( string $haystack, string $needle ): bool {
		if ( '' === $needle ) {
			return true;
		}

		return mb_substr( $haystack, -self::length( $needle ), null, 'UTF-8' ) === $needle;
	}

	/**
	 * URL-safe random token.
	 *
	 * @param int $length Number of characters.
	 * @return string
	 */
	public static function random_token( int $length = 16 ): string {
		$alphabet = 'abcdefghijklmnopqrstuvwxyz0123456789';
		$max      = strlen( $alphabet ) - 1;
		$token    = '';

		if ( function_exists( 'random_int' ) ) {
			for ( $i = 0; $i < $length; $i++ ) {
				$token .= $alphabet[ random_int( 0, $max ) ];
			}
			return $token;
		}

		for ( $i = 0; $i < $length; $i++ ) {
			$token .= $alphabet[ wp_rand( 0, $max ) ];
		}

		return $token;
	}

	/**
	 * Title-cases a slug-ish string for display ("dine_in" -> "Dine in").
	 *
	 * @param string $value Raw value.
	 * @return string
	 */
	public static function humanize( string $value ): string {
		$value = str_replace( array( '_', '-' ), ' ', $value );
		return ucfirst( strtolower( $value ) );
	}

	/**
	 * Trims and collapses internal whitespace.
	 *
	 * @param string $value Raw value.
	 * @return string
	 */
	public static function squish( string $value ): string {
		return trim( (string) preg_replace( '/\s+/u', ' ', $value ) );
	}
}
