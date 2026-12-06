<?php
/**
 * Seats, tables and double bookings.
 *
 * Two independent limits decide whether a table can be given away:
 *
 *  1. **Seats per slot.** At most `reservations.daily_capacity` guests in the same
 *     time slot, unless that setting is 0.
 *  2. **A table is busy for the whole turn.** A table booked for 18:00 with a
 *     90-minute turn is taken 18:00–19:30, so a second party cannot be squeezed in
 *     at 18:30 by the slot check alone.
 *
 * The second one is the classic cafe bug: slot capacity says "4 seats left", the
 * same table gets booked twice, and two couples arrive for one table. Everything
 * below is pure computation over rows the caller supplies, so this is testable
 * without a database and identical on the admin and public sides.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\Reservations;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Are there seats and a free table for this party at this minute?
 */
final class Availability {

	/**
	 * Evaluates one requested booking.
	 *
	 * @param string                         $date     Y-m-d.
	 * @param int                            $minute   Minutes since midnight.
	 * @param int                            $party    Guests.
	 * @param array<int,array<string,mixed>> $booked   Reservations for that date (any status that blocks).
	 * @param array<int,array<string,mixed>> $tables   Active tables: id, capacity, is_active.
	 * @param int                            $table_id Requested table id, 0 for "any".
	 * @return array{ok:bool,code:string,message:string,table_id:int,tables:int[],seats_used:int,seats_left:int}
	 */
	public static function evaluate(
		string $date,
		int $minute,
		int $party,
		array $booked,
		array $tables,
		int $table_id = 0
	): array {
		$party = max( 1, $party );

		$capacity = Rules::slot_capacity();
		$used     = self::seats_in_use( $booked, $minute );

		if ( $capacity > 0 && ( $used + $party ) > $capacity ) {
			return self::fail(
				'capacity',
				__( 'That time is fully booked. Please pick another time.', 'cafepresso' ),
				$used,
				max( 0, $capacity - $used )
			);
		}

		// No tables configured at all is a supported way to run: the owner has not
		// drawn a plan yet, so the seats-per-slot cap is the whole answer and the
		// booking is left without a table for the host to seat at the door.
		if ( ! $tables ) {
			return array(
				'ok'         => true,
				'code'       => '',
				'message'    => '',
				'table_id'   => 0,
				'tables'     => array(),
				'seats_used' => $used,
				'seats_left' => $capacity > 0 ? max( 0, $capacity - $used - $party ) : -1,
			);
		}

		$free = self::free_tables( $booked, $tables, $minute, $party );

		if ( ! $free ) {
			// Distinguish "the room is full" from "no single table fits this party",
			// because the answer to the guest is different.
			$fits_any = false;

			foreach ( $tables as $table ) {
				if ( self::is_active( $table ) && (int) $table['capacity'] >= $party ) {
					$fits_any = true;
					break;
				}
			}

			return self::fail(
				$fits_any ? 'table' : 'party_size',
				$fits_any
					? __( 'We have no free table that size at that time.', 'cafepresso' )
					: sprintf(
						/* translators: %d: party size. */
						__( 'We have no table for %d guests. Please call us.', 'cafepresso' ),
						$party
					),
				$used,
				max( 0, $capacity - $used )
			);
		}

		if ( $table_id > 0 ) {
			if ( ! in_array( $table_id, $free, true ) ) {
				$exists = 0;

				foreach ( $tables as $table ) {
					if ( (int) $table['id'] === $table_id ) {
						$exists = (int) $table['capacity'];
						break;
					}
				}

				return self::fail(
					0 === $exists ? 'table_missing' : 'table_taken',
					0 === $exists
						? __( 'That table no longer exists. Please pick another one.', 'cafepresso' )
						: __( 'That table is already reserved at that time. Please pick another one.', 'cafepresso' ),
					$used,
					max( 0, $capacity - $used )
				);
			}

			$chosen = $table_id;
		} else {
			// Smallest table that fits: seating two guests at the six-seater is how a
			// cafe runs out of tables by 20:00.
			$chosen = self::best_fit( $free, $tables, $party );
		}

		return array(
			'ok'        => true,
			'code'      => '',
			'message'   => '',
			'table_id'  => (int) $chosen,
			'tables'    => $free,
			'seats_used' => $used,
			'seats_left' => $capacity > 0 ? max( 0, $capacity - $used - $party ) : -1,
		);
	}

