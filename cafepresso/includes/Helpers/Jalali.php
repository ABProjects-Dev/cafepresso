<?php
/**
 * Jalali (Solar Hijri) calendar conversion.
 *
 * Ported from the well-known jalaali algorithm (Borkowski / jalaali-js by
 * Behrang Noruzi Niya, MIT). Implemented here because:
 *  - the host may not have ext-intl or the intl calendar data;
 *  - Composer packages are not shipped at runtime;
 *  - the algorithm is deterministic and testable, which a "guess + 621" is not.
 *
 * @see https://github.com/jalaali/jalaali-js
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\Helpers;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Converts between Gregorian and Jalali dates.
 *
 * Valid Jalali years: 1178 to 3178 (the algorithm's supported window).
 */
final class Jalali {

	/**
	 * Month names in Persian.
	 *
	 * @return string[]
	 */
	public static function month_names(): array {
		return array(
			__( 'Farvardin', 'cafepresso' ),
			__( 'Ordibehesht', 'cafepresso' ),
			__( 'Khordad', 'cafepresso' ),
			__( 'Tir', 'cafepresso' ),
			__( 'Mordad', 'cafepresso' ),
			__( 'Shahrivar', 'cafepresso' ),
			__( 'Mehr', 'cafepresso' ),
			__( 'Aban', 'cafepresso' ),
			__( 'Azar', 'cafepresso' ),
			__( 'Dey', 'cafepresso' ),
			__( 'Bahman', 'cafepresso' ),
			__( 'Esfand', 'cafepresso' ),
		);
	}

	/**
	 * Weekday names, Sunday first (matches the Gregorian `w` index).
	 *
	 * @return string[]
	 */
	public static function weekday_names(): array {
		return array(
			__( 'Sunday', 'cafepresso' ),
			__( 'Monday', 'cafepresso' ),
			__( 'Tuesday', 'cafepresso' ),
			__( 'Wednesday', 'cafepresso' ),
			__( 'Thursday', 'cafepresso' ),
			__( 'Friday', 'cafepresso' ),
			__( 'Saturday', 'cafepresso' ),
		);
	}

	/**
	 * Converts a Gregorian date to Jalali.
	 *
	 * @param int $gy Gregorian year.
	 * @param int $gm Gregorian month.
	 * @param int $gd Gregorian day.
	 * @return array{jy:int,jm:int,jd:int}
	 * @throws \InvalidArgumentException On an invalid Gregorian date.
	 */
	public static function from_gregorian( int $gy, int $gm, int $gd ): array {
		if ( ! checkdate( $gm, $gd, $gy ) ) {
			throw new \InvalidArgumentException( 'Invalid Gregorian date.' );
		}

		return self::d2j( self::g2d( $gy, $gm, $gd ) );
	}

	/**
	 * Converts a Jalali date to Gregorian.
	 *
	 * @param int $jy Jalali year.
	 * @param int $jm Jalali month.
	 * @param int $jd Jalali day.
	 * @return array{gy:int,gm:int,gd:int}
	 * @throws \InvalidArgumentException On an invalid Jalali date.
	 */
	public static function to_gregorian( int $jy, int $jm, int $jd ): array {
		if ( $jm < 1 || $jm > 12 || $jd < 1 || $jd > 31 ) {
			throw new \InvalidArgumentException( 'Invalid Jalali date.' );
		}

		if ( ! self::is_valid( $jy, $jm, $jd ) ) {
			throw new \InvalidArgumentException( 'Invalid Jalali date.' );
		}

		return self::d2g( self::j2d( $jy, $jm, $jd ) );
	}

	/**
	 * Whether a Jalali date exists (handles Esfand's 29/30 days).
	 *
	 * @param int $jy Year.
	 * @param int $jm Month.
	 * @param int $jd Day.
	 * @return bool
	 */
	public static function is_valid( int $jy, int $jm, int $jd ): bool {
		if ( $jm < 1 || $jm > 12 || $jd < 1 ) {
			return false;
		}

		if ( $jy < 1178 || $jy > 3177 ) {
			return false;
		}

		$max = $jm <= 6 ? 31 : ( $jm <= 11 ? 30 : ( self::is_leap( $jy ) ? 30 : 29 ) );

		return $jd <= $max;
	}

	/**
	 * Whether a Jalali year is a leap year (30 days in Esfand).
	 *
	 * @param int $jy Jalali year.
	 * @return bool
	 */
	public static function is_leap( int $jy ): bool {
		$cal = self::jal_cal( $jy, false );
		return 0 === $cal['leap'];
	}

	/**
	 * Number of days in a Jalali month.
	 *
	 * @param int $jy Year.
	 * @param int $jm Month.
	 * @return int
	 */
	public static function month_length( int $jy, int $jm ): int {
		if ( $jm <= 6 ) {
			return 31;
		}
		if ( $jm <= 11 ) {
			return 30;
		}
		return self::is_leap( $jy ) ? 30 : 29;
	}

