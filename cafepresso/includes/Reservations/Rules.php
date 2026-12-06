<?php
/**
 * Reservation rules.
 *
 * One class answers the only two questions that matter: *may this guest book this
 * table at this time*, and *which times may they pick*. It is deliberately pure —
 * it reads the settings and the opening hours, and takes whatever is already booked
 * as an argument — so the whole booking policy can be tested without a database,
 * and the admin screen and the public form can never disagree.
 *
 * Everything here is in the site timezone and in whole minutes since midnight.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\Reservations;

use CafePresso\CafeCore\Core\Settings;
use CafePresso\CafeCore\Helpers\Jalali;
use CafePresso\CafeCore\Helpers\Numbers;
use CafePresso\CafeCore\Options\OpeningHours;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Policies for a reservation: allowed, why not, and which slots are left.
 */
final class Rules {

	/** How many minutes ahead of "now" a booking may start. */
	const MINUTE = 60;

	/**
	 * Whether the feature is switched on at all.
	 *
	 * @return bool
	 */
	public static function enabled(): bool {
		return (bool) Settings::get( 'reservations.enabled', true );
	}

	/**
	 * Largest party the owner accepts.
	 *
	 * @return int
	 */
	public static function max_party(): int {
		return max( 1, (int) Settings::get( 'reservations.max_party_size', 10 ) );
	}

	/**
	 * Minimum notice, in minutes.
	 *
	 * @return int
	 */
	public static function min_notice(): int {
		return max( 0, (int) Settings::get( 'reservations.min_notice_minutes', 60 ) );
	}

	/**
	 * How far ahead guests may book, in days.
	 *
	 * @return int
	 */
	public static function max_days_ahead(): int {
		return max( 1, (int) Settings::get( 'reservations.max_days_ahead', 30 ) );
	}

	/**
	 * Whether every new reservation waits for the owner.
	 *
	 * @return bool
	 */
	public static function requires_approval(): bool {
		return (bool) Settings::get( 'reservations.require_approval', true );
	}

	/**
	 * Whether guests may pick a specific table.
	 *
	 * @return bool
	 */
	public static function allows_table_choice(): bool {
		return (bool) Settings::get( 'reservations.allow_table_choice', false );
	}

	/**
	 * Seats allowed in one slot; 0 means no cap.
	 *
	 * @return int
	 */
	public static function slot_capacity(): int {
		return max( 0, (int) Settings::get( 'reservations.daily_capacity', 60 ) );
	}

	/**
	 * How long a table stays taken after the booking time.
	 *
	 * @return int
	 */
	public static function turn_minutes(): int {
		return max( 15, (int) Settings::get( 'reservations.turn_minutes', 90 ) );
	}

	/**
	 * Reservation limit per phone number per hour.
	 *
	 * @return int
	 */
	public static function form_rate_limit(): int {
		return max( 1, (int) Settings::get( 'reservations.form_rate_limit', 5 ) );
	}

	/**
	 * Weekday keys the owner closed for reservations.
	 *
	 * @return string[]
	 */
	public static function closed_weekdays(): array {
		$days = Settings::get( 'reservations.closed_weekdays', array() );

		return is_array( $days ) ? array_values( array_filter( array_map( 'strval', $days ) ) ) : array();
	}

	/**
	 * Start times offered on a date, before any booking is considered.
	 *
	 * Intersects the opening hours with the reservation policy: the closing buffer
	 * from the hours screen, the closed weekdays, the booking window and the
	 * minimum notice. The result is what the guest may *choose*; whether a slot
	 * still has room is Availability's question.
	 *
	 * @param string   $date           Y-m-d in the site timezone.
	 * @param int|null $now            Reference timestamp.
	 * @param bool     $enforce_notice Apply the minimum notice. The owner taking a
	 *                                 phone call for tonight is exempt; a guest is not.
	 * @return array<int,array{time:string,minute:int}>
	 */
	public static function slots( string $date, ?int $now = null, bool $enforce_notice = true ): array {
		$now = null === $now ? time() : $now;

		if ( ! self::enabled() || ! self::date_allowed( $date, $now ) || ! self::weekday_allowed( $date ) ) {
			return array();
		}

		$earliest = $enforce_notice ? $now + ( self::min_notice() * self::MINUTE ) : $now;
		$out      = array();

		foreach ( OpeningHours::slots_for( $date ) as $time ) {
			$minute     = OpeningHours::to_minutes( $time );
			$timestamp  = self::timestamp( $date, $minute );

			if ( null === $minute || null === $timestamp || $timestamp < $earliest ) {
				continue;
			}

			$out[] = array(
				'time'   => $time,
				'minute' => $minute,
			);
		}

		return $out;
	}

