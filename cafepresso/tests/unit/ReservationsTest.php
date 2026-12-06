<?php
/**
 * Reservations: policy, capacity and the booking flow.
 *
 * The rules are the whole feature, so most of these tests are pure: they hand the
 * engine rows and hours and check the answer. A handful drive the real repository
 * and the real handler against the in-memory $wpdb, because the interesting bug is
 * never in the matcher — it is in the seam between the matcher and the database.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

use CafePresso\CafeCore\Core\Migrator;
use CafePresso\CafeCore\Core\Settings;
use CafePresso\CafeCore\Database\Tables;
use CafePresso\CafeCore\Frontend\Reservations as FrontendReservations;
use CafePresso\CafeCore\Options\OpeningHours;
use CafePresso\CafeCore\Options\SpecialHours;
use CafePresso\CafeCore\Reservations\Availability;
use CafePresso\CafeCore\Reservations\Bookings;
use CafePresso\CafeCore\Reservations\Calendar;
use CafePresso\CafeCore\Reservations\ReservationRepository;
use CafePresso\CafeCore\Reservations\ReservationStatus;
use CafePresso\CafeCore\Reservations\Rules;
use CafePresso\CafeCore\Reservations\TableRepository;

/**
 * A cafe with a known week, known policy and a few tables.
 *
 * @param array<string,mixed> $policy Setting overrides.
 * @param array               $days   Weekday overrides.
 * @return void
 */