	/**
	 * Formats a timestamp as a Jalali date string.
	 *
	 * @param int    $timestamp Unix timestamp.
	 * @param string $format    Date tokens: Y y m n d j N l D F M t, and the time
	 *                          tokens H G i g s a A.
	 * @return string
	 */
	public static function format( int $timestamp, string $format = 'Y/m/d' ): string {
		$local = self::local( $timestamp );
		$jal   = self::from_gregorian( (int) $local->format( 'Y' ), (int) $local->format( 'n' ), (int) $local->format( 'j' ) );
		$wday  = (int) $local->format( 'w' );
		$hour  = (int) $local->format( 'G' );

		$replacements = array(
			'Y' => sprintf( '%04d', $jal['jy'] ),
			'y' => sprintf( '%02d', $jal['jy'] % 100 ),
			'm' => sprintf( '%02d', $jal['jm'] ),
			'n' => (string) $jal['jm'],
			'd' => sprintf( '%02d', $jal['jd'] ),
			'j' => (string) $jal['jd'],
			// ISO weekday, 1 (Monday) to 7 (Sunday). The weekday is the same day
			// in both calendars; it used to answer with the day of the month.
			'N' => (string) ( 0 === $wday ? 7 : $wday ),
			'l' => self::weekday_names()[ $wday ],
			// Persian has no short forms, so D and M are the full names.
			'D' => self::weekday_names()[ $wday ],
			'F' => self::month_names()[ $jal['jm'] - 1 ],
			'M' => self::month_names()[ $jal['jm'] - 1 ],
			't' => (string) self::month_length( $jal['jy'], $jal['jm'] ),
			'H' => sprintf( '%02d', $hour ),
			'G' => (string) $hour,
			'i' => $local->format( 'i' ),
			's' => $local->format( 's' ),
			'g' => (string) ( 0 === $hour % 12 ? 12 : $hour % 12 ),
			'a' => $hour < 12 ? 'am' : 'pm',
			'A' => $hour < 12 ? 'AM' : 'PM',
		);

		$output = '';
		$length = strlen( $format );
		for ( $i = 0; $i < $length; $i++ ) {
			$char   = $format[ $i ];
			$output .= isset( $replacements[ $char ] ) ? $replacements[ $char ] : $char;
		}

		return $output;
	}

	/**
	 * Whether people should read dates in the Jalali calendar.
	 *
	 * @return bool
	 */
	public static function is_enabled(): bool {
		return 'jalali' === (string) \CafePresso\CafeCore\Core\Settings::get( 'general.date_format', 'jalali' );
	}

	/**
	 * A date for people, in the calendar and numerals the site chose.
	 *
	 * @param int    $timestamp Unix timestamp.
	 * @param string $format    Date tokens, as wp_date() and {@see format()} read them.
	 * @return string
	 */
	public static function display( int $timestamp, string $format ): string {
		if ( ! self::is_enabled() ) {
			return function_exists( 'wp_date' ) ? (string) wp_date( $format, $timestamp ) : gmdate( $format, $timestamp );
		}

		$system = (string) \CafePresso\CafeCore\Core\Settings::get( 'general.numeral_system', Numbers::LATIN );

		return Numbers::localize( self::format( $timestamp, $format ), $system );
	}

	/**
	 * The timestamp as a wall clock in the site's timezone.
	 *
	 * @param int $timestamp Unix timestamp.
	 * @return \DateTimeImmutable
	 */
	private static function local( int $timestamp ): \DateTimeImmutable {
		$utc = new \DateTimeImmutable( '@' . $timestamp );

		if ( function_exists( 'wp_timezone' ) ) {
			$zone = wp_timezone();

			if ( $zone instanceof \DateTimeZone ) {
				return $utc->setTimezone( $zone );
			}
		}

		// Last resort: the offset WordPress stores. It knows nothing of
		// daylight-saving rules, but it beats UTC.
		$offset = (int) round( (float) get_option( 'gmt_offset' ) * HOUR_IN_SECONDS );

		return $utc->modify( ( $offset < 0 ? '-' : '+' ) . abs( $offset ) . ' seconds' );
	}

	/*
	 * ---------------------------------------------------------------------
	 * Algorithm internals
	 * ------------------------------------------------------------------ */

	/**
	 * Truncating division (matches JS ~~(a/b) for negatives).
	 *
	 * @param int $a Dividend.
	 * @param int $b Divisor.
	 * @return int
	 */
	private static function div( int $a, int $b ): int {
		return intdiv( $a, $b );
	}

	/**
	 * Remainder that follows the same truncation as div().
	 *
	 * @param int $a Dividend.
	 * @param int $b Divisor.
	 * @return int
	 */
	private static function mod( int $a, int $b ): int {
		return $a - self::div( $a, $b ) * $b;
	}

	/**
	 * Julian Day Number from a Gregorian date.
	 *
	 * @param int $gy Year.
	 * @param int $gm Month.
	 * @param int $gd Day.
	 * @return int
	 */
	private static function g2d( int $gy, int $gm, int $gd ): int {
		$d = self::div( ( $gy + self::div( $gm - 8, 6 ) + 100100 ) * 1461, 4 )
			+ self::div( 153 * self::mod( $gm + 9, 12 ) + 2, 5 )
			+ $gd - 34840408;

		return $d - self::div( self::div( $gy + 100100 + self::div( $gm - 8, 6 ), 100 ) * 3, 4 ) + 752;
	}