	/**
	 * Seats already committed to a slot, counting a booking as occupying every
	 * slot its table turn overlaps.
	 *
	 * @param array<int,array<string,mixed>> $booked Reservations.
	 * @param int                            $minute Minute to test.
	 * @return int
	 */
	public static function seats_in_use( array $booked, int $minute ): int {
		$used = 0;

		foreach ( $booked as $row ) {
			if ( ! self::blocks( $row ) || ! self::overlaps( $row, $minute ) ) {
				continue;
			}

			$used += max( 1, (int) ( isset( $row['party_size'] ) ? $row['party_size'] : 1 ) );
		}

		return $used;
	}

	/**
	 * Tables that are free at a minute and big enough for the party.
	 *
	 * @param array<int,array<string,mixed>> $booked Reservations.
	 * @param array<int,array<string,mixed>> $tables Tables.
	 * @param int                            $minute Minute.
	 * @param int                            $party  Guests.
	 * @return int[] Table ids, smallest first.
	 */
	public static function free_tables( array $booked, array $tables, int $minute, int $party ): array {
		$busy = array();

		foreach ( $booked as $row ) {
			if ( ! self::blocks( $row ) || ! self::overlaps( $row, $minute ) ) {
				continue;
			}

			$id = isset( $row['table_id'] ) ? (int) $row['table_id'] : 0;

			if ( $id > 0 ) {
				$busy[ $id ] = true;
			}
		}

		$free = array();

		foreach ( $tables as $table ) {
			if ( ! self::is_active( $table ) ) {
				continue;
			}

			$id = (int) ( isset( $table['id'] ) ? $table['id'] : 0 );

			if ( $id <= 0 || isset( $busy[ $id ] ) ) {
				continue;
			}

			if ( (int) ( isset( $table['capacity'] ) ? $table['capacity'] : 0 ) < $party ) {
				continue;
			}

			$free[] = $id;
		}

		usort(
			$free,
			static function ( int $left, int $right ) use ( $tables ): int {
				return self::capacity_of( $tables, $left ) <=> self::capacity_of( $tables, $right );
			}
		);

		return $free;
	}

	/**
	 * How many guests can still be seated at a minute.
	 *
	 * @param array<int,array<string,mixed>> $booked Reservations.
	 * @param array<int,array<string,mixed>> $tables Tables.
	 * @param int                            $minute Minute.
	 * @return int Remaining seats, or -1 when the owner set no cap — the page then
	 *             shows free tables rather than inventing a number.
	 */
	public static function seats_left( array $booked, array $tables, int $minute ): int {
		$capacity = Rules::slot_capacity();

		if ( $capacity <= 0 ) {
			return -1;
		}

		return max( 0, $capacity - self::seats_in_use( $booked, $minute ) );
	}

