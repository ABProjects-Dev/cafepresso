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
	 * The key a guest's search term and the owner's text are compared by.
	 *
	 * One word, two keyboards: Arabic ي and ك where Persian writes ی and ک, a
	 * zero-width non-joiner where the other writer typed a space, Persian or
	 * Arabic-Indic digits where the menu shows Latin ones, and the odd vowel
	 * mark. Without folding these, "كابوچينو" typed on an Arabic keyboard found
	 * nothing on a menu that spells it "کاپوچینو".
	 *
	 * The rules are mirrored in `assets/js/frontend.js` (`utils.searchKey`) for
	 * the live search; change one and change the other.
	 *
	 * @param string $value Text.
	 * @return string
	 */
	public static function search_key( string $value ): string {
		$value = function_exists( 'mb_strtolower' ) ? mb_strtolower( $value, 'UTF-8' ) : strtolower( $value );

		$value = strtr(
			$value,
			array(
				"\u{064A}" => "\u{06CC}", // Arabic yeh → Farsi yeh.
				"\u{0649}" => "\u{06CC}", // Alef maksura → Farsi yeh.
				"\u{0626}" => "\u{06CC}", // Yeh with hamza → Farsi yeh.
				"\u{0643}" => "\u{06A9}", // Arabic kaf → keheh.
				"\u{0629}" => "\u{0647}", // Teh marbuta → heh.
				"\u{06C0}" => "\u{0647}", // Heh with yeh above → heh.
				"\u{0623}" => "\u{0627}", // Alef with hamza above → alef.
				"\u{0625}" => "\u{0627}", // Alef with hamza below → alef.
				"\u{0622}" => "\u{0627}", // Alef with madda → alef.
				"\u{0671}" => "\u{0627}", // Alef wasla → alef.
				"\u{0624}" => "\u{0648}", // Waw with hamza → waw.
			)
		);

		// Vowel marks and tatweel carry no letter.
		$value = (string) preg_replace( '/[\x{064B}-\x{065F}\x{0670}\x{0640}]/u', '', $value );

		// Zero-width and direction marks are separators, not letters: "آب‌پرتقال"
		// and "آب پرتقال" are the same drink.
		$value = (string) preg_replace( '/[\x{200C}\x{200D}\x{200E}\x{200F}\x{FEFF}]/u', ' ', $value );

		$value = Numbers::to_latin_digits( $value );

		return trim( (string) preg_replace( '/[\s\x{00A0}]+/u', ' ', $value ) );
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
