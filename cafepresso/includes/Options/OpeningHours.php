<?php
/**
 * Opening hours logic.
 *
 * Pure functions over the settings array, so the same rules drive the public
 * "open now" badge, the reservation availability engine (Phase 5) and the admin
 * screen. Times are "HH:MM" in the site timezone.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\Options;

use CafePresso\CafeCore\Core\Schema;
use CafePresso\CafeCore\Core\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Answers "are we open at this moment?" and "is there a slot on that date?".
 */
final class OpeningHours {

	/**
	 * Normalised weekly schedule.
	 *
	 * @return array<string,array{closed:bool,open:string,close:string}>
	 */
	public static function week(): array {
		$week = Settings::get( 'hours.weekly', array() );

		// Guards against a truncated option: every day must exist.
		return Schema::sanitize_week( is_array( $week ) ? $week : array() );
	}

	/**
	 * Weekday key for a timestamp in the site timezone.
	 *
	 * @param int|null $timestamp Timestamp.
	 * @return string
	 */
	public static function weekday_key( ?int $timestamp = null ): string {
		$timestamp = null === $timestamp ? time() : $timestamp;

		// The numeric weekday, never `wp_date( 'l' )`. WordPress answers `l`
		// in the site's language, so on a Persian or German site the key came
		// back as "جمعه" or "Freitag", matched nothing in the weekly schedule,
		// and every day was reported closed — no opening hours, no slots.
		$keys  = array_keys( Schema::weekday_choices() );
		$index = (int) wp_date( 'w', $timestamp );

		return isset( $keys[ $index ] ) ? (string) $keys[ $index ] : 'sunday';
	}

	/**
	 * Schedule of one weekday.
	 *
	 * @param string $key Weekday key ("monday").
	 * @return array{closed:bool,open:string,close:string}
	 */
	public static function day( string $key ): array {
		$week = self::week();

		if ( isset( $week[ $key ] ) ) {
			return $week[ $key ];
		}

		return array(
			'closed' => true,
			'open'   => '',
			'close'  => '',
		);
	}

	/**
	 * Whether the cafe is open at the given moment, taking a special-hours
	 * exception for that date into account.
	 *
	 * @param int|null $timestamp Timestamp.
	 * @return array{open:bool,open_at:string,close_at:string,reason:string}
	 */
	public static function status( ?int $timestamp = null ): array {
		$timestamp = null === $timestamp ? time() : $timestamp;
		$date      = (string) wp_date( 'Y-m-d', $timestamp );

		$exception = SpecialHours::for_date( $date );

		if ( null !== $exception ) {
			if ( $exception['is_closed'] ) {
				return array(
					'open'     => false,
					'open_at'  => '',
					'close_at' => '',
					'reason'   => 'special_closed',
				);
			}

			$schedule = array(
				'closed' => false,
				'open'   => $exception['open'],
				'close'  => $exception['close'],
			);
		} else {
			$schedule = self::day( self::weekday_key( $timestamp ) );
		}

		if ( ! empty( $schedule['closed'] ) || '' === $schedule['open'] || '' === $schedule['close'] ) {
			return array(
				'open'     => false,
				'open_at'  => '',
				'close_at' => '',
				'reason'   => 'closed_day',
			);
		}

		$now = (string) wp_date( 'H:i', $timestamp );

		return array(
			'open'     => ( $now >= $schedule['open'] && $now < $schedule['close'] ),
			'open_at'  => $schedule['open'],
			'close_at' => $schedule['close'],
			'reason'   => ( $now < $schedule['open'] ) ? 'before_opening' : ( ( $now >= $schedule['close'] ) ? 'after_closing' : 'open' ),
		);
	}

	/**
	 * Whether a date is a working day (open at all), ignoring the time of day.
	 *
	 * @param string $date Y-m-d in the site timezone.
	 * @return bool
	 */
	public static function is_open_on( string $date ): bool {
		$exception = SpecialHours::for_date( $date );

		if ( null !== $exception ) {
			return ! $exception['is_closed'];
		}

		$timestamp = self::date_to_timestamp( $date );

		if ( null === $timestamp ) {
			return false;
		}

		$day = self::day( self::weekday_key( $timestamp ) );

		return empty( $day['closed'] ) && '' !== $day['open'] && '' !== $day['close'];
	}

	/**
	 * Opening window of a date, or null when closed.
	 *
	 * @param string $date Y-m-d.
	 * @return array{open:string,close:string}|null
	 */
	public static function window_for( string $date ): ?array {
		$exception = SpecialHours::for_date( $date );

		if ( null !== $exception ) {
			if ( $exception['is_closed'] ) {
				return null;
			}

			return array(
				'open'  => $exception['open'],
				'close' => $exception['close'],
			);
		}

		$timestamp = self::date_to_timestamp( $date );

		if ( null === $timestamp ) {
			return null;
		}

		$day = self::day( self::weekday_key( $timestamp ) );

		if ( ! empty( $day['closed'] ) || '' === $day['open'] || '' === $day['close'] ) {
			return null;
		}

		return array(
			'open'  => $day['open'],
			'close' => $day['close'],
		);
	}

