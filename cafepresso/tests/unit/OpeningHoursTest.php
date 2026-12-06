<?php
/**
 * Opening hours engine.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

use CafePresso\CafeCore\Core\Settings;
use CafePresso\CafeCore\Options\OpeningHours;
use CafePresso\CafeCore\Options\SpecialHours;

/**
 * Sets a full week to the same window unless a day is given.
 *
 * @param array $days Per-day overrides.
 * @return void
 */
function cafecore_set_week( array $days = array() ): void {
	SpecialHours::flush_cache();
	$defaults = array( 'closed' => false, 'open' => '09:00', 'close' => '18:00' );

	$week = array();

	foreach ( array( 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday' ) as $day ) {
		$week[ $day ] = isset( $days[ $day ] ) ? $days[ $day ] : $defaults;
	}

	Settings::update(
		array(
			'hours' => array(
				'weekly'           => $week,
				'slot_resolution'  => isset( $GLOBALS['cafecore_slot'] ) ? $GLOBALS['cafecore_slot'] : 30,
				'last_reservation' => isset( $GLOBALS['cafecore_buffer'] ) ? $GLOBALS['cafecore_buffer'] : 30,
			),
		)
	);
}

test( 'OpeningHours: the whole week exists even when the option is empty', function () {
	Settings::update( array( 'hours' => array() ) );

	$week = OpeningHours::week();

	Assert::same( 7, count( $week ) );

	foreach ( array( 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday' ) as $day ) {
		Assert::true( isset( $week[ $day ] ), $day . ' must exist' );
		Assert::true( isset( $week[ $day ]['closed'] ) );
	}
} );

test( 'OpeningHours: time <-> minutes round trip', function () {
	Assert::same( 0, OpeningHours::to_minutes( '00:00' ) );
	Assert::same( 570, OpeningHours::to_minutes( '09:30' ) );
	Assert::same( 1439, OpeningHours::to_minutes( '23:59' ) );
	Assert::same( '09:30', OpeningHours::from_minutes( 570 ) );
	Assert::same( '00:00', OpeningHours::from_minutes( 0 ) );

	Assert::null( OpeningHours::to_minutes( '9:30' ) );
	Assert::null( OpeningHours::to_minutes( '24:00' ) );
	Assert::null( OpeningHours::to_minutes( 'noon' ) );
} );

test( 'OpeningHours: from_minutes never produces an invalid time', function () {
	Assert::same( '00:00', OpeningHours::from_minutes( -120 ) );
	Assert::same( '23:59', OpeningHours::from_minutes( 5000 ) );
} );

test( 'OpeningHours: status is open inside the window', function () {
	cafecore_set_week();

	$timestamp = strtotime( '2026-03-04 12:00:00 UTC' ); // Wednesday.
	$status    = OpeningHours::status( $timestamp );

	Assert::true( $status['open'] );
	Assert::same( 'open', $status['reason'] );
	Assert::same( '09:00', $status['open_at'] );
	Assert::same( '18:00', $status['close_at'] );
} );

test( 'OpeningHours: status reports before / after closing', function () {
	cafecore_set_week();

	$before = OpeningHours::status( strtotime( '2026-03-04 07:30:00 UTC' ) );
	$after  = OpeningHours::status( strtotime( '2026-03-04 20:15:00 UTC' ) );

	Assert::false( $before['open'] );
	Assert::same( 'before_opening', $before['reason'] );

	Assert::false( $after['open'] );
	Assert::same( 'after_closing', $after['reason'] );
} );

test( 'OpeningHours: closing time itself is already closed', function () {
	cafecore_set_week();

	$status = OpeningHours::status( strtotime( '2026-03-04 18:00:00 UTC' ) );

	Assert::false( $status['open'] );
} );

test( 'OpeningHours: a closed day reports closed_day', function () {
	cafecore_set_week( array( 'friday' => array( 'closed' => true, 'open' => '09:00', 'close' => '18:00' ) ) );

	$status = OpeningHours::status( strtotime( '2026-03-06 12:00:00 UTC' ) ); // Friday.

	Assert::false( $status['open'] );
	Assert::same( 'closed_day', $status['reason'] );
	Assert::false( OpeningHours::is_open_on( '2026-03-06' ) );
	Assert::null( OpeningHours::window_for( '2026-03-06' ) );
	Assert::same( array(), OpeningHours::slots_for( '2026-03-06' ) );
} );

test( 'OpeningHours: slots respect the resolution and the closing buffer', function () {
	$GLOBALS['cafecore_slot']   = 30;
	$GLOBALS['cafecore_buffer'] = 30;

	cafecore_set_week( array( 'wednesday' => array( 'closed' => false, 'open' => '09:00', 'close' => '12:00' ) ) );

	$slots = OpeningHours::slots_for( '2026-03-04' );

	// 09:00 → 11:30 because the last reservation starts 30 minutes before closing.
	Assert::same( array( '09:00', '09:30', '10:00', '10:30', '11:00', '11:30' ), $slots );
} );

test( 'OpeningHours: a 60 minute buffer allows only one early slot on a short day', function () {
	$GLOBALS['cafecore_slot']   = 30;
	$GLOBALS['cafecore_buffer'] = 60;

	cafecore_set_week( array( 'wednesday' => array( 'closed' => false, 'open' => '09:00', 'close' => '10:00' ) ) );

	Assert::same( array( '09:00' ), OpeningHours::slots_for( '2026-03-04' ) );
} );

test( 'OpeningHours: a buffer longer than the window yields no slots', function () {
	$GLOBALS['cafecore_slot']   = 30;
	$GLOBALS['cafecore_buffer'] = 90;

	cafecore_set_week( array( 'wednesday' => array( 'closed' => false, 'open' => '09:00', 'close' => '10:00' ) ) );

	Assert::same( array(), OpeningHours::slots_for( '2026-03-04' ) );
} );

test( 'OpeningHours: zero buffer still stops before closing', function () {
	$GLOBALS['cafecore_slot']   = 60;
	$GLOBALS['cafecore_buffer'] = 0;

	cafecore_set_week( array( 'wednesday' => array( 'closed' => false, 'open' => '10:00', 'close' => '12:00' ) ) );

	Assert::same( array( '10:00', '11:00', '12:00' ), OpeningHours::slots_for( '2026-03-04' ) );
} );

test( 'OpeningHours: a special closed date overrides an open weekday', function () {
	cafecore_set_week();

	SpecialHours::save( '2026-03-04', true, '', '', 'Closed for a private event' );

	$status = OpeningHours::status( strtotime( '2026-03-04 12:00:00 UTC' ) );

	Assert::false( $status['open'] );
	Assert::same( 'special_closed', $status['reason'] );
	Assert::false( OpeningHours::is_open_on( '2026-03-04' ) );
} );

test( 'OpeningHours: special hours replace the window for that date', function () {
	cafecore_set_week();

	SpecialHours::save( '2026-03-04', false, '20:00', '23:00', 'Late night' );

	$window = OpeningHours::window_for( '2026-03-04' );

	Assert::same( array( 'open' => '20:00', 'close' => '23:00' ), $window );

	Assert::false( OpeningHours::status( strtotime( '2026-03-04 12:00:00 UTC' ) )['open'] );
	Assert::true( OpeningHours::status( strtotime( '2026-03-04 21:00:00 UTC' ) )['open'] );
} );

test( 'OpeningHours: a malformed date is treated as closed, never as open', function () {
	Assert::false( OpeningHours::is_open_on( 'not-a-date' ) );
	Assert::null( OpeningHours::window_for( '2026-13-45' ) );
	Assert::null( OpeningHours::date_to_timestamp( '2026-02-30' ) );
} );

test( 'OpeningHours: the weekday key is the schedule key on a translated site', function () {
	cafecore_set_week( array( 'friday' => array( 'closed' => true, 'open' => '', 'close' => '' ) ) );

	// WordPress's wp_date() answers `l` and `D` in the site's language. Keying
	// the schedule off those made every day "closed" on any non-English site:
	// no opening hours shown, and no table to book.
	$GLOBALS['cafecore_test_date_names'] = array(
		'Monday'    => 'Montag',
		'Tuesday'   => 'Dienstag',
		'Wednesday' => 'Mittwoch',
		'Thursday'  => 'Donnerstag',
		'Friday'    => 'Freitag',
		'Saturday'  => 'Samstag',
		'Sunday'    => 'Sonntag',
		'Mon'       => 'Mo',
		'Tue'       => 'Di',
		'Wed'       => 'Mi',
		'Thu'       => 'Do',
		'Fri'       => 'Fr',
		'Sat'       => 'Sa',
		'Sun'       => 'So',
	);

	$monday = OpeningHours::date_to_timestamp( '2026-12-07' );
	$friday = OpeningHours::date_to_timestamp( '2026-12-11' );

	Assert::same( 'monday', OpeningHours::weekday_key( $monday ) );
	Assert::same( 'friday', OpeningHours::weekday_key( $friday ) );

	Assert::true( OpeningHours::is_open_on( '2026-12-07' ), 'Monday is open' );
	Assert::false( OpeningHours::is_open_on( '2026-12-11' ), 'Friday is closed' );
	Assert::true( OpeningHours::status( $monday + ( 10 * HOUR_IN_SECONDS ) )['open'] );
	Assert::false( OpeningHours::status( $friday + ( 10 * HOUR_IN_SECONDS ) )['open'] );
	Assert::notNull( OpeningHours::window_for( '2026-12-07' ) );
	Assert::null( OpeningHours::window_for( '2026-12-11' ) );

	// The short name is the one the site language uses, not three letters of it.
	$summary = OpeningHours::summary();

	Assert::same( 'Monday', $summary[1]['label'] );
	Assert::same( 'Mo', $summary[1]['short'] );

	unset( $GLOBALS['cafecore_test_date_names'] );

	Assert::same( 'Mon', OpeningHours::summary()[1]['short'], 'an English site is unchanged' );
} );

test( 'OpeningHours: summary lists all seven days for the menu footer', function () {
	cafecore_set_week( array( 'friday' => array( 'closed' => true, 'open' => '', 'close' => '' ) ) );

	$summary = OpeningHours::summary();

	Assert::same( 7, count( $summary ) );

	$friday = null;
	foreach ( $summary as $row ) {
		if ( 'friday' === $row['day'] ) {
			$friday = $row;
		}
	}

	Assert::true( null !== $friday );
	Assert::true( $friday['closed'] );
} );
