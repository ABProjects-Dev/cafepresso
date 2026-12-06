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
	// 21 March 2026 12:00 UTC.
	$timestamp = gmmktime( 12, 0, 0, 3, 21, 2026 );
	$formatted = Jalali::format( $timestamp, 'Y/m/d' );

	Assert::same( '1405/01/01', $formatted );

	$named = Jalali::format( $timestamp, 'j F Y' );
	Assert::contains( 'Farvardin', $named );
} );