	/**
	 * Whether a date may be booked at all (window and weekday), ignoring capacity.
	 *
	 * @param string   $date Y-m-d.
	 * @param int|null $now  Reference timestamp.
	 * @return bool
	 */
	public static function date_allowed( string $date, ?int $now = null ): bool {
		$now       = null === $now ? time() : $now;
		$timestamp = OpeningHours::date_to_timestamp( $date );

		if ( null === $timestamp ) {
			return false;
		}

		$today = OpeningHours::date_to_timestamp( (string) wp_date( 'Y-m-d', $now ) );

		if ( null === $today ) {
			return false;
		}

		// Midnights are 23 or 25 hours apart on a daylight-saving change, so the
		// difference is rounded rather than floored: flooring made the last day
		// of the window unreachable every spring.
		$day = (int) round( ( $timestamp - $today ) / DAY_IN_SECONDS );

		return $day >= 0 && $day <= self::max_days_ahead();
	}

	/**
	 * Whether the weekday is open for reservations.
	 *
	 * @param string $date Y-m-d.
	 * @return bool
	 */
	public static function weekday_allowed( string $date ): bool {
		$timestamp = OpeningHours::date_to_timestamp( $date );

		if ( null === $timestamp ) {
			return false;
		}

		$weekday = OpeningHours::weekday_key( $timestamp );

		return ! in_array( $weekday, self::closed_weekdays(), true );
	}

	/**
	 * Validates a complete booking request.
	 *
	 * The order of the checks is the order of a guest's real questions: is the
	 * feature on, is the party a size we seat, is the day bookable, is the time one
	 * we offer, and — only then — is there room.
	 *
	 * @param array<string,mixed> $request {
	 *     @type string $date       Y-m-d.
	 *     @type string $time       HH:MM.
	 *     @type int    $party_size Guests.
	 *     @type int    $table_id   Chosen table, 0 for any.
	 * }
	 * @param array<int,array<string,mixed>> $booked Existing reservations for that date.
	 * @param array<int,array<string,mixed>> $tables Active tables.
	 * @param int|null                       $now    Time reference.
	 * @param bool                           $is_admin Whether the owner is booking.
	 * @return array{ok:bool,code:string,message:string,minute:int,table_id:int,tables:int[]}
	 */
	public static function validate( array $request, array $booked = array(), array $tables = array(), ?int $now = null, bool $is_admin = false ): array {
		$now        = null === $now ? time() : $now;
		$date       = isset( $request['date'] ) ? trim( (string) $request['date'] ) : '';
		$time       = isset( $request['time'] ) ? trim( (string) $request['time'] ) : '';
		$party      = isset( $request['party_size'] ) ? (int) $request['party_size'] : 0;
		$table_id   = isset( $request['table_id'] ) ? (int) $request['table_id'] : 0;

		if ( ! self::enabled() ) {
			return self::fail( 'disabled', __( 'Table reservations are not available right now.', 'cafepresso' ) );
		}

		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
			return self::fail( 'date', __( 'Please choose a date.', 'cafepresso' ) );
		}

		if ( $party < 1 || $party > self::max_party() ) {
			return self::fail(
				'party',
				sprintf(
					/* translators: %d: maximum party size. */
					__( 'We take reservations for up to %d guests. Please call us for a larger group.', 'cafepresso' ),
					self::max_party()
				)
			);
		}

		if ( ! self::date_allowed( $date, $now ) ) {
			return self::fail(
				'window',
				sprintf(
					/* translators: %d: number of days ahead. */
					__( 'You can book up to %d days ahead.', 'cafepresso' ),
					self::max_days_ahead()
				)
			);
		}

