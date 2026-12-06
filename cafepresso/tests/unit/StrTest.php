<?php
/**
 * String helper tests (multibyte safety matters for Persian).
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

use CafePresso\CafeCore\Helpers\Str;

test( 'Str: length counts Persian characters, not bytes', function () {
	Assert::same( 4, Str::length( 'کافه' ) );
	Assert::same( 3, Str::length( 'abc' ) );
} );

test( 'Str: limit truncates on character boundaries', function () {
	$result = Str::limit( 'قهوه تازه دم', 5 );

	// Five characters include the trailing space, which is trimmed before the ellipsis.
	Assert::same( 'قهوه…', $result );
	Assert::same( 'short', Str::limit( 'short', 20 ) );
	Assert::same( '', Str::limit( 'abc', 0 ) );
} );

test( 'Str: contains / starts_with / ends_with are PHP 7.4 safe', function () {
	Assert::true( Str::contains( 'cafe espresso', 'espresso' ) );
	Assert::false( Str::contains( 'cafe', 'tea' ) );
	Assert::true( Str::starts_with( 'cafepress', 'cafe' ) );
	Assert::true( Str::ends_with( 'cafepress', 'press' ) );
	Assert::false( Str::ends_with( 'cafepress', 'cafe' ) );
} );

test( 'Str: random_token is URL safe and unique enough', function () {
	$token = Str::random_token( 16 );

	Assert::same( 16, strlen( $token ) );
	Assert::same( 1, preg_match( '/^[a-z0-9]+$/', $token ) );
	Assert::true( Str::random_token( 16 ) !== Str::random_token( 16 ) );
} );

test( 'Str: search_key folds the two spellings of a Persian word into one', function () {
	// The menu writes the Persian letters; the guest's keyboard may produce the
	// Arabic ones. After folding, both are the same key.
	$persian = Str::search_key( 'کاپوچینو' );
	$arabic  = Str::search_key( 'كاپوچينو' );

	Assert::same( $persian, $arabic );
	Assert::same( 'کاپوچینو', $persian );

	// Alef with or without a hamza or madda, heh with or without the dots.
	Assert::same( Str::search_key( 'اب' ), Str::search_key( 'آب' ) );
	Assert::same( Str::search_key( 'اب' ), Str::search_key( 'أب' ) );
	Assert::same( Str::search_key( 'خانه' ), Str::search_key( 'خانة' ) );

	// A zero-width non-joiner and a space are the same separator.
	Assert::same( Str::search_key( 'آب پرتقال' ), Str::search_key( 'آب‌پرتقال' ) );

	// Digits in either script are the Latin ones.
	Assert::same( '2 3', Str::search_key( '۲ ٣' ) );

	// Vowel marks and tatweel are not letters.
	Assert::same( 'علی', Str::search_key( 'عَلِی' ) );
	Assert::same( 'کتاب', Str::search_key( 'کـتـاب' ) );

	// Latin text is only lower-cased and tidied.
	Assert::same( 'iced tea', Str::search_key( "  Iced   Tea " ) );
	Assert::same( '', Str::search_key( '   ' ) );
} );

test( 'Str: squish collapses whitespace', function () {
	Assert::same( 'a b c', Str::squish( "  a\n\t b   c  " ) );
} );

test( 'Str: humanize turns keys into labels', function () {
	Assert::same( 'Dine in', Str::humanize( 'dine_in' ) );
	Assert::same( 'Menu order', Str::humanize( 'menu-order' ) );
} );
