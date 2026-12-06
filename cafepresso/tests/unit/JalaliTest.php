<?php
/**
 * Jalali conversion tests.
 *
 * Reference pairs are the widely published Nowruz dates, which is also the only
 * thing a shop owner can verify by hand.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

use CafePresso\CafeCore\Core\Settings;
use CafePresso\CafeCore\Helpers\Jalali;

test( 'Jalali: 1 Farvardin converts to 21 March for normal years', function () {
	$jal = Jalali::to_gregorian( 1400, 1, 1 );
	Assert::same( array( 'gy' => 2021, 'gm' => 3, 'gd' => 21 ), $jal );

	$jal = Jalali::to_gregorian( 1403, 1, 1 );
	Assert::same( array( 'gy' => 2024, 'gm' => 3, 'gd' => 20 ), $jal );
} );

test( 'Jalali: leap years start on 20 March and have 30 Esfand days', function () {
	// 1403 is a leap year in the official Iranian calendar.
	Assert::true( Jalali::is_leap( 1403 ), '1403 should be leap' );
	Assert::same( 30, Jalali::month_length( 1403, 12 ) );

	// 1402 is not.
	Assert::false( Jalali::is_leap( 1402 ), '1402 should not be leap' );
	Assert::same( 29, Jalali::month_length( 1402, 12 ) );
} );

test( 'Jalali: round trip is stable for a full year of days', function () {
	foreach ( array( 1399, 1400, 1401, 1402, 1403, 1404 ) as $year ) {
		for ( $day = 1; $day <= 29; $day++ ) {
			$greg = Jalali::to_gregorian( $year, 12, $day );
			$back = Jalali::from_gregorian( $greg['gy'], $greg['gm'], $greg['gd'] );

			Assert::same( $year, $back['jy'], "year mismatch for {$year}/12/{$day}" );
			Assert::same( 12, $back['jm'] );
			Assert::same( $day, $back['jd'] );
		}
	}
} );

test( 'Jalali: every month length is valid and the day after the last day rolls over', function () {
	foreach ( array( 1402, 1403 ) as $year ) {
		for ( $month = 1; $month <= 12; $month++ ) {
			$length = Jalali::month_length( $year, $month );
			Assert::true( $length >= 29 && $length <= 31, "bad length for {$year}/{$month}" );

			$greg = Jalali::to_gregorian( $year, $month, $length );
			$next = Jalali::from_gregorian( $greg['gy'], $greg['gm'], $greg['gd'] + 1 );

			if ( 12 === $month ) {
				Assert::same( $year + 1, $next['jy'] );
				Assert::same( 1, $next['jm'] );
			} else {
				Assert::same( $month + 1, $next['jm'] );
			}
			Assert::same( 1, $next['jd'] );
		}
	}
} );

test( 'Jalali: invalid dates are rejected', function () {
	Assert::false( Jalali::is_valid( 1403, 12, 31 ), 'Esfand never has 31 days' );
	Assert::false( Jalali::is_valid( 1402, 12, 30 ), '1402 Esfand has 29 days' );
	Assert::false( Jalali::is_valid( 1403, 7, 31 ), 'Mehr has 30 days' );
	Assert::false( Jalali::is_valid( 1403, 13, 1 ), 'there is no 13th month' );
	Assert::true( Jalali::is_valid( 1403, 6, 31 ), 'Shahrivar has 31 days' );

	Assert::throws( function () {
		Jalali::to_gregorian( 1403, 12, 31 );
	}, 'InvalidArgumentException' );
} );

test( 'Jalali: formatting replaces tokens and leaves other characters alone', function () {
	cafecore_test_reset();

	// 21 March 2026 12:00 UTC: 1 Farvardin 1405, a Saturday.
	$timestamp = gmmktime( 12, 0, 0, 3, 21, 2026 );
	$formatted = Jalali::format( $timestamp, 'Y/m/d' );

	Assert::same( '1405/01/01', $formatted );

	$named = Jalali::format( $timestamp, 'j F Y' );
	Assert::contains( 'Farvardin', $named );

	Assert::same( 'Saturday', Jalali::format( $timestamp, 'l' ) );
	Assert::same( 'Saturday', Jalali::format( $timestamp, 'D' ), 'Persian has no short weekday' );
	Assert::same( 'Farvardin', Jalali::format( $timestamp, 'M' ), 'and no short month' );
	Assert::same( '6', Jalali::format( $timestamp, 'N' ), 'ISO weekday: Saturday is 6, not the day of the month' );
	Assert::same( '31', Jalali::format( $timestamp, 't' ) );
	Assert::same( '12:00:00', Jalali::format( $timestamp, 'H:i:s' ) );
	Assert::same( '12 pm', Jalali::format( $timestamp, 'g a' ) );
	Assert::same( '12 AM', Jalali::format( gmmktime( 0, 0, 0, 3, 21, 2026 ), 'g A' ), 'midnight is 12, not 0' );
	Assert::same( '11 PM', Jalali::format( gmmktime( 23, 0, 0, 3, 21, 2026 ), 'g A' ) );
	Assert::same( '1405/01 @ 12', Jalali::format( $timestamp, 'Y/m @ H' ), 'a character with no meaning is left alone' );

	// Sunday is 7 and Monday is 1.
	Assert::same( '7', Jalali::format( gmmktime( 12, 0, 0, 3, 22, 2026 ), 'N' ) );
	Assert::same( '1', Jalali::format( gmmktime( 12, 0, 0, 3, 23, 2026 ), 'N' ) );
} );

test( 'Jalali: formatting reads the wall clock of the site timezone', function () {
	cafecore_test_reset();

	$timestamp = gmmktime( 12, 0, 0, 3, 21, 2026 );

	// Tehran is UTC+3:30 all year: the same instant is 15:30 there.
	$GLOBALS['cafecore_test_timezone'] = 'Asia/Tehran';

	Assert::same( '1405/01/01 15:30', Jalali::format( $timestamp, 'Y/m/d H:i' ) );

	// 21:30 UTC is already the next day in Tehran.
	Assert::same( '1405/01/02', Jalali::format( gmmktime( 21, 30, 0, 3, 21, 2026 ), 'Y/m/d' ) );
	Assert::same( '1405/01/01', Jalali::format( gmmktime( 20, 29, 0, 3, 21, 2026 ), 'Y/m/d' ) );
} );

test( 'Jalali: display() follows the date format and numeral settings', function () {
	cafecore_test_reset();

	$timestamp = gmmktime( 20, 30, 0, 12, 10, 2026 );

	Assert::true( Jalali::is_enabled(), 'the Jalali calendar is the default' );
	Assert::same( 'Thursday 19 Azar 1405, 20:30', Jalali::display( $timestamp, 'l j F Y, H:i' ) );

	Settings::update( array( 'general' => array( 'numeral_system' => 'persian' ) ) );

	Assert::same( 'Thursday ۱۹ Azar ۱۴۰۵, ۲۰:۳۰', Jalali::display( $timestamp, 'l j F Y, H:i' ) );

	Settings::update( array( 'general' => array( 'date_format' => 'gregorian' ) ) );

	Assert::false( Jalali::is_enabled() );
	Assert::same( 'Thursday 10 December 2026, 20:30', Jalali::display( $timestamp, 'l j F Y, H:i' ) );
} );