	/**
	 * Gregorian date from a Julian Day Number.
	 *
	 * @param int $jdn Julian Day Number.
	 * @return array{gy:int,gm:int,gd:int}
	 */
	private static function d2g( int $jdn ): array {
		$j = 4 * $jdn + 139361631;
		$j = $j + self::div( self::div( 4 * $jdn + 183187720, 146097 ) * 3, 4 ) * 4 - 3908;

		$i  = self::div( self::mod( $j, 1461 ), 4 ) * 5 + 308;
		$gd = self::div( self::mod( $i, 153 ), 5 ) + 1;
		$gm = self::mod( self::div( $i, 153 ), 12 ) + 1;
		$gy = self::div( $j, 1461 ) - 100100 + self::div( 8 - $gm, 6 );

		return array(
			'gy' => $gy,
			'gm' => $gm,
			'gd' => $gd,
		);
	}

	/**
	 * Julian Day Number from a Jalali date.
	 *
	 * @param int $jy Year.
	 * @param int $jm Month.
	 * @param int $jd Day.
	 * @return int
	 */
	private static function j2d( int $jy, int $jm, int $jd ): int {
		$r = self::jal_cal( $jy, true );

		return self::g2d( $r['gy'], 3, $r['march'] )
			+ ( $jm - 1 ) * 31
			- self::div( $jm, 7 ) * ( $jm - 7 )
			+ $jd - 1;
	}

	/**
	 * Jalali date from a Julian Day Number.
	 *
	 * @param int $jdn Julian Day Number.
	 * @return array{jy:int,jm:int,jd:int}
	 */
	private static function d2j( int $jdn ): array {
		$g   = self::d2g( $jdn );
		$jy  = $g['gy'] - 621;
		$r   = self::jal_cal( $jy, false );
		$jdn1f = self::g2d( $g['gy'], 3, $r['march'] );

		$k = $jdn - $jdn1f;

		if ( $k >= 0 ) {
			if ( $k <= 185 ) {
				return array(
					'jy' => $jy,
					'jm' => 1 + self::div( $k, 31 ),
					'jd' => self::mod( $k, 31 ) + 1,
				);
			}
			$k -= 186;
		} else {
			$jy -= 1;
			$k  += 179;
			if ( 1 === $r['leap'] ) {
				$k += 1;
			}
		}

		return array(
			'jy' => $jy,
			'jm' => 7 + self::div( $k, 30 ),
			'jd' => self::mod( $k, 30 ) + 1,
		);
	}

	/**
	 * Core Jalali year arithmetic.
	 *
	 * @param int  $jy          Jalali year.
	 * @param bool $without_leap Skip the leap computation when only `march` is needed.
	 * @return array{leap:int,gy:int,march:int}
	 * @throws \InvalidArgumentException For years outside the supported window.
	 */
	private static function jal_cal( int $jy, bool $without_leap ): array {
		$breaks = array( -61, 9, 38, 199, 426, 686, 756, 818, 1111, 1181, 1210, 1635, 2060, 2097, 2192, 2262, 2324, 2394, 2456, 3178 );
		$bl     = count( $breaks );
		$gy     = $jy + 621;
		$leap_j = -14;
		$jp     = $breaks[0];

		if ( $jy < $jp || $jy >= $breaks[ $bl - 1 ] ) {
			throw new \InvalidArgumentException( 'Invalid Jalali year ' . $jy );
		}

		$jump = 0;
		for ( $i = 1; $i < $bl; $i++ ) {
			$jm   = $breaks[ $i ];
			$jump = $jm - $jp;
			if ( $jy < $jm ) {
				break;
			}
			$leap_j = $leap_j + self::div( $jump, 33 ) * 8 + self::div( self::mod( $jump, 33 ), 4 );
			$jp     = $jm;
		}

		$n      = $jy - $jp;
		$leap_j = $leap_j + self::div( $n, 33 ) * 8 + self::div( self::mod( $n, 33 ) + 3, 4 );
		if ( 4 === self::mod( $jump, 33 ) && 4 === $jump - $n ) {
			$leap_j += 1;
		}

		$leap_g = self::div( $gy, 4 ) - self::div( ( self::div( $gy, 100 ) + 1 ) * 3, 4 ) - 150;
		$march  = 20 + $leap_j - $leap_g;
		$leap   = 0;

		if ( ! $without_leap ) {
			if ( $jump - $n < 6 ) {
				$n = $n - $jump + self::div( $jump + 4, 33 ) * 33;
			}
			$leap = self::mod( self::mod( $n + 1, 33 ) - 1, 4 );
			if ( -1 === $leap ) {
				$leap = 4;
			}
		}

		return array(
			'leap'  => $leap,
			'gy'    => $gy,
			'march' => $march,
		);
	}
}