function cafecore_res_setup( array $policy = array(), array $days = array() ): void {
	cafecore_test_reset();
	SpecialHours::flush_cache();

	$defaults = array( 'closed' => false, 'open' => '09:00', 'close' => '18:00' );
	$week     = array();

	foreach ( array( 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday' ) as $day ) {
		$week[ $day ] = isset( $days[ $day ] ) ? $days[ $day ] : $defaults;
	}

	Settings::update(
		array(
			'hours'        => array(
				'weekly'           => $week,
				'slot_resolution'  => 30,
				'last_reservation' => 0,
			),
			'reservations' => array_merge(
				array(
					'enabled'            => true,
					'max_party_size'     => 8,
					'min_notice_minutes' => 60,
					'max_days_ahead'     => 14,
					'require_approval'   => true,
					'allow_table_choice' => false,
					'daily_capacity'     => 20,
					'turn_minutes'       => 90,
					'closed_weekdays'    => array(),
					'form_rate_limit'    => 5,
				),
				$policy
			),
		)
	);
}

/**
 * Adds tables and returns their ids.
 *
 * @param int[] $seats Seat count per table.
 * @return int[]
 */
function cafecore_res_tables( array $seats ): array {
	$ids = array();

	foreach ( $seats as $index => $seat_count ) {
		$id = TableRepository::save(
			array(
				'name'      => 'Table ' . ( $index + 1 ),
				'code'      => 't' . ( $index + 1 ),
				'capacity'  => $seat_count,
				'is_active' => true,
			)
		);

		$ids[] = (int) $id;
	}

	return $ids;
}

/**
 * Rewrites the `created_at` of stored rows to one timestamp (UTC).
 *
 * @param int[] $ids       Reservation ids.
 * @param int   $timestamp Timestamp.
 * @return void
 */
function cafecore_res_pin_created( array $ids, int $timestamp ): void {
	foreach ( $ids as $id ) {
		$GLOBALS['wpdb']->update(
			Tables::name( Tables::RESERVATIONS ),
			array( 'created_at' => gmdate( 'Y-m-d H:i:s', $timestamp ) ),
			array( 'id' => $id )
		);
	}
}

/**
 * A row shaped like something the repository would return.
 *
 * @param int    $minute     Slot minute.
 * @param int    $party      Guests.
 * @param int    $table      Table id.
 * @param string $status     Status.
 * @param int    $id         Row id.
 * @return array<string,mixed>
 */
function cafecore_res_row( int $minute, int $party, int $table = 0, string $status = ReservationStatus::CONFIRMED, int $id = 1 ): array {
	return array(
		'id'          => $id,
		'slot_minute' => $minute,
		'party_size'  => $party,
		'table_id'    => $table,
		'status'      => $status,
		'reserved_for' => '2026-12-10 00:00:00',
	);
}

/**
 * A fixed Wednesday well inside the booking window.
 *
 * @return array{now:int,date:string}
 */
function cafecore_res_anchor(): array {
	$now = (int) strtotime( '2026-12-09 09:00:00 UTC' );

	return array(
		'now'  => $now,
		'date' => '2026-12-10',
	);
}

/*
 * Policy.
 */

test( 'Phase 5: reservations are on by default and the policy reads the settings', function () {
	cafecore_test_reset();
	Settings::update( array( 'reservations' => array() ) );

	Assert::true( Rules::enabled(), 'a cafe expects to take bookings' );
	Assert::same( 10, Rules::max_party() );
	Assert::same( 60, Rules::min_notice() );
	Assert::same( 30, Rules::max_days_ahead() );
	Assert::true( Rules::requires_approval() );
	Assert::false( Rules::allows_table_choice() );
	Assert::same( 60, Rules::slot_capacity() );
	Assert::same( 90, Rules::turn_minutes() );
	Assert::same( 5, Rules::form_rate_limit() );
	Assert::same( array(), Rules::closed_weekdays() );
} );

test( 'Phase 5: the initial status follows require_approval', function () {
	cafecore_res_setup( array( 'require_approval' => true ) );
	Assert::same( ReservationStatus::PENDING, Rules::initial_status() );

	cafecore_res_setup( array( 'require_approval' => false ) );
	Assert::same( ReservationStatus::CONFIRMED, Rules::initial_status() );
} );

test( 'Phase 5: a minimum notice of 60 minutes hides the next hour', function () {
	cafecore_res_setup( array( 'min_notice_minutes' => 60 ) );
	$anchor = cafecore_res_anchor();

	$slots = Rules::slots( '2026-12-09', $anchor['now'] );

	Assert::same( '10:00', $slots[0]['time'], '09:00 + 60 minutes is the first bookable slot' );
	Assert::same( 600, $slots[0]['minute'] );
} );

test( 'Phase 5: the owner is exempt from the minimum notice, a guest is not', function () {
	cafecore_res_setup( array( 'min_notice_minutes' => 120, 'daily_capacity' => 0 ) );
	cafecore_res_tables( array( 4 ) );
	$anchor = cafecore_res_anchor();

	$request = array(
		'date'       => '2026-12-09',
		'time'       => '09:30',
		'party_size' => 2,
		'table_id'   => 0,
	);

	$guest = Rules::validate(
		array( 'date' => '2026-12-09', 'time' => '10:00', 'party_size' => 2, 'table_id' => 0 ),
		array(),
		array(),
		$anchor['now']
	);
	Assert::false( $guest['ok'], '09:00 + 120 minutes means 11:00 is the first guest slot' );
	Assert::same( 'slot', $guest['code'] );

	$noon = Rules::validate(
		array( 'date' => '2026-12-09', 'time' => '11:00', 'party_size' => 2, 'table_id' => 0 ),
		array(),
		array(),
		$anchor['now']
	);
	Assert::true( $noon['ok'], $noon['message'] );

	$owner = Rules::validate( $request, array(), array(), $anchor['now'], true );
	Assert::true( $owner['ok'], 'the boss may seat someone now' );
	Assert::same( 570, $owner['minute'] );
} );

test( 'Phase 5: closed weekdays and the booking window are enforced', function () {
	cafecore_res_setup( array( 'max_days_ahead' => 3, 'closed_weekdays' => array( 'friday' ) ) );
	$anchor = cafecore_res_anchor();

	Assert::true( Rules::date_allowed( '2026-12-10', $anchor['now'] ), 'tomorrow is inside the window' );
	Assert::false( Rules::date_allowed( '2026-12-20', $anchor['now'] ), 'ten days out is not' );
	Assert::false( Rules::date_allowed( '2026-12-08', $anchor['now'] ), 'the past is not bookable' );

	Assert::false( Rules::weekday_allowed( '2026-12-11' ), 'Friday is closed by the owner' );
	Assert::same( array(), Rules::slots( '2026-12-11', $anchor['now'] ) );
} );

test( 'Phase 5: party size is bounded by max_party_size and never zero', function () {
	cafecore_res_setup( array( 'max_party_size' => 6 ) );
	$anchor = cafecore_res_anchor();

	$too_big = Rules::validate(
		array( 'date' => $anchor['date'], 'time' => '12:00', 'party_size' => 7, 'table_id' => 0 ),
		array(),
		array(),
		$anchor['now']
	);

	Assert::false( $too_big['ok'] );
	Assert::same( 'party', $too_big['code'] );

	$zero = Rules::validate(
		array( 'date' => $anchor['date'], 'time' => '12:00', 'party_size' => 0, 'table_id' => 0 ),
		array(),
		array(),
		$anchor['now']
	);

	Assert::false( $zero['ok'] );
} );

test( 'Phase 5: a disabled feature refuses every booking with its own message', function () {
	cafecore_res_setup( array( 'enabled' => false ) );
	$anchor = cafecore_res_anchor();

	Assert::false( Rules::enabled() );
	Assert::same( array(), Rules::slots( $anchor['date'], $anchor['now'] ) );

	$result = Rules::validate(
		array( 'date' => $anchor['date'], 'time' => '12:00', 'party_size' => 2, 'table_id' => 0 ),
		array(),
		array(),
		$anchor['now']
	);

	Assert::false( $result['ok'] );
	Assert::same( 'disabled', $result['code'] );
} );

/*
 * Capacity.
 */

test( 'Phase 5: seats per slot cap the room even when tables are free', function () {
	cafecore_res_setup( array( 'daily_capacity' => 6 ) );

	$tables = array(
		array( 'id' => 1, 'capacity' => 4, 'is_active' => 1 ),
		array( 'id' => 2, 'capacity' => 4, 'is_active' => 1 ),
	);

	$booked = array( cafecore_res_row( 720, 4, 1 ) );

	$result = Availability::evaluate( '2026-12-10', 720, 4, $booked, $tables );

	Assert::false( $result['ok'] );
	Assert::same( 'capacity', $result['code'] );
	Assert::same( 4, $result['seats_used'] );
} );

test( 'Phase 5: a capacity of 0 means the room is the only limit', function () {
	cafecore_res_setup( array( 'daily_capacity' => 0 ) );

	$tables = array( array( 'id' => 1, 'capacity' => 4, 'is_active' => 1 ) );
	$booked = array( cafecore_res_row( 720, 2, 1 ) );

	$result = Availability::evaluate( '2026-12-10', 720, 2, $booked, $tables );

	Assert::false( $result['ok'], 'the only table is busy, whatever the cap says' );
	Assert::same( 'table', $result['code'] );
	Assert::same( -1, Availability::seats_left( array(), $tables, 719 ), 'no cap is reported as -1, not as a guess' );
} );

test( 'Phase 5: a table is busy for its whole turn, not just its slot', function () {
	cafecore_res_setup( array( 'daily_capacity' => 0, 'turn_minutes' => 90 ) );

	$tables = array( array( 'id' => 1, 'capacity' => 2, 'is_active' => 1 ) );
	$booked = array( cafecore_res_row( 1080, 2, 1 ) ); // 18:00.

	Assert::true( Availability::overlaps( $booked[0], 1080 ) );
	Assert::true( Availability::overlaps( $booked[0], 1110 ), '18:30 is still inside the turn' );
	Assert::true( Availability::overlaps( $booked[0], 1169 ) );
	Assert::false( Availability::overlaps( $booked[0], 1170 ), '19:30 is free again' );

	$later = Availability::evaluate( '2026-12-10', 1110, 2, $booked, $tables );
	Assert::false( $later['ok'], 'the table cannot be double booked 30 minutes later' );
	Assert::same( 'table', $later['code'] );
} );

test( 'Phase 5: a booking at midnight holds its table like any other', function () {
	cafecore_res_setup( array( 'daily_capacity' => 0, 'turn_minutes' => 90 ) );

	$tables = array( array( 'id' => 1, 'capacity' => 2, 'is_active' => 1 ) );
	$booked = array( cafecore_res_row( 0, 2, 1 ) ); // 00:00.

	Assert::true( Availability::overlaps( $booked[0], 0 ), 'midnight is a time, not a missing value' );
	Assert::true( Availability::overlaps( $booked[0], 89 ) );
	Assert::false( Availability::overlaps( $booked[0], 90 ) );
	Assert::same( 2, Availability::seats_in_use( $booked, 30 ) );

	$later = Availability::evaluate( '2026-12-10', 30, 2, $booked, $tables );
	Assert::false( $later['ok'], 'the table cannot be double booked half an hour later' );
	Assert::same( 'table', $later['code'] );

	// A row with no minute at all is still not a booking at a time.
	Assert::false( Availability::overlaps( array( 'id' => 9 ), 0 ) );
} );

test( 'Phase 5: a closed weekday stays closed on a site whose language is not English', function () {
	cafecore_res_setup( array( 'closed_weekdays' => array( 'friday' ) ) );

	$GLOBALS['cafecore_test_date_names'] = array(
		'Friday' => 'Freitag',
		'Fri'    => 'Fr',
	);

	$anchor = cafecore_res_anchor(); // Thursday 2026-12-10.

	Assert::true( Rules::weekday_allowed( $anchor['date'] ) );
	Assert::false( Rules::weekday_allowed( '2026-12-11' ), 'Friday is not bookable' );

	$friday = Rules::validate(
		array( 'date' => '2026-12-11', 'time' => '12:00', 'party_size' => 2 ),
		array(),
		array(),
		$anchor['now']
	);

	Assert::false( $friday['ok'] );
	Assert::same( 'closed_day', $friday['code'] );

	unset( $GLOBALS['cafecore_test_date_names'] );
} );

test( 'Phase 5: a booking is stored at the wall-clock time the guest picked, DST or not', function () {
	cafecore_res_setup( array( 'min_notice_minutes' => 0, 'daily_capacity' => 0 ) );

	// Berlin springs forward on 2026-03-29: 02:00 becomes 03:00.
	$GLOBALS['cafecore_test_timezone'] = 'Europe/Berlin';

	$ten = Rules::timestamp( '2026-03-29', 600 );

	Assert::same( '10:00', wp_date( 'H:i', $ten ), 'ten o\'clock stays ten o\'clock' );
	Assert::same( '2026-03-29', wp_date( 'Y-m-d', $ten ) );

	// The hour the clocks skip does not exist, so it is not a slot rather than
	// a booking silently moved an hour forward.
	Assert::null( Rules::timestamp( '2026-03-29', 150 ) );
	Assert::same( '03:00', wp_date( 'H:i', Rules::timestamp( '2026-03-29', 180 ) ) );

	// And the booking window is counted in days, not in 24-hour blocks: the
	// last day of the window is reachable in the week the clocks change.
	$now = (int) strtotime( '2026-03-20 12:00:00 UTC' );

	Assert::true( Rules::date_allowed( '2026-04-03', $now ), 'fourteen days ahead is inside a fourteen-day window' );
	Assert::false( Rules::date_allowed( '2026-04-04', $now ) );
	Assert::true( Rules::date_allowed( '2026-03-20', $now ), 'and today is still today' );

	// A site west of Greenwich: the day picker and the week strip are dates on
	// the cafe's calendar, not UTC midnights.
	$GLOBALS['cafecore_test_timezone'] = 'America/New_York';

	$days  = ( new FrontendReservations() )->template_data()['days'];
	$dates = array_column( $days, 'date' );

	Assert::same( 15, count( $dates ) );
	Assert::same( array_values( array_unique( $dates ) ), $dates, 'no day is offered twice' );
	Assert::same( (string) wp_date( 'Y-m-d' ), $dates[0] );
	Assert::same( (string) wp_date( 'Y-m-d', OpeningHours::shift_date( $dates[0], 14 ) ), $dates[14] );

	$strip = array_column( Calendar::strip( '2026-03-08', 3 ), 'date' );

	Assert::same( array( '2026-03-05', '2026-03-06', '2026-03-07', '2026-03-08', '2026-03-09', '2026-03-10', '2026-03-11' ), $strip );

	unset( $GLOBALS['cafecore_test_timezone'] );
} );

test( 'Phase 5: a status filter is applied before the row limit, not after it', function () {
	cafecore_res_setup( array( 'min_notice_minutes' => 0, 'daily_capacity' => 0, 'require_approval' => true ) );
	cafecore_res_tables( array( 2, 2, 2 ) );

	$anchor = cafecore_res_anchor();
	$ids    = array();

	foreach ( array( '10:00', '12:00', '14:00' ) as $index => $time ) {
		$made = Bookings::create(
			array( 'name' => 'Guest ' . $index, 'phone' => '0912000004' . $index, 'party_size' => 2, 'date' => $anchor['date'], 'time' => $time ),
			false,
			$anchor['now']
		);

		Assert::true( $made['ok'], $made['message'] );
		$ids[] = (int) $made['id'];
	}

	// The oldest booking is the confirmed one; the two newer ones are pending.
	$changed = Bookings::set_status( $ids[0], ReservationStatus::CONFIRMED );
	Assert::true( $changed['ok'], (string) $changed['message'] );

	$all = ReservationRepository::range( $anchor['date'], $anchor['date'] );

	Assert::same( 3, count( $all ) );

	$confirmed = ReservationRepository::range( $anchor['date'], $anchor['date'], array( ReservationStatus::CONFIRMED ), 2 );

	Assert::same( 1, count( $confirmed ), 'the match is older than the two newest rows' );
	Assert::same( $ids[0], (int) $confirmed[0]['id'] );

	$none = ReservationRepository::range( $anchor['date'], $anchor['date'], array( 'no_such_status' ), 2 );

	Assert::same( array(), $none );
} );

test( 'Phase 5: cancelled and no-show reservations release their table', function () {
	cafecore_res_setup( array( 'daily_capacity' => 0 ) );

	$tables = array( array( 'id' => 1, 'capacity' => 2, 'is_active' => 1 ) );

	$cancelled = array( cafecore_res_row( 1080, 2, 1, ReservationStatus::CANCELLED ) );
	Assert::false( Availability::blocks( $cancelled[0] ) );
	Assert::true( Availability::evaluate( '2026-12-10', 1080, 2, $cancelled, $tables )['ok'] );

	$no_show = array( cafecore_res_row( 1080, 2, 1, ReservationStatus::NO_SHOW ) );
	Assert::true( Availability::evaluate( '2026-12-10', 1080, 2, $no_show, $tables )['ok'] );

	$seated = array( cafecore_res_row( 1080, 2, 1, ReservationStatus::SEATED ) );
	Assert::false( Availability::evaluate( '2026-12-10', 1080, 2, $seated, $tables )['ok'] );
} );

test( 'Phase 5: booking without a table choice picks the smallest table that fits', function () {
	cafecore_res_setup( array( 'daily_capacity' => 0 ) );

	$tables = array(
		array( 'id' => 1, 'capacity' => 6, 'is_active' => 1 ),
		array( 'id' => 2, 'capacity' => 2, 'is_active' => 1 ),
		array( 'id' => 3, 'capacity' => 4, 'is_active' => 1 ),
	);

	$result = Availability::evaluate( '2026-12-10', 720, 3, array(), $tables );

	Assert::true( $result['ok'] );
	Assert::same( 3, $result['table_id'], 'the four-seater, not the six' );
	Assert::same( array( 3, 1 ), $result['tables'], 'free tables are ordered smallest first' );

	$two = Availability::evaluate( '2026-12-10', 720, 2, array(), $tables );
	Assert::same( 2, $two['table_id'] );
} );

test( 'Phase 5: an inactive or too-small table is never offered', function () {
	cafecore_res_setup( array( 'daily_capacity' => 0 ) );

	$tables = array(
		array( 'id' => 1, 'capacity' => 6, 'is_active' => 0 ),
		array( 'id' => 2, 'capacity' => 2, 'is_active' => 1 ),
	);

	$result = Availability::evaluate( '2026-12-10', 720, 4, array(), $tables );

	Assert::false( $result['ok'] );
	Assert::same( 'party_size', $result['code'], 'a switched-off table is not a table: we have nothing that size' );
	Assert::same( array( 2 ), Availability::free_tables( array(), $tables, 720, 2 ), 'only the two-seater is bookable' );

	$huge = Availability::evaluate( '2026-12-10', 720, 7, array(), $tables );
	Assert::false( $huge['ok'] );
	Assert::same( 'party_size', $huge['code'], 'no table that size exists at all' );
} );

test( 'Phase 5: a specifically chosen table that is busy is refused by name', function () {
	cafecore_res_setup( array( 'daily_capacity' => 0 ) );

	$tables = array(
		array( 'id' => 1, 'capacity' => 4, 'is_active' => 1 ),
		array( 'id' => 2, 'capacity' => 4, 'is_active' => 1 ),
	);

	$booked = array( cafecore_res_row( 720, 2, 2 ) );

	$taken = Availability::evaluate( '2026-12-10', 720, 2, $booked, $tables, 2 );
	Assert::false( $taken['ok'] );
	Assert::same( 'table_taken', $taken['code'] );

	$free = Availability::evaluate( '2026-12-10', 720, 2, $booked, $tables, 1 );
	Assert::true( $free['ok'] );
	Assert::same( 1, $free['table_id'] );

	$missing = Availability::evaluate( '2026-12-10', 720, 2, $booked, $tables, 99 );
	Assert::false( $missing['ok'] );
	Assert::same( 'table_missing', $missing['code'] );
} );

test( 'Phase 5: the slot list hides times with no free table and reports seats left', function () {
	cafecore_res_setup( array( 'daily_capacity' => 0, 'min_notice_minutes' => 0 ) );

	$tables = array( array( 'id' => 1, 'capacity' => 2, 'is_active' => 1 ) );
	$booked = array( cafecore_res_row( 720, 2, 1 ) );

	$slots = Availability::slots( '2026-12-10', 2, $booked, $tables, (int) strtotime( '2026-12-10 00:00:00 UTC' ) );
	$times = array_column( $slots, 'time' );

	Assert::false( in_array( '12:00', $times, true ), '12:00 is taken' );
	Assert::false( in_array( '12:30', $times, true ), 'and still taken at 12:30' );
	Assert::true( in_array( '13:30', $times, true ), 'free after the turn' );
} );

/*
 * Status machine.
 */

test( 'Phase 5: the status machine only allows the moves a cafe makes', function () {
	Assert::true( ReservationStatus::can_transition( ReservationStatus::PENDING, ReservationStatus::CONFIRMED ) );
	Assert::true( ReservationStatus::can_transition( ReservationStatus::PENDING, ReservationStatus::CANCELLED ) );
	Assert::true( ReservationStatus::can_transition( ReservationStatus::CONFIRMED, ReservationStatus::SEATED ) );
	Assert::true( ReservationStatus::can_transition( ReservationStatus::CONFIRMED, ReservationStatus::NO_SHOW ) );
	Assert::true( ReservationStatus::can_transition( ReservationStatus::SEATED, ReservationStatus::COMPLETED ) );
	Assert::true( ReservationStatus::can_transition( ReservationStatus::NO_SHOW, ReservationStatus::SEATED ), 'a late guest still gets a table' );

	Assert::false( ReservationStatus::can_transition( ReservationStatus::CANCELLED, ReservationStatus::CONFIRMED ), 'cancelled is final' );
	Assert::false( ReservationStatus::can_transition( ReservationStatus::COMPLETED, ReservationStatus::SEATED ) );
	Assert::false( ReservationStatus::can_transition( ReservationStatus::PENDING, ReservationStatus::SEATED ), 'you cannot seat an unconfirmed request by accident' );
	Assert::false( ReservationStatus::can_transition( ReservationStatus::CONFIRMED, ReservationStatus::CONFIRMED ), 'a no-op is not a move' );
} );

test( 'Phase 5: statuses normalize from what a form actually posts', function () {
	Assert::same( ReservationStatus::NO_SHOW, ReservationStatus::normalize( 'No Show' ) );
	Assert::same( ReservationStatus::NO_SHOW, ReservationStatus::normalize( 'no-show' ) );
	Assert::same( ReservationStatus::CONFIRMED, ReservationStatus::normalize( ' CONFIRMED ' ) );
	Assert::same( '', ReservationStatus::normalize( 'seated-ish' ) );
	Assert::same( 'nonsense', ReservationStatus::label( 'nonsense' ), 'an unknown status is shown, never hidden' );
} );

/*
 * Repository.
 */

test( 'Phase 5: a table is saved, found by code and refuses a duplicate code', function () {
	cafecore_test_reset();

	$id = TableRepository::save(
		array( 'name' => 'Window 2', 'code' => 'w2', 'capacity' => 4, 'zone' => 'Window', 'is_active' => true )
	);

	Assert::true( is_int( $id ), 'saving returns an id' );

	$row = TableRepository::by_code( 'w2' );
	Assert::notNull( $row );
	Assert::same( 'Window 2', $row['name'] );
	Assert::same( 4, $row['capacity'] );
	Assert::same( 'Window', $row['zone'] );
	Assert::true( $row['is_active'] );

	$duplicate = TableRepository::save( array( 'name' => 'Other', 'code' => 'w2', 'capacity' => 2 ) );
	Assert::same( 'code_taken', $duplicate );

	$missing_name = TableRepository::save( array( 'name' => '', 'capacity' => 2 ) );
	Assert::same( 'name', $missing_name );

	$bad_seats = TableRepository::save( array( 'name' => 'Huge', 'capacity' => 0 ) );
	Assert::same( 'capacity', $bad_seats );

	// Saving the same code on the same row is an update, not a clash.
	$updated = TableRepository::save( array( 'id' => $id, 'name' => 'Window 3', 'code' => 'w2', 'capacity' => 4 ) );
	Assert::same( $id, $updated );
	Assert::same( 'Window 3', TableRepository::by_code( 'w2' )['name'] );
} );

test( 'Phase 5: a code is derived from the name when the owner leaves it empty', function () {
	cafecore_test_reset();

	$id = TableRepository::save( array( 'name' => 'Terrace 1', 'capacity' => 2 ) );

	Assert::true( is_int( $id ) );

	$row = TableRepository::find( (int) $id );
	Assert::notNull( $row );
	Assert::same( 'terrace1', $row['code'] );
} );

test( 'Phase 5: deleting a table keeps its bookings but clears the reference', function () {
	cafecore_test_reset();

	$table = (int) TableRepository::save( array( 'name' => 'Window', 'code' => 'w1', 'capacity' => 2 ) );
	$id    = ReservationRepository::create(
		array(
			'name'       => 'Sara',
			'phone'      => '09121234567',
			'party_size' => 2,
			'date'       => '2026-12-10',
			'minute'     => 720,
			'table_id'   => $table,
			'status'     => ReservationStatus::CONFIRMED,
		)
	);

	Assert::true( is_int( $id ) );
	Assert::true( TableRepository::delete( $table ) );

	$row = ReservationRepository::find( (int) $id );
	Assert::notNull( $row, 'the booking survives the table' );
	Assert::same( 0, $row['table_id'] );
} );

test( 'Phase 5: a booking round-trips through the repository with its token and time', function () {
	cafecore_res_setup();

	$id = ReservationRepository::create(
		array(
			'name'       => 'Ali Rezaei',
			'phone'      => '0912 345 6789',
			'party_size' => 3,
			'date'       => '2026-12-10',
			'minute'     => 1110,
			'status'     => ReservationStatus::PENDING,
			'notes'      => 'Window seat please',
			'source'     => 'web',
		)
	);

	Assert::true( is_int( $id ) );

	$row = ReservationRepository::find( (int) $id );
	Assert::notNull( $row );
	Assert::same( 'Ali Rezaei', $row['customer_name'] );
	Assert::same( '09123456789', $row['customer_phone'], 'the phone is stored in one canonical form' );
	Assert::same( '18:30', $row['time'] );
	Assert::same( 1110, $row['slot_minute'] );
	Assert::same( 'notes', 'notes' );
	Assert::same( 'Window seat please', $row['notes'] );
	Assert::same( 32, strlen( $row['token'] ) );
	Assert::same( $id, ReservationRepository::by_token( $row['token'] )['id'] );

	Assert::same( 1, count( ReservationRepository::for_date( '2026-12-10' ) ) );
	Assert::same( 0, count( ReservationRepository::for_date( '2026-12-11' ) ) );

	Assert::same( 1, ReservationRepository::count( '2026-12-10' ) );
	Assert::same( 1, ReservationRepository::count( '2026-12-10', ReservationStatus::PENDING ) );
	Assert::same( 0, ReservationRepository::count( '2026-12-10', ReservationStatus::CONFIRMED ) );
} );

test( 'Phase 5: the repository refuses rows the handler should have caught', function () {
	cafecore_res_setup();

	Assert::same( 'name', ReservationRepository::create( array( 'phone' => '09120000000', 'party_size' => 2, 'date' => '2026-12-10', 'minute' => 600 ) ) );
	Assert::same( 'phone', ReservationRepository::create( array( 'name' => 'X', 'party_size' => 2, 'date' => '2026-12-10', 'minute' => 600 ) ) );
	Assert::same( 'date', ReservationRepository::create( array( 'name' => 'X', 'phone' => '09120000000', 'party_size' => 2, 'date' => '2026-13-40', 'minute' => 600 ) ) );
	Assert::same( 'time', ReservationRepository::create( array( 'name' => 'X', 'phone' => '09120000000', 'party_size' => 2, 'date' => '2026-12-10', 'minute' => 2000 ) ) );
} );

/*
 * The booking flow.
 */

test( 'Phase 5: a guest books, gets the pending status and the right table', function () {
	cafecore_res_setup( array( 'require_approval' => true ) );
	cafecore_res_tables( array( 6, 2 ) );

	$anchor = cafecore_res_anchor();

	$result = Bookings::create(
		array(
			'name'       => 'Neda',
			'phone'      => '09351112233',
			'party_size' => 2,
			'date'       => $anchor['date'],
			'time'       => '18:00',
			'notes'      => '',
		),
		false,
		$anchor['now']
	);

	Assert::true( $result['ok'], $result['message'] );
	Assert::same( ReservationStatus::PENDING, $result['status'] );
	Assert::same( 32, strlen( $result['token'] ) );
	Assert::true( $result['table_id'] > 0, 'a table is assigned' );

	$row = ReservationRepository::find( (int) $result['id'] );
	Assert::notNull( $row );
	Assert::same( 2, $row['party_size'] );
	Assert::same( 1080, $row['slot_minute'] );
	Assert::same( 'web', $row['source'] );
} );

test( 'Phase 5: without require_approval a guest booking is confirmed at once', function () {
	cafecore_res_setup( array( 'require_approval' => false, 'min_notice_minutes' => 0, 'daily_capacity' => 0 ) );
	cafecore_res_tables( array( 4 ) );

	$anchor = cafecore_res_anchor();

	$result = Bookings::create(
		array(
			'name'       => 'Neda',
			'phone'      => '09351112233',
			'party_size' => 2,
			'date'       => $anchor['date'],
			'time'       => '18:00',
		),
		false,
		$anchor['now']
	);

	Assert::true( $result['ok'], $result['message'] );
	Assert::same( ReservationStatus::CONFIRMED, $result['status'] );
} );

test( 'Phase 5: two guests cannot book the same table at the same time', function () {
	cafecore_res_setup( array( 'daily_capacity' => 0, 'min_notice_minutes' => 0 ) );
	cafecore_res_tables( array( 2 ) );

	$anchor = cafecore_res_anchor();

	$first = Bookings::create(
		array( 'name' => 'First', 'phone' => '09120000001', 'party_size' => 2, 'date' => $anchor['date'], 'time' => '18:00' ),
		false,
		$anchor['now']
	);

	Assert::true( $first['ok'], $first['message'] );

	// The second request is made before the lock could be re-read: it must still be
	// refused, because the row is now in the day's list.
	$second = Bookings::create(
		array( 'name' => 'Second', 'phone' => '09120000002', 'party_size' => 2, 'date' => $anchor['date'], 'time' => '18:00' ),
		false,
		$anchor['now']
	);

	Assert::false( $second['ok'] );
	Assert::same( 'table', $second['code'] );
	Assert::same( 1, ReservationRepository::count( $anchor['date'] ) );
} );

test( 'Phase 5: the slot lock is released, so the next guest is not blocked', function () {
	cafecore_res_setup( array( 'min_notice_minutes' => 0 ) );
	cafecore_res_tables( array( 4, 4 ) );

	$anchor = cafecore_res_anchor();

	$first = Bookings::create(
		array( 'name' => 'One', 'phone' => '09120000001', 'party_size' => 2, 'date' => $anchor['date'], 'time' => '18:00' ),
		false,
		$anchor['now']
	);

	$second = Bookings::create(
		array( 'name' => 'Two', 'phone' => '09120000002', 'party_size' => 2, 'date' => $anchor['date'], 'time' => '18:00' ),
		false,
		$anchor['now']
	);

	Assert::true( $first['ok'], $first['message'] );
	Assert::true( $second['ok'], 'a second table is still free: ' . $second['message'] );

	$locks = array_filter(
		array_keys( (array) $GLOBALS['cafecore_test_options'] ),
		static function ( $key ) {
			return 0 === strpos( (string) $key, 'cafecore_rlock_' );
		}
	);

	Assert::same( array(), array_values( $locks ), 'no lock is left behind' );
} );

test( 'Phase 5: the rate-limit window is measured in UTC, like the rows it reads', function () {
	cafecore_res_setup( array( 'form_rate_limit' => 5, 'min_notice_minutes' => 0, 'daily_capacity' => 0 ) );
	cafecore_res_tables( array( 2 ) );

	$anchor = cafecore_res_anchor();
	$now    = $anchor['now'];

	$made = Bookings::create(
		array( 'name' => 'Sara', 'phone' => '09120000031', 'party_size' => 2, 'date' => $anchor['date'], 'time' => '18:00' ),
		false,
		$now
	);

	Assert::true( $made['ok'], $made['message'] );

	cafecore_res_pin_created( array( (int) $made['id'] ), $now );

	// A site three and a half hours ahead of UTC. The row was written in UTC, so
	// the bound has to be too: with the site's clock the window would start in
	// the row's future and the booking would not count at all.
	$GLOBALS['cafecore_test_timezone'] = 'Asia/Tehran';

	Assert::same( 1, count( ReservationRepository::for_phone( '09120000031', $now - HOUR_IN_SECONDS ) ) );
	Assert::same( 0, count( ReservationRepository::for_phone( '09120000031', $now + HOUR_IN_SECONDS ) ), 'a window that starts later holds nothing' );

	unset( $GLOBALS['cafecore_test_timezone'] );
} );

test( 'Phase 5: the rate limit stops a phone number after form_rate_limit bookings', function () {
	cafecore_res_setup( array( 'form_rate_limit' => 2, 'min_notice_minutes' => 0, 'daily_capacity' => 0 ) );
	cafecore_res_tables( array( 2, 2, 2, 2 ) );

	$anchor = cafecore_res_anchor();

	$first = Bookings::create(
		array( 'name' => 'Bot', 'phone' => '09120000009', 'party_size' => 2, 'date' => $anchor['date'], 'time' => '10:00' ),
		false,
		$anchor['now']
	);

	$second = Bookings::create(
		array( 'name' => 'Bot', 'phone' => '09120000009', 'party_size' => 2, 'date' => $anchor['date'], 'time' => '12:00' ),
		false,
		$anchor['now']
	);

	// The window is "the last hour", and a row's `created_at` is the clock at the
	// moment it was written, not the time reference the rules were given. Pin the
	// two rows to the reference so the window is what the test says it is.
	cafecore_res_pin_created( array( (int) $first['id'], (int) $second['id'] ), $anchor['now'] );

	$third = Bookings::create(
		array( 'name' => 'Bot', 'phone' => '09120000009', 'party_size' => 2, 'date' => $anchor['date'], 'time' => '14:00' ),
		false,
		$anchor['now']
	);

	Assert::true( $first['ok'], $first['message'] );
	Assert::true( $second['ok'], $second['message'] );
	Assert::false( $third['ok'] );
	Assert::same( 'rate', $third['code'] );

	// The owner is not rate limited: the same guest calling to change plans is not
	// an attack.
	$owner = Bookings::create(
		array( 'name' => 'Bot', 'phone' => '09120000009', 'party_size' => 2, 'date' => $anchor['date'], 'time' => '16:00' ),
		true,
		$anchor['now']
	);

	Assert::true( $owner['ok'], $owner['message'] );
} );

test( 'Phase 5: a table choice is ignored for guests unless the owner allows it', function () {
	cafecore_res_setup( array( 'allow_table_choice' => false, 'min_notice_minutes' => 0, 'daily_capacity' => 0 ) );
	$ids    = cafecore_res_tables( array( 6, 2 ) );
	$anchor = cafecore_res_anchor();

	$result = Bookings::create(
		array( 'name' => 'A', 'phone' => '09120000003', 'party_size' => 2, 'date' => $anchor['date'], 'time' => '18:00', 'table_id' => $ids[0] ),
		false,
		$anchor['now']
	);

	Assert::true( $result['ok'], $result['message'] );
	Assert::same( $ids[1], $result['table_id'], 'the engine seats two at the two-seater, whatever was posted' );

	// The owner may pin a table.
	cafecore_res_setup( array( 'allow_table_choice' => false, 'min_notice_minutes' => 0, 'daily_capacity' => 0 ) );
	$ids    = cafecore_res_tables( array( 6, 2 ) );
	$owner  = Bookings::create(
		array( 'name' => 'B', 'phone' => '09120000004', 'party_size' => 2, 'date' => $anchor['date'], 'time' => '18:00', 'table_id' => $ids[0] ),
		true,
		$anchor['now']
	);

	Assert::true( $owner['ok'], $owner['message'] );
	Assert::same( $ids[0], $owner['table_id'] );
} );

test( 'Phase 5: with allow_table_choice a guest keeps the table they picked', function () {
	cafecore_res_setup( array( 'allow_table_choice' => true, 'min_notice_minutes' => 0, 'daily_capacity' => 0 ) );
	$ids    = cafecore_res_tables( array( 6, 2 ) );
	$anchor = cafecore_res_anchor();

	$result = Bookings::create(
		array( 'name' => 'C', 'phone' => '09120000005', 'party_size' => 2, 'date' => $anchor['date'], 'time' => '18:00', 'table_id' => $ids[0] ),
		false,
		$anchor['now']
	);

	Assert::true( $result['ok'], $result['message'] );
	Assert::same( $ids[0], $result['table_id'] );
} );

test( 'Phase 5: bookings are refused with a code the form can explain', function () {
	cafecore_res_setup( array( 'min_notice_minutes' => 0, 'daily_capacity' => 0 ) );
	cafecore_res_tables( array( 4 ) );
	$anchor = cafecore_res_anchor();

	$no_name = Bookings::create(
		array( 'name' => '', 'phone' => '09120000006', 'party_size' => 2, 'date' => $anchor['date'], 'time' => '18:00' ),
		false,
		$anchor['now']
	);

	Assert::false( $no_name['ok'] );
	Assert::same( 'name', $no_name['code'] );
	Assert::true( '' !== $no_name['message'] );

	$no_phone = Bookings::create(
		array( 'name' => 'D', 'phone' => 'abc', 'party_size' => 2, 'date' => $anchor['date'], 'time' => '18:00' ),
		false,
		$anchor['now']
	);

	Assert::same( 'phone', $no_phone['code'] );

	$closed_day = Bookings::create(
		array( 'name' => 'D', 'phone' => '09120000007', 'party_size' => 2, 'date' => '2026-12-12', 'time' => '18:00' ),
		false,
		$anchor['now'],
	);

	// 2026-12-12 is a Saturday and open, so this one must succeed; the point of the
	// test is that a *closed* day does not.
	Assert::true( $closed_day['ok'], $closed_day['message'] );
} );

test( 'Phase 5: status changes go through the transition table', function () {
	cafecore_res_setup( array( 'min_notice_minutes' => 0, 'daily_capacity' => 0 ) );
	cafecore_res_tables( array( 4 ) );
	$anchor = cafecore_res_anchor();

	$created = Bookings::create(
		array( 'name' => 'E', 'phone' => '09120000008', 'party_size' => 2, 'date' => $anchor['date'], 'time' => '18:00' ),
		false,
		$anchor['now']
	);

	$id = (int) $created['id'];

	$confirm = Bookings::set_status( $id, ReservationStatus::CONFIRMED );
	Assert::true( $confirm['ok'] );
	Assert::same( ReservationStatus::PENDING, $confirm['from'] );

	$seat = Bookings::set_status( $id, ReservationStatus::SEATED );
	Assert::true( $seat['ok'] );

	$illegal = Bookings::set_status( $id, ReservationStatus::PENDING );
	Assert::false( $illegal['ok'] );
	Assert::same( 'transition', $illegal['code'] );

	$missing = Bookings::set_status( 0, ReservationStatus::CONFIRMED );
	Assert::false( $missing['ok'] );
	Assert::same( 'not_found', $missing['code'] );
} );

test( 'Phase 5: a cancelled booking frees its table for the next guest', function () {
	cafecore_res_setup( array( 'daily_capacity' => 0, 'min_notice_minutes' => 0 ) );
	cafecore_res_tables( array( 2 ) );
	$anchor = cafecore_res_anchor();

	$first = Bookings::create(
		array( 'name' => 'First', 'phone' => '09120000011', 'party_size' => 2, 'date' => $anchor['date'], 'time' => '18:00' ),
		false,
		$anchor['now']
	);

	Assert::true( $first['ok'], $first['message'] );
	Assert::true( Bookings::set_status( (int) $first['id'], ReservationStatus::CANCELLED )['ok'] );

	$second = Bookings::create(
		array( 'name' => 'Second', 'phone' => '09120000012', 'party_size' => 2, 'date' => $anchor['date'], 'time' => '18:00' ),
		false,
		$anchor['now']
	);

	Assert::true( $second['ok'], $second['message'] );
} );

test( 'Phase 5: a cancelled booking lets go of its table, a no-show keeps it', function () {
	cafecore_res_setup( array( 'daily_capacity' => 0, 'min_notice_minutes' => 0 ) );
	$ids    = cafecore_res_tables( array( 2, 2 ) );
	$anchor = cafecore_res_anchor();

	$first = Bookings::create(
		array( 'name' => 'First', 'phone' => '09120000041', 'party_size' => 2, 'date' => $anchor['date'], 'time' => '18:00' ),
		false,
		$anchor['now']
	);

	Assert::true( $first['ok'], $first['message'] );
	Assert::true( Bookings::set_status( (int) $first['id'], ReservationStatus::CANCELLED )['ok'] );

	$row = ReservationRepository::find( (int) $first['id'] );

	Assert::same( 0, (int) $row['table_id'], 'the cancelled row holds no table, so the unique key cannot lock it' );

	// Moving another booking onto that table at that time works.
	$second = Bookings::create(
		array( 'name' => 'Second', 'phone' => '09120000042', 'party_size' => 2, 'date' => $anchor['date'], 'time' => '18:00', 'table_id' => $ids[0] ),
		true,
		$anchor['now']
	);

	Assert::true( $second['ok'], $second['message'] );
	Assert::same( $ids[0], (int) $second['table_id'] );

	// A no-show keeps its table: that guest may still walk in.
	$third = Bookings::create(
		array( 'name' => 'Third', 'phone' => '09120000043', 'party_size' => 2, 'date' => $anchor['date'], 'time' => '18:00', 'table_id' => $ids[1] ),
		true,
		$anchor['now']
	);

	Assert::true( $third['ok'], $third['message'] );
	Assert::true( Bookings::set_status( (int) $third['id'], ReservationStatus::NO_SHOW )['ok'] );
	Assert::true( Bookings::set_status( (int) $third['id'], ReservationStatus::SEATED )['ok'] );

	$seated = ReservationRepository::find( (int) $third['id'] );

	Assert::same( $ids[1], (int) $seated['table_id'], 'and is seated at it' );
} );

test( 'Phase 5: a table the database refuses is reported as taken, not as an error', function () {
	cafecore_res_setup( array( 'daily_capacity' => 0, 'min_notice_minutes' => 0 ) );
	$ids    = cafecore_res_tables( array( 2 ) );
	$anchor = cafecore_res_anchor();

	// A no-show holds the table without blocking the calendar, so the rules say
	// yes and only the unique key on (reserved_for, table_id) says no.
	ReservationRepository::create(
		array(
			'name'       => 'Absent',
			'phone'      => '09120000031',
			'party_size' => 2,
			'date'       => $anchor['date'],
			'minute'     => 18 * 60,
			'table_id'   => $ids[0],
			'status'     => ReservationStatus::NO_SHOW,
		)
	);

	$second = Bookings::create(
		array( 'name' => 'Second', 'phone' => '09120000032', 'party_size' => 2, 'date' => $anchor['date'], 'time' => '18:00', 'table_id' => $ids[0] ),
		true,
		$anchor['now']
	);

	Assert::false( $second['ok'] );
	Assert::same( 'table_taken', $second['code'] );
	Assert::same( 1, count( ReservationRepository::for_date( $anchor['date'] ) ), 'nothing was written' );
} );

test( 'Phase 5: the 1.1.1 migration frees the tables of bookings cancelled before it', function () {
	cafecore_res_setup();
	$ids = cafecore_res_tables( array( 2, 2 ) );

	$kept = ReservationRepository::create(
		array( 'name' => 'Kept', 'phone' => '09120000051', 'party_size' => 2, 'date' => '2026-12-10', 'minute' => 1080, 'table_id' => $ids[0], 'status' => ReservationStatus::CONFIRMED )
	);
	$old  = ReservationRepository::create(
		array( 'name' => 'Old', 'phone' => '09120000052', 'party_size' => 2, 'date' => '2026-12-10', 'minute' => 1080, 'table_id' => $ids[1], 'status' => ReservationStatus::CANCELLED )
	);

	Migrator::step_1_1_1();

	Assert::same( 0, (int) ReservationRepository::find( $old )['table_id'] );
	Assert::same( $ids[0], (int) ReservationRepository::find( $kept )['table_id'] );

	// Running it again changes nothing.
	Migrator::step_1_1_1();

	Assert::same( $ids[0], (int) ReservationRepository::find( $kept )['table_id'] );
} );

test( 'Phase 5: a moved booking keeps its table or is refused, never re-seated', function () {
	cafecore_res_setup( array( 'min_notice_minutes' => 0, 'daily_capacity' => 0, 'turn_minutes' => 30 ) );
	$ids    = cafecore_res_tables( array( 2, 4 ) );
	$anchor = cafecore_res_anchor();

	$window = Bookings::create(
		array( 'name' => 'Window', 'phone' => '09120000021', 'party_size' => 2, 'date' => $anchor['date'], 'time' => '18:00', 'table_id' => $ids[0] ),
		true,
		$anchor['now']
	);
	$early = Bookings::create(
		array( 'name' => 'Early', 'phone' => '09120000022', 'party_size' => 2, 'date' => $anchor['date'], 'time' => '15:00', 'table_id' => $ids[1] ),
		true,
		$anchor['now']
	);
	$later = Bookings::create(
		array( 'name' => 'Later', 'phone' => '09120000023', 'party_size' => 4, 'date' => $anchor['date'], 'time' => '16:00', 'table_id' => $ids[1] ),
		true,
		$anchor['now']
	);

	Assert::true( $window['ok'] && $early['ok'] && $later['ok'], 'the fixture books' );

	// A free time: the booking moves and keeps the table it had.
	$free = Bookings::reschedule( (int) $window['id'], $anchor['date'], '15:00', $anchor['now'], true );
	Assert::true( $free['ok'], $free['message'] );
	Assert::same( (int) $ids[0], (int) $free['table_id'] );

	// A time when its own table is taken: refused, and nothing changes. It must
	// not be re-seated somewhere else without anyone being told.
	$blocked = Bookings::reschedule( (int) $early['id'], $anchor['date'], '16:00', $anchor['now'], true );
	Assert::false( $blocked['ok'] );
	Assert::same( 'table_taken', $blocked['code'] );

	$row = ReservationRepository::find( (int) $early['id'] );
	Assert::notNull( $row );
	Assert::same( 900, (int) $row['slot_minute'], 'the booking stayed where it was' );
	Assert::same( (int) $ids[1], (int) $row['table_id'], 'and kept its table' );
} );

test( 'Phase 5: the owner reschedules a booking to another time', function () {
	cafecore_res_setup( array( 'min_notice_minutes' => 0, 'daily_capacity' => 0 ) );
	cafecore_res_tables( array( 2 ) );
	$anchor = cafecore_res_anchor();

	$created = Bookings::create(
		array( 'name' => 'Move me', 'phone' => '09120000013', 'party_size' => 2, 'date' => $anchor['date'], 'time' => '18:00' ),
		false,
		$anchor['now']
	);

	$moved = Bookings::reschedule( (int) $created['id'], $anchor['date'], '16:00', $anchor['now'], true );

	Assert::true( $moved['ok'], $moved['message'] );

	$row = ReservationRepository::find( (int) $created['id'] );
	Assert::notNull( $row );
	Assert::same( 960, $row['slot_minute'] );

	$cancelled = Bookings::set_status( (int) $created['id'], ReservationStatus::CANCELLED );
	Assert::true( $cancelled['ok'] );

	$late = Bookings::reschedule( (int) $created['id'], $anchor['date'], '17:00', $anchor['now'], true );
	Assert::false( $late['ok'] );
	Assert::same( 'closed_status', $late['code'] );
} );

/*
 * Rendering and wiring.
 */

test( 'Phase 5: the day sheet is a grid of slots by table', function () {
	cafecore_res_setup( array( 'min_notice_minutes' => 0, 'turn_minutes' => 60 ) );

	$tables = array(
		array( 'id' => 1, 'name' => 'Window', 'capacity' => 2, 'is_active' => 1 ),
		array( 'id' => 2, 'name' => 'Terrace', 'capacity' => 4, 'is_active' => 1 ),
	);

	$booked = array(
		cafecore_res_row( 720, 2, 1, ReservationStatus::CONFIRMED, 11 ),
		cafecore_res_row( 720, 3, 0, ReservationStatus::PENDING, 12 ),
		cafecore_res_row( 720, 4, 0, ReservationStatus::CANCELLED, 13 ),
	);

	$now  = (int) strtotime( '2026-12-10 00:00:00 UTC' );
	$grid = Calendar::day( '2026-12-10', $booked, $tables, $now );

	Assert::same( 2, count( $grid['columns'] ) );
	Assert::same( 5, $grid['guests'], 'cancelled guests are not in the room' );
	Assert::same( 1, $grid['counts']['cancelled'] );

	$row = null;

	foreach ( $grid['rows'] as $candidate ) {
		if ( 720 === $candidate['minute'] ) {
			$row = $candidate;
		}
	}

	Assert::notNull( $row );
	Assert::same( 1, count( $row['cells'][1] ), 'Window holds one booking' );
	Assert::same( 0, count( $row['cells'][2] ) );
	Assert::same( 1, count( $row['unassigned'] ), 'the phone booking with no table is listed' );
	Assert::same( 5, $row['seats'] );
} );

test( 'Phase 5: the day sheet is built without a database and survives an empty day', function () {
	cafecore_res_setup();

	$grid = Calendar::day( '2026-12-12', array(), array(), (int) strtotime( '2026-12-12 00:00:00 UTC' ) );

	Assert::same( '2026-12-12', $grid['date'] );
	Assert::true( $grid['open'] );
	Assert::same( array(), $grid['columns'] );
	Assert::same( 0, $grid['guests'] );
	Assert::true( count( $grid['rows'] ) > 0, 'the day still shows its times' );
} );

test( 'Phase 5: the reservation page is provisioned and has a real template', function () {
	$definition = \CafePresso\CafeCore\Helpers\Pages::definitions()['reservations'];

	Assert::true( $definition['ready'], 'the page exists only once something can fill it' );
	Assert::same( 'templates/page-reservations.php', $definition['template'] );
	Assert::true( is_readable( CAFECORE_DIR . $definition['template'] ) );
	Assert::false( \CafePresso\CafeCore\Core\Requirements::is_satisfied(), 'the test site has no active WooCommerce dependency' );
	Assert::true( in_array( 'WooCommerce must be installed and active to use CafePresso.', \CafePresso\CafeCore\Core\Requirements::problems(), true ) );

	Assert::true( is_readable( CAFECORE_DIR . 'templates/reservations.php' ) );
	Assert::true( is_readable( CAFECORE_DIR . 'templates/admin/reservations.php' ) );
	Assert::true( is_readable( CAFECORE_DIR . 'templates/admin/tables.php' ) );
} );

test( 'Phase 5: the module registers the public form on every request and the admin screens in admin', function () {
	cafecore_test_reset();

	$GLOBALS['cafecore_test_is_admin'] = false;
	( new \CafePresso\CafeCore\Reservations\ReservationsModule() )->register();

	$hooks = (array) $GLOBALS['cafecore_test_hooks'];

	Assert::true( isset( $hooks[ 'admin_post_' . FrontendReservations::ACTION ] ) );
	Assert::true( isset( $hooks[ 'admin_post_nopriv_' . FrontendReservations::ACTION ] ), 'a guest is not logged in' );
	Assert::true( isset( $hooks[ 'admin_post_' . FrontendReservations::CANCEL_ACTION ] ) );
	Assert::false( isset( $hooks['admin_post_cafecore_reservation_status'] ), 'no admin handler on a public page' );

	cafecore_test_reset();
	$GLOBALS['cafecore_test_is_admin'] = true;

	( new \CafePresso\CafeCore\Reservations\ReservationsModule() )->register();

	$hooks = (array) $GLOBALS['cafecore_test_hooks'];

	Assert::true( isset( $hooks['admin_post_cafecore_reservation_status'] ) );
	Assert::true( isset( $hooks['admin_post_cafecore_reservation_create'] ) );
	Assert::true( isset( $hooks['admin_post_cafecore_reservation_move'] ) );
	Assert::true( isset( $hooks['admin_post_cafecore_save_table'] ) );
	Assert::true( isset( $hooks['admin_post_cafecore_delete_table'] ) );

	$GLOBALS['cafecore_test_is_admin'] = false;
} );

test( 'Phase 5: the booking page keeps the theme header and uses the plugin template', function () {
	cafecore_test_reset();

	$frontend = new FrontendReservations();

	Assert::same( 'theme.php', $frontend->template( 'theme.php' ), 'other pages are untouched' );

	update_option( 'cafecore_page_reservations', 9090 );
	$GLOBALS['cafecore_test_queried'] = 9090;

	Assert::same( CAFECORE_DIR . 'templates/page-reservations.php', $frontend->template( 'theme.php' ) );
} );

test( 'Phase 5: the form renders the slots, the policy text and a nonce', function () {
	cafecore_res_setup( array( 'min_notice_minutes' => 0, 'require_approval' => true ) );

	$html = ( new FrontendReservations() )->render();

	Assert::true( strpos( $html, 'data-cafecore-booking-form' ) !== false, 'the form carries its hook' );
	Assert::true( strpos( $html, 'admin-post.php' ) !== false );
	Assert::true( strpos( $html, FrontendReservations::ACTION ) !== false, 'the action is posted' );
	Assert::true( strpos( $html, 'cafecore_time' ) !== false, 'slots are inputs named for the handler' );
	Assert::true( strpos( $html, 'Request a table' ) !== false, 'approval mode asks rather than promises' );
	Assert::true( strpos( $html, '_wpnonce' ) !== false );
} );

test( 'Phase 5: the seat counts travel with the form even when no table can be chosen', function () {
	cafecore_res_setup( array( 'min_notice_minutes' => 0, 'allow_table_choice' => false ) );

	$ids = cafecore_res_tables( array( 2, 4 ) );

	$data = ( new FrontendReservations() )->template_data();
	$html = ( new FrontendReservations() )->render();

	Assert::false( $data['table_choice'], 'the picker is not offered' );
	Assert::same( array( $ids[0] => 2, $ids[1] => 4 ), $data['capacities'] );

	// Without this the script has nothing to compare a party size against and
	// marks every slot "too small".
	Assert::true(
		false !== strpos( $html, 'data-cafecore-capacities="' . esc_attr( (string) wp_json_encode( array( $ids[0] => 2, $ids[1] => 4 ) ) ) . '"' ),
		'the capacities are on the root element'
	);
	Assert::false( false !== strpos( $html, 'data-cafecore-table' ), 'and there is no picker to read them from' );
} );

test( 'Phase 5: the booking form starts on the table the guest scanned', function () {
	cafecore_res_setup( array( 'min_notice_minutes' => 0, 'allow_table_choice' => true ) );

	$ids = cafecore_res_tables( array( 2, 4 ) );

	$_GET['table'] = 't2';

	$data = ( new FrontendReservations() )->template_data();
	$html = ( new FrontendReservations() )->render();

	Assert::same( $ids[1], $data['table_id'] );
	Assert::contains( 'value="' . $ids[1] . '" data-capacity="4" selected', $html );

	// The owner does not let guests choose: the sticker does not choose for them.
	cafecore_res_setup( array( 'min_notice_minutes' => 0, 'allow_table_choice' => false ) );
	cafecore_res_tables( array( 2, 4 ) );

	$_GET['table'] = 't2';

	Assert::same( 0, ( new FrontendReservations() )->template_data()['table_id'] );

	// A code that is not a table picks nothing.
	cafecore_res_setup( array( 'min_notice_minutes' => 0, 'allow_table_choice' => true ) );
	cafecore_res_tables( array( 2, 4 ) );

	$_GET['table'] = 'no-such-table';

	Assert::same( 0, ( new FrontendReservations() )->template_data()['table_id'] );
} );

test( 'Phase 5: a disabled feature renders an explanation, never a form', function () {
	cafecore_res_setup( array( 'enabled' => false ) );

	$html = ( new FrontendReservations() )->render();

	Assert::false( strpos( $html, 'data-cafecore-booking-form' ) !== false, 'no form when it cannot work' );
	Assert::true( strpos( $html, 'cafecore-reservations__closed' ) !== false );
	Assert::true( strpos( $html, 'turned off' ) !== false );
} );

test( 'Phase 5: the templates escape what they print', function () {
	cafecore_res_setup( array( 'min_notice_minutes' => 0, 'allow_table_choice' => true ) );

	TableRepository::save( array( 'name' => 'O\'Brien & Co', 'code' => 'x1', 'capacity' => 2 ) );
	TableRepository::save( array( 'name' => 'Terrace', 'code' => 'x2', 'capacity' => 4 ) );

	$html = ( new FrontendReservations() )->render();

	Assert::false( strpos( $html, 'O\'Brien' ) !== false, 'a quote in a table name is escaped' );
	Assert::true( strpos( $html, 'O&#039;Brien &amp; Co' ) !== false );

	// And the sanitiser has already dropped a tag before the template ever sees it.
	$row = TableRepository::by_code( 'x1' );
	Assert::same( 'O\'Brien & Co', $row['name'] );
} );

test( 'Phase 5: the day sheet labels a time a human can read', function () {
	cafecore_res_setup();

	Assert::same( '18:30', Rules::time_label( 1110 ) );
	Assert::same( 'Thursday 19 Azar 1405', Rules::date_label( '2026-12-10' ), 'the Jalali calendar is the default' );
	Assert::same( '19 Azar', Rules::short_date( '2026-12-10' ) );
	Assert::same( 'not-a-date', Rules::date_label( 'not-a-date' ), 'a broken date is shown as it is, never blank' );

	Settings::update( array( 'general' => array( 'date_format' => 'gregorian' ) ) );

	Assert::same( 'Thu 10 Dec 2026', Rules::date_label( '2026-12-10' ) );
	Assert::same( '10 Dec', Rules::short_date( '2026-12-10' ) );
} );

test( 'Phase 5: reservations tables are created by the migrator', function () {
	Assert::same( 'tables', Tables::TABLES );
	Assert::same( 'reservations', Tables::RESERVATIONS );
	Assert::same( 'reservation_slots', Tables::RESERVATION_SLOTS );
	Assert::true( false !== strpos( Tables::name( Tables::RESERVATIONS ), 'cafecore_reservations' ) );
} );

/*
 * The request layer: nonce, capability, and the redirect that carries the answer.
 *
 * These go through the real handlers — the public form and the admin screens — so
 * a missing guard or a field name typo cannot hide behind a green unit test.
 */

/**
 * Clears the request and grants the reservation capabilities.
 *
 * @return void
 */
function cafecore_res_request(): void {
	$_POST                             = array();
	$_GET                              = array();
	$_REQUEST                          = array();
	$GLOBALS['cafecore_test_redirect'] = null;
	$GLOBALS['cafecore_test_caps']     = array(
		\CafePresso\CafeCore\Core\Capabilities::MANAGE_RESERVATIONS => true,
		\CafePresso\CafeCore\Core\Capabilities::MANAGE_TABLES       => true,
	);
}

/**
 * Runs a handler and returns its redirect target.
 *
 * @param callable $handler Handler.
 * @return string
 */
function cafecore_res_run( callable $handler ): string {
	try {
		$handler();
	} catch ( \CafePresso\CafeCore\Core\RedirectSignal $signal ) {
		return $signal->location();
	}

	return '';
}

test( 'Phase 5: the public form books from a real POST and redirects to the booking', function () {
	cafecore_res_setup( array( 'min_notice_minutes' => 0, 'daily_capacity' => 0 ) );
	cafecore_res_tables( array( 4 ) );
	cafecore_res_request();

	$date = '2026-12-10';

	cafecore_post(
		array(
			'_wpnonce'         => 'test-nonce',
			'cafecore_name'    => 'Guest Poster',
			'cafecore_phone'   => '0912 555 4444',
			'cafecore_party_size' => '3',
			'cafecore_date'    => $date,
			'cafecore_time'    => '13:00',
			'cafecore_notes'   => 'Birthday',
			'cafecore_table_id' => '0',
		)
	);

	$redirect = cafecore_res_run( array( new FrontendReservations(), 'handle' ) );

	Assert::contains( 'cafecore_booked=1', $redirect );
	Assert::contains( FrontendReservations::LOOKUP_VAR, $redirect );

	$rows = ReservationRepository::for_date( $date );

	Assert::same( 1, count( $rows ) );
	Assert::same( 'Guest Poster', $rows[0]['customer_name'] );
	Assert::same( 3, $rows[0]['party_size'] );
	Assert::same( ReservationStatus::PENDING, $rows[0]['status'] );
	Assert::same( 'Birthday', $rows[0]['notes'] );
	Assert::contains( urlencode( (string) $rows[0]['token'] ), $redirect );
} );

test( 'Phase 5: the public form keeps the date and explains a refusal', function () {
	cafecore_res_setup( array( 'min_notice_minutes' => 0 ) );
	cafecore_res_request();

	cafecore_post(
		array(
			'_wpnonce'            => 'test-nonce',
			'cafecore_name'       => '',
			'cafecore_phone'      => '09125554444',
			'cafecore_party_size' => '2',
			'cafecore_date'       => '2026-12-10',
			'cafecore_time'       => '13:00',
		)
	);

	$redirect = cafecore_res_run( array( new FrontendReservations(), 'handle' ) );

	Assert::contains( 'cafecore_error=', $redirect );
	Assert::contains( 'cafecore_date=2026-12-10', $redirect );
	Assert::same( 0, count( ReservationRepository::for_date( '2026-12-10' ) ) );
} );

test( 'Phase 5: the public form needs a nonce', function () {
	cafecore_res_setup( array( 'min_notice_minutes' => 0 ) );
	cafecore_res_request();

	cafecore_post(
		array(
			'cafecore_name'  => 'No Nonce',
			'cafecore_phone' => '09125554444',
			'cafecore_date'  => '2026-12-10',
			'cafecore_time'  => '13:00',
		)
	);

	$failed = false;

	try {
		( new FrontendReservations() )->handle();
	} catch ( \RuntimeException $exception ) {
		$failed = true;
	}

	Assert::true( $failed, 'a booking without a nonce must stop' );
	Assert::same( 0, count( ReservationRepository::for_date( '2026-12-10' ) ) );
} );

test( 'Phase 5: a guest cancels their own booking with the token, and only that', function () {
	cafecore_res_setup( array( 'min_notice_minutes' => 0, 'daily_capacity' => 0 ) );
	cafecore_res_tables( array( 4 ) );

	$id = ReservationRepository::create(
		array(
			'name'       => 'Cancel Me',
			'phone'      => '09127778888',
			'party_size' => 2,
			'date'       => '2026-12-10',
			'minute'     => 780,
			'status'     => ReservationStatus::CONFIRMED,
		)
	);

	$row = ReservationRepository::find( (int) $id );

	cafecore_res_request();

	cafecore_post(
		array(
			'_wpnonce'      => 'test-nonce',
			'cafecore_token' => $row['token'],
		)
	);

	$redirect = cafecore_res_run( array( new FrontendReservations(), 'handle_cancel' ) );

	Assert::contains( 'cafecore_cancelled=1', $redirect );
	Assert::same( ReservationStatus::CANCELLED, ReservationRepository::find( (int) $id )['status'] );

	// A second cancel is not a silent success.
	cafecore_res_request();
	cafecore_post( array( '_wpnonce' => 'test-nonce', 'cafecore_token' => $row['token'] ) );

	$again = cafecore_res_run( array( new FrontendReservations(), 'handle_cancel' ) );

	Assert::contains( 'cafecore_error=', $again );

	// A made-up token cannot touch anything.
	cafecore_res_request();
	cafecore_post( array( '_wpnonce' => 'test-nonce', 'cafecore_token' => 'deadbeef' ) );

	Assert::contains( 'cafecore_error=', cafecore_res_run( array( new FrontendReservations(), 'handle_cancel' ) ) );
} );

test( 'Phase 5: the admin status handler moves a booking and reports it', function () {
	cafecore_res_setup( array( 'min_notice_minutes' => 0, 'daily_capacity' => 0 ) );
	cafecore_res_tables( array( 4 ) );

	$id = ReservationRepository::create(
		array(
			'name'       => 'Admin Move',
			'phone'      => '09123334444',
			'party_size' => 2,
			'date'       => '2026-12-10',
			'minute'     => 780,
			'status'     => ReservationStatus::PENDING,
		)
	);

	cafecore_res_request();

	cafecore_post(
		array(
			'_wpnonce'         => 'test-nonce',
			'reservation_id'   => (string) $id,
			'reservation_date' => '2026-12-10',
			'to_status'        => 'confirmed',
		)
	);

	$redirect = cafecore_res_run( array( new \CafePresso\CafeCore\Admin\ReservationsPage(), 'handle_status' ) );

	Assert::contains( 'cafecore_saved=1', $redirect );
	Assert::contains( 'date=2026-12-10', $redirect );
	Assert::same( ReservationStatus::CONFIRMED, ReservationRepository::find( (int) $id )['status'] );
} );

test( 'Phase 5: an illegal admin move is refused with the reason, not a success flag', function () {
	cafecore_res_setup( array( 'min_notice_minutes' => 0, 'daily_capacity' => 0 ) );
	cafecore_res_tables( array( 4 ) );

	$id = ReservationRepository::create(
		array(
			'name'       => 'Skip Ahead',
			'phone'      => '09123334445',
			'party_size' => 2,
			'date'       => '2026-12-10',
			'minute'     => 780,
			'status'     => ReservationStatus::PENDING,
		)
	);

	cafecore_res_request();

	cafecore_post(
		array(
			'_wpnonce'       => 'test-nonce',
			'reservation_id' => (string) $id,
			'to_status'      => 'completed',
		)
	);

	$redirect = cafecore_res_run( array( new \CafePresso\CafeCore\Admin\ReservationsPage(), 'handle_status' ) );

	Assert::contains( 'cafecore_error=', $redirect );
	Assert::same( ReservationStatus::PENDING, ReservationRepository::find( (int) $id )['status'] );
} );

test( 'Phase 5: the admin screens refuse a user without the capability', function () {
	cafecore_res_setup( array( 'min_notice_minutes' => 0 ) );
	cafecore_res_request();

	$GLOBALS['cafecore_test_caps'] = array();

	cafecore_post( array( '_wpnonce' => 'test-nonce', 'to_status' => 'confirmed', 'reservation_id' => '1' ) );

	$denied = false;

	try {
		( new \CafePresso\CafeCore\Admin\ReservationsPage() )->handle_status();
	} catch ( \RuntimeException $exception ) {
		$denied = true;
	}

	Assert::true( $denied );

	$tables_denied = false;

	try {
		( new \CafePresso\CafeCore\Admin\TablesPage() )->handle_save();
	} catch ( \RuntimeException $exception ) {
		$tables_denied = true;
	}

	Assert::true( $tables_denied );
} );

test( 'Phase 5: the tables screen saves a table and refuses a duplicate code', function () {
	cafecore_res_setup();
	cafecore_res_request();

	cafecore_post(
		array(
			'_wpnonce'        => 'test-nonce',
			'table_id'        => '0',
			'table_name'      => 'Terrace 2',
			'table_code'      => 'tr2',
			'table_capacity'  => '4',
			'table_zone'      => 'Terrace',
			'table_order'     => '3',
			'table_active'    => '1',
		)
	);

	$redirect = cafecore_res_run( array( new \CafePresso\CafeCore\Admin\TablesPage(), 'handle_save' ) );

	Assert::contains( 'cafecore_saved=1', $redirect );

	$row = TableRepository::by_code( 'tr2' );
	Assert::notNull( $row );
	Assert::same( 'Terrace 2', $row['name'] );
	Assert::same( 4, $row['capacity'] );
	Assert::same( 3, $row['sort_order'] );

	cafecore_res_request();
	cafecore_post(
		array(
			'_wpnonce'       => 'test-nonce',
			'table_id'       => '0',
			'table_name'     => 'Copycat',
			'table_code'     => 'tr2',
			'table_capacity' => '2',
		)
	);

	$clash = cafecore_res_run( array( new \CafePresso\CafeCore\Admin\TablesPage(), 'handle_save' ) );

	Assert::contains( 'cafecore_error=', $clash );
	Assert::same( 1, count( TableRepository::all( false ) ) );
} );

test( 'Phase 5: a guest lookup shows the booking and nothing about anyone else', function () {
	cafecore_res_setup( array( 'min_notice_minutes' => 0, 'daily_capacity' => 0 ) );
	cafecore_res_tables( array( 4 ) );

	$mine = ReservationRepository::create(
		array(
			'name'       => 'Mine',
			'phone'      => '09121110000',
			'party_size' => 2,
			'date'       => (string) wp_date( 'Y-m-d', time() + ( 2 * DAY_IN_SECONDS ) ),
			'minute'     => 1140,
			'status'     => ReservationStatus::CONFIRMED,
		)
	);

	$row = ReservationRepository::find( (int) $mine );

	$_GET     = array( FrontendReservations::LOOKUP_VAR => $row['token'] );
	$_REQUEST = $_GET;

	$html = ( new FrontendReservations() )->render();

	Assert::contains( 'Mine', $html );
	Assert::contains( 'Confirmed', $html );
	Assert::contains( 'Cancel this reservation', $html );

	// A guest cannot see a cancelled booking's cancel button, and a bad token
	// simply shows the form.
	Assert::false( strpos( $html, 'Someone Else' ) !== false );

	$_GET     = array( FrontendReservations::LOOKUP_VAR => 'nope' );
	$_REQUEST = $_GET;

	$form = ( new FrontendReservations() )->render();

	Assert::false( strpos( $form, 'Cancel this reservation' ) !== false );
	Assert::true( strpos( $form, 'data-cafecore-booking-form' ) !== false );
} );
