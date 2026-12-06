<?php
/**
 * Numeral localisation.
 *
 * Persian/Arabic-Indic digits are a DISPLAY concern only: values stored in the
 * database and every input field stay ASCII so that math, validation and sorting
 * keep working. See docs/architecture.md §10.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\Helpers;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Converts digits and formats numbers for display.
 */
final class Numbers {

	const LATIN   = 'latin';
	const PERSIAN = 'persian';

	/**
	 * Maps ASCII digits to Persian ones.
	 *
	 * @param string $value Value.
	 * @return string
	 */
	public static function to_persian_digits( string $value ): string {
		$latin   = array( '0', '1', '2', '3', '4', '5', '6', '7', '8', '9' );
		$persian = array( '۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹' );
		return str_replace( $latin, $persian, $value );
	}

	/**
	 * Maps Persian and Arabic-Indic digits back to ASCII. Used when accepting
	 * pasted input from a Persian keyboard.
	 *
	 * @param string $value Value.
	 * @return string
	 */
	public static function to_latin_digits( string $value ): string {
		$map = array(
			'۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
			'۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
			'٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
			'٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
			'٫' => '.', '٬' => ',',
		);

		return strtr( $value, $map );
	}

	/**
	 * Formats a number with grouped thousands and a decimal separator.
	 *
	 * @param float  $value          Value.
	 * @param int    $decimals       Decimal places.
	 * @param string $decimal_point  Decimal separator.
	 * @param string $thousands_sep  Thousands separator.
	 * @return string
	 */
	public static function format( float $value, int $decimals = 0, string $decimal_point = '.', string $thousands_sep = ',' ): string {
		return number_format( $value, $decimals, $decimal_point, $thousands_sep );
	}

	/**
	 * Localises a formatted number according to the numeral_system setting.
	 *
	 * @param string $formatted Already formatted ASCII number.
	 * @param string $system    One of the class constants.
	 * @return string
	 */
	public static function localize( string $formatted, string $system = self::LATIN ): string {
		if ( self::PERSIAN === $system ) {
			return self::to_persian_digits( $formatted );
		}

		return $formatted;
	}

	/**
	 * Formats and localises in one step, honouring the plugin settings.
	 *
	 * @param float $value    Value.
	 * @param int   $decimals Decimal places.
	 * @return string
	 */
	public static function money( float $value, int $decimals = 0 ): string {
		$settings = \CafePresso\CafeCore\Core\Settings::all();
		$system   = isset( $settings['general']['numeral_system'] ) ? (string) $settings['general']['numeral_system'] : self::LATIN;
		$decimal  = self::PERSIAN === $system ? '٫' : '.';
		$group    = self::PERSIAN === $system ? '٬' : ',';

		return self::localize( self::format( $value, $decimals, $decimal, $group ), $system );
	}

	/**
	 * Converts a possibly Persian-numeral string to a float. Returns null when the
	 * input is not numeric, so callers can raise a validation error instead of
	 * silently storing 0.
	 *
	 * A comma is a thousands separator only where it groups three digits
	 * ("50,000", "1,250,000.50"). Anywhere else it is a decimal point, which is
	 * what a guest or an owner who types "1,5" for a price means: reading it as
	 * a separator turned one and a half into fifteen.
	 *
	 * @param mixed $value Raw input.
	 * @return float|null
	 */
	public static function to_float( $value ): ?float {
		if ( is_int( $value ) || is_float( $value ) ) {
			return (float) $value;
		}

		if ( ! is_string( $value ) ) {
			return null;
		}

		$clean = self::to_latin_digits( trim( $value ) );
		$clean = str_replace( array( ' ', '٬' ), '', $clean );

		// The Persian decimal separator is always a decimal point.
		$clean = str_replace( '٫', '.', $clean );

		if ( '' === $clean ) {
			return null;
		}

		if ( false !== strpos( $clean, ',' ) ) {
			if ( preg_match( '/^\d{1,3}(,\d{3})+(\.\d+)?$/', $clean ) ) {
				$clean = str_replace( ',', '', $clean );
			} elseif ( preg_match( '/^\d+,\d+$/', $clean ) ) {
				$clean = str_replace( ',', '.', $clean );
			} else {
				return null;
			}
		}

		if ( ! is_numeric( $clean ) ) {
			return null;
		}

		return (float) $clean;
	}

	/**
	 * Rounds money to 4 decimals, the storage precision of DECIMAL(15,4).
	 *
	 * @param float $value Value.
	 * @return float
	 */
	public static function round_money( float $value ): float {
		return round( $value, 4 );
	}
}