		if ( ! self::weekday_allowed( $date ) || ! OpeningHours::is_open_on( $date ) ) {
			return self::fail( 'closed_day', __( 'We are closed on that day.', 'cafepresso' ) );
		}

		$minute = OpeningHours::to_minutes( $time );
		$slots  = self::slots( $date, $now, ! $is_admin );
		$found  = false;

		foreach ( $slots as $slot ) {
			if ( null !== $minute && $slot['minute'] === $minute ) {
				$found = true;
				break;
			}
		}

		if ( ! $found ) {
			return self::fail( 'slot', __( 'That time is not available. Please pick another one.', 'cafepresso' ) );
		}

		$availability = Availability::evaluate( $date, (int) $minute, $party, $booked, $tables, $table_id );

		if ( empty( $availability['ok'] ) ) {
			return self::fail( (string) $availability['code'], (string) $availability['message'] );
		}

		return array(
			'ok'       => true,
			'code'     => '',
			'message'  => '',
			'minute'   => (int) $minute,
			'table_id' => (int) $availability['table_id'],
			'tables'   => (array) $availability['tables'],
		);
	}

	/**
	 * Status a new reservation gets: pending when the owner approves, confirmed
	 * otherwise.
	 *
	 * @return string
	 */
	public static function initial_status(): string {
		return self::requires_approval() ? ReservationStatus::PENDING : ReservationStatus::CONFIRMED;
	}

	/**
	 * Timestamp of a date + minute-of-day in the site timezone.
	 *
	 * @param string $date   Y-m-d.
	 * @param int    $minute Minutes since midnight.
	 * @return int|null
	 */
	public static function timestamp( string $date, int $minute ): ?int {
		if ( null === OpeningHours::date_to_timestamp( $date ) ) {
			return null;
		}

		$time = OpeningHours::from_minutes( $minute );

		// The wall clock, not "midnight plus N minutes": on a daylight-saving
		// change the two differ by an hour, and the booking would be stored an
		// hour away from the time the guest picked.
		$local = \DateTime::createFromFormat( 'Y-m-d H:i:s', $date . ' ' . $time . ':00', wp_timezone() );

		if ( ! $local instanceof \DateTime ) {
			return null;
		}

		// A time that does not exist on this date (the hour the clocks skip) is
		// not a slot: PHP would quietly move it an hour forward.
		return $local->format( 'H:i' ) === $time ? (int) $local->getTimestamp() : null;
	}

	/**
	 * "2026-12-05" as a person reads it.
	 *
	 * @param string $date Y-m-d.
	 * @return string
	 */
	public static function date_label( string $date ): string {
		$timestamp = OpeningHours::date_to_timestamp( $date );

		return null === $timestamp ? $date : Jalali::display( $timestamp, 'D j M Y' );
	}

	/**
	 * "5 Dec" — for a day picker that already shows the weekday beside it.
	 *
	 * @param string $date Y-m-d.
	 * @return string
	 */
	public static function short_date( string $date ): string {
		$timestamp = OpeningHours::date_to_timestamp( $date );

		return null === $timestamp ? $date : Jalali::display( $timestamp, 'j M' );
	}

	/**
	 * "18:30" as a person reads it.
	 *
	 * @param int $minute Minutes since midnight.
	 * @return string
	 */
	public static function time_label( int $minute ): string {
		$settings = Settings::all();
		$system   = isset( $settings['general']['numeral_system'] ) ? (string) $settings['general']['numeral_system'] : Numbers::LATIN;

		return Numbers::localize( OpeningHours::from_minutes( $minute ), $system );
	}

	/**
	 * @param string $code    Code.
	 * @param string $message Message.
	 * @return array{ok:bool,code:string,message:string,minute:int,table_id:int,tables:int[]}
	 */
	private static function fail( string $code, string $message ): array {
		return array(
			'ok'       => false,
			'code'     => $code,
			'message'  => $message,
			'minute'   => 0,
			'table_id' => 0,
			'tables'   => array(),
		);
	}
}