	/**
	 * Bookable start times for a date, in slot steps, respecting the closing
	 * buffer from the settings.
	 *
	 * @param string $date Y-m-d.
	 * @return string[] "HH:MM" list, empty when closed.
	 */
	public static function slots_for( string $date ): array {
		$window = self::window_for( $date );

		if ( null === $window ) {
			return array();
		}

		$step   = max( 5, (int) Settings::get( 'hours.slot_resolution', 30 ) );
		$buffer = max( 0, (int) Settings::get( 'hours.last_reservation', 30 ) );

		$start = self::to_minutes( $window['open'] );
		$end   = self::to_minutes( $window['close'] ) - $buffer;

		if ( null === $start || null === $end || $end < $start ) {
			return array();
		}

		$slots = array();

		for ( $minute = $start; $minute <= $end; $minute += $step ) {
			$slots[] = self::from_minutes( $minute );
		}

		return $slots;
	}

	/**
	 * "HH:MM" to minutes since midnight.
	 *
	 * @param string $time Time.
	 * @return int|null
	 */
	public static function to_minutes( string $time ): ?int {
		if ( ! preg_match( '/^(\d{2}):(\d{2})$/', $time, $matches ) ) {
			return null;
		}

		$hours   = (int) $matches[1];
		$minutes = (int) $matches[2];

		// "24:00" or "09:75" parse as numbers but are not valid clock times.
		if ( $hours > 23 || $minutes > 59 ) {
			return null;
		}

		return ( $hours * 60 ) + $minutes;
	}

	/**
	 * Minutes since midnight to "HH:MM".
	 *
	 * @param int $minutes Minutes.
	 * @return string
	 */
	public static function from_minutes( int $minutes ): string {
		// Clamp instead of wrapping: "25:00" would silently become "01:00" and
		// turn a closing time into an opening time.
		$minutes = max( 0, min( 1439, $minutes ) );

		return sprintf( '%02d:%02d', intdiv( $minutes, 60 ), $minutes % 60 );
	}

	/**
	 * Parses a Y-m-d string at midnight in the site timezone.
	 *
	 * @param string $date Date.
	 * @return int|null
	 */
	public static function date_to_timestamp( string $date ): ?int {
		if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m ) ) {
			return null;
		}

		if ( ! checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
			return null;
		}

		$local = \DateTime::createFromFormat( 'Y-m-d H:i:s', $date . ' 00:00:00', wp_timezone() );

		return $local instanceof \DateTime ? (int) $local->getTimestamp() : null;
	}

	/**
	 * Local midnight of a date moved by whole days, in the site timezone.
	 *
	 * Adding `N * DAY_IN_SECONDS` to a timestamp is not the same thing on a
	 * daylight-saving change: the result lands at 23:00 or 01:00 and the date
	 * shifts with it.
	 *
	 * @param string $date Y-m-d.
	 * @param int    $days Days to move, negative for the past.
	 * @return int|null Timestamp, or null when the date is not a date.
	 */
	public static function shift_date( string $date, int $days ): ?int {
		$base = self::date_to_timestamp( $date );

		if ( null === $base ) {
			return null;
		}

		$local = ( new \DateTime( '@' . $base ) )->setTimezone( wp_timezone() );
		$local->modify( sprintf( '%+d day', $days ) );

		return (int) $local->getTimestamp();
	}

	/**
	 * Human summary of the week for the front end.
	 *
	 * @return array<int,array{day:string,label:string,short:string,closed:bool,open:string,close:string}>
	 */
	public static function summary(): array {
		$week  = self::week();
		$label = Schema::weekday_choices();
		$order = array_keys( $label );
		$out   = array();

		// A reference week for the short names: 2026-01-04 is a Sunday.
		$reference = '2026-01-04';

		foreach ( $label as $key => $name ) {
			$day   = isset( $week[ $key ] ) ? $week[ $key ] : array( 'closed' => true, 'open' => '', 'close' => '' );
			$index = (int) array_search( $key, $order, true );
			$stamp = self::shift_date( $reference, $index );

			$out[] = array(
				'day'    => $key,
				'label'  => $name,
				// The short name is the one the site language uses ("Mon", or
				// "دوشنبه" in Persian, which has no abbreviations). Cutting the
				// full name to three letters chopped a Persian word in half.
				'short'  => null === $stamp ? $name : (string) wp_date( 'D', $stamp ),
				'closed' => (bool) $day['closed'],
				'open'   => (string) $day['open'],
				'close'  => (string) $day['close'],
			);
		}

		return $out;
	}
}
