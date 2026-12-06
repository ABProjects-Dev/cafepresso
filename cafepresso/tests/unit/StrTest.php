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

test( 'Str: squish collapses whitespace', function () {
	Assert::same( 'a b c', Str::squish( "  a\n\t b   c  " ) );
} );

test( 'Str: humanize turns keys into labels', function () {
	Assert::same( 'Dine in', Str::humanize( 'dine_in' ) );
	Assert::same( 'Menu order', Str::humanize( 'menu-order' ) );
} );