	/**
	 * Which slots of a date still have room for a party, with the count left.
	 *
	 * @param string                         $date   Y-m-d.
	 * @param int                            $party  Guests.
	 * @param array<int,array<string,mixed>> $booked Reservations for the date.
	 * @param array<int,array<string,mixed>> $tables Tables.
	 * @param int|null                       $now    Time reference.
	 * @return array<int,array{time:string,minute:int,left:int,tables:int[]}>
	 */
	public static function slots( string $date, int $party, array $booked, array $tables, ?int $now = null ): array {
		$out = array();

		foreach ( Rules::slots( $date, $now ) as $slot ) {
			$party_in_slot = max( 1, $party );
			$free          = self::free_tables( $booked, $tables, $slot['minute'], $party_in_slot );

			// In capacity-only mode there is nothing to pick from, so the slot stands
			// or falls on the seats left in it.
			if ( ! $free && $tables ) {
				continue;
			}

			if ( ! $free && ! $tables ) {
				$verdict = self::evaluate( $date, (int) $slot['minute'], $party_in_slot, $booked, $tables );

				if ( empty( $verdict['ok'] ) ) {
					continue;
				}
			}

			$out[] = array(
				'time'   => $slot['time'],
				'minute' => $slot['minute'],
				'left'   => self::seats_left( $booked, $tables, $slot['minute'] ),
				'tables' => $free,
			);
		}

		return $out;
	}

	/**
	 * Whether a reservation still holds seats at a minute.
	 *
	 * Cancelled and "no show" reservations release their table immediately; a
	 * booking blocks from its start until the turn time has passed.
	 *
	 * @param array<string,mixed> $row     Reservation.
	 * @param int                 $minute  Minute to test.
	 * @return bool
	 */
	public static function overlaps( array $row, int $minute ): bool {
		// A row without a minute is not a booking at a time. Minute 0 is: a cafe
		// that takes a midnight table on New Year's Eve takes it, and `0` used to
		// be read as "no start", so that booking held no seats at all.
		if ( ! isset( $row['slot_minute'] ) ) {
			return false;
		}

		$start = (int) $row['slot_minute'];

		$turn = max( 1, Rules::turn_minutes() );

		return $minute >= $start && $minute < ( $start + $turn );
	}

	/**
	 * Whether a stored row occupies a table.
	 *
	 * @param array<string,mixed> $row Reservation.
	 * @return bool
	 */
	public static function blocks( array $row ): bool {
		$status = isset( $row['status'] ) ? (string) $row['status'] : '';

		return ! in_array( $status, array( ReservationStatus::CANCELLED, ReservationStatus::NO_SHOW ), true );
	}

	/**
	 * @param array<string,mixed> $table Table row.
	 * @return bool
	 */
	private static function is_active( array $table ): bool {
		return isset( $table['is_active'] ) ? (bool) (int) $table['is_active'] : true;
	}

	/**
	 * @param array<int,array<string,mixed>> $tables Tables.
	 * @param int                            $id     Table id.
	 * @return int
	 */
	private static function capacity_of( array $tables, int $id ): int {
		foreach ( $tables as $table ) {
			if ( (int) ( isset( $table['id'] ) ? $table['id'] : 0 ) === $id ) {
				return (int) ( isset( $table['capacity'] ) ? $table['capacity'] : 0 );
			}
		}

		return 0;
	}

	/**
	 * @param int[]                          $free   Free table ids.
	 * @param array<int,array<string,mixed>> $tables Tables.
	 * @param int                            $party  Guests.
	 * @return int
	 */
	private static function best_fit( array $free, array $tables, int $party ): int {
		$best     = 0;
		$best_cap = PHP_INT_MAX;

		foreach ( $free as $id ) {
			$capacity = self::capacity_of( $tables, $id );

			if ( $capacity < $party ) {
				continue;
			}

			if ( $capacity < $best_cap ) {
				$best     = $id;
				$best_cap = $capacity;
			}
		}

		return $best;
	}

	/**
	 * @param string $code     Code.
	 * @param string $message  Message.
	 * @param int    $used     Seats used.
	 * @param int    $left     Seats left.
	 * @return array{ok:bool,code:string,message:string,table_id:int,tables:int[],seats_used:int,seats_left:int}
	 */
	private static function fail( string $code, string $message, int $used, int $left ): array {
		return array(
			'ok'         => false,
			'code'       => $code,
			'message'    => $message,
			'table_id'   => 0,
			'tables'     => array(),
			'seats_used' => $used,
			'seats_left' => $left,
		);
	}
}
