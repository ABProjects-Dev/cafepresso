<?php
/**
 * The day sheet.
 *
 * One date, one row per slot, one column per table, plus a column for parties with
 * no table assigned. This is the shape a host actually works from at the door: they
 * read down a time and across the room, not through a list sorted by booking id.
 *
 * Pure: it takes rows and returns cells, so the same grid can be tested, and a
 * future print view or REST endpoint reuses it.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\Reservations;

use CafePresso\CafeCore\Helpers\Jalali;
use CafePresso\CafeCore\Options\OpeningHours;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Builds a day grid of slots × tables.
 */
final class Calendar {

	/**
	 * Grid for one date.
	 *
	 * @param string                         $date   Y-m-d.
	 * @param array<int,array<string,mixed>> $booked Bookings for that date.
	 * @param array<int,array<string,mixed>> $tables Active tables.
	 * @param int|null                       $now    Time reference.
	 * @return array{
	 *     date:string,
	 *     label:string,
	 *     open:bool,
	 *     columns:array<int,array{id:int,name:string,capacity:int}>,
	 *     rows:array<int,array{time:string,minute:int,label:string,cells:array<string,array<int,array<string,mixed>>>,unassigned:array<int,array<string,mixed>>,seats:int,total:int}>,
	 *     counts:array<string,int>,
	 *     guests:int
	 * }
	 */
	public static function day( string $date, array $booked, array $tables, ?int $now = null ): array {
		$columns = array();
		$cells   = array();

		foreach ( $tables as $table ) {
			$id = (int) ( isset( $table['id'] ) ? $table['id'] : 0 );

			if ( $id <= 0 ) {
				continue;
			}

			$columns[] = array(
				'id'       => $id,
				'name'     => (string) ( isset( $table['name'] ) ? $table['name'] : '' ),
				'capacity' => (int) ( isset( $table['capacity'] ) ? $table['capacity'] : 0 ),
			);

			$cells[ $id ] = array();
		}

		$counts     = array();
		$unassigned = array();
		$guests     = 0;

		foreach ( $booked as $row ) {
			$status = (string) ( isset( $row['status'] ) ? $row['status'] : '' );

			$counts[ $status ] = isset( $counts[ $status ] ) ? $counts[ $status ] + 1 : 1;

			if ( ! ReservationStatus::is_open( $status ) ) {
				continue;
			}

			$guests += (int) ( isset( $row['party_size'] ) ? $row['party_size'] : 0 );

			$table_id = (int) ( isset( $row['table_id'] ) ? $row['table_id'] : 0 );

			if ( $table_id > 0 && isset( $cells[ $table_id ] ) ) {
				$cells[ $table_id ][] = $row;
			} else {
				$unassigned[] = $row;
			}
		}

		$rows    = array();
		$minutes = array();

		// Every time that either the policy offers or a booking occupies, so an
		// out-of-policy booking (made before the hours changed) is still visible.
		foreach ( Rules::slots( $date, $now ) as $slot ) {
			$minutes[ (int) $slot['minute'] ] = true;
		}

		foreach ( $booked as $row ) {
			if ( ReservationStatus::is_open( (string) $row['status'] ) ) {
				$minutes[ (int) $row['slot_minute'] ] = true;
			}
		}

		ksort( $minutes );

		foreach ( array_keys( $minutes ) as $minute ) {
			$minute = (int) $minute;
			$row    = array(
				'time'       => OpeningHours::from_minutes( $minute ),
				'minute'     => $minute,
				'label'      => Rules::time_label( $minute ),
				'cells'      => array(),
				'unassigned' => array(),
				'seats'      => 0,
				'total'      => 0,
			);

			foreach ( $columns as $column ) {
				$row['cells'][ $column['id'] ] = array();

				foreach ( $cells[ $column['id'] ] as $booking ) {
					if ( Availability::overlaps( $booking, $minute ) ) {
						$row['cells'][ $column['id'] ][] = $booking;
					}
				}
			}

			foreach ( $unassigned as $booking ) {
				if ( Availability::overlaps( $booking, $minute ) ) {
					$row['unassigned'][] = $booking;
				}
			}

			$row['seats'] = Availability::seats_in_use( $booked, $minute );
			$row['total'] = Rules::slot_capacity();

			$rows[] = $row;
		}

		return array(
			'date'    => $date,
			'label'   => Rules::date_label( $date ),
			'open'    => OpeningHours::is_open_on( $date ) && Rules::weekday_allowed( $date ),
			'columns' => $columns,
			'rows'    => $rows,
			'counts'  => $counts,
			'guests'  => $guests,
		);
	}

	/**
	 * The seven dates around a date, for the owner stepping through the week.
	 *
	 * @param string $date Y-m-d.
	 * @param int    $span Days before and after.
	 * @return array<int,array{date:string,label:string,weekday:string,today:bool,current:bool}>
	 */
	public static function strip( string $date, int $span = 3 ): array {
		$today = (string) wp_date( 'Y-m-d' );
		$out   = array();

		for ( $offset = -$span; $offset <= $span; $offset++ ) {
			// Whole days in the site's timezone, so the strip never repeats or
			// skips a date across a daylight-saving change.
			$stamp = OpeningHours::shift_date( $date, $offset );

			if ( null === $stamp ) {
				return array();
			}

			$key = (string) wp_date( 'Y-m-d', $stamp );

			$out[] = array(
				'date'    => $key,
				'label'   => Jalali::display( $stamp, 'j M' ),
				'weekday' => Jalali::display( $stamp, 'D' ),
				'today'   => $key === $today,
				'current' => $key === $date,
			);
		}

		return $out;
	}
}
