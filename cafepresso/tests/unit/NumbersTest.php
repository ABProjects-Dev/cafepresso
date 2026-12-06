<?php
/**
 * Numeral and money formatting tests.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

use CafePresso\CafeCore\Helpers\Numbers;

test( 'Numbers: digits convert both ways', function () {
	Assert::same( '۱۲۳۴۵۶۷۸۹۰', Numbers::to_persian_digits( '1234567890' ) );
	Assert::same( '1234567890', Numbers::to_latin_digits( '۱۲۳۴۵۶۷۸۹۰' ) );
	Assert::same( '1234567890', Numbers::to_latin_digits( '١٢٣٤٥٦٧٨٩٠' ) );
	Assert::same( '12.5', Numbers::to_latin_digits( '۱۲٫۵' ) );
} );

test( 'Numbers: formatting groups thousands', function () {
	Assert::same( '1,250,000', Numbers::format( 1250000 ) );
	Assert::same( '12,500.50', Numbers::format( 12500.5, 2 ) );
	// Persian formatting uses the Persian thousands/decimal separators, then digits.
	$persian = Numbers::localize( Numbers::format( 1250000, 0, '٫', '٬' ), Numbers::PERSIAN );
	Assert::same( '۱٬۲۵۰٬۰۰۰', $persian );
} );

test( 'Numbers: localize only changes digits', function () {
	Assert::same( '۱۲۳', Numbers::localize( '123', Numbers::PERSIAN ) );
	Assert::same( '123', Numbers::localize( '123', Numbers::LATIN ) );
	Assert::same( '1.5', Numbers::localize( '1.5', Numbers::LATIN ) );
} );

test( 'Numbers: to_float accepts Persian input and rejects junk', function () {
	Assert::same( 1500.0, Numbers::to_float( '1500' ) );
	Assert::same( 1500.0, Numbers::to_float( '۱۵۰۰' ) );
	Assert::same( 1500.5, Numbers::to_float( '1,500.5' ) );
	Assert::same( 1250000.0, Numbers::to_float( '1,250,000' ) );
	Assert::same( 50000.0, Numbers::to_float( '50,000' ) );
	Assert::same( 50000.0, Numbers::to_float( '۵۰٬۰۰۰' ) );

	// A comma that does not group three digits is a decimal point: "1,5" is one
	// and a half, not fifteen.
	Assert::same( 1.5, Numbers::to_float( '1,5' ) );
	Assert::same( 12.75, Numbers::to_float( '12,75' ) );
	Assert::same( 1.5, Numbers::to_float( '۱٫۵' ) );

	// And a grouping that cannot be either is not a number.
	Assert::same( null, Numbers::to_float( '1,234,56' ) );
	Assert::same( null, Numbers::to_float( '1,2,3' ) );
	Assert::same( null, Numbers::to_float( 'free' ) );
	Assert::same( null, Numbers::to_float( '' ) );
	Assert::same( null, Numbers::to_float( array( 1 ) ) );
} );

test( 'Numbers: money rounds to storage precision', function () {
	Assert::floatEquals( 12.3457, Numbers::round_money( 12.34567 ) );
	Assert::floatEquals( 0.1, Numbers::round_money( 0.1 ) );
} );
