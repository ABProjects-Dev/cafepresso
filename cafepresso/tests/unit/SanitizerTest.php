<?php
/**
 * Sanitizer tests – these guard every write path in the product.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

use CafePresso\CafeCore\Helpers\Sanitizer;

test( 'Sanitizer: Iranian phone numbers are normalised to 09xxxxxxxxx', function () {
	Assert::same( '09121234567', Sanitizer::phone( '0912 123 4567' ) );
	Assert::same( '09121234567', Sanitizer::phone( '+98 912 123 4567' ) );
	Assert::same( '09121234567', Sanitizer::phone( '00989121234567' ) );
	Assert::same( '09121234567', Sanitizer::phone( '989121234567' ) );
	Assert::same( '09121234567', Sanitizer::phone( '۰۹۱۲۱۲۳۴۵۶۷' ) );
	Assert::same( '09121234567', Sanitizer::phone( '(0912) 123-4567' ) );
} );

test( 'Sanitizer: absurd phone input is rejected instead of stored', function () {
	Assert::same( '', Sanitizer::phone( '123' ) );
	Assert::same( '', Sanitizer::phone( 'not a phone' ) );
	Assert::same( '', Sanitizer::phone( '' ) );
	Assert::same( '', Sanitizer::phone( '1234567890123456789' ) );
} );

test( 'Sanitizer: WhatsApp numbers become international digits', function () {
	Assert::same( '989121234567', Sanitizer::whatsapp( '09121234567' ) );
	Assert::same( '989121234567', Sanitizer::whatsapp( '+989121234567' ) );
	Assert::same( '', Sanitizer::whatsapp( 'abc' ) );
} );

test( 'Sanitizer: colours are validated', function () {
	Assert::same( '#c97b4a', Sanitizer::color( '#C97B4A' ) );
	Assert::same( '#fff', Sanitizer::color( 'fff' ) );
	Assert::same( '#123456', Sanitizer::color( 'red', '#123456' ) );
	Assert::same( '#123456', Sanitizer::color( '#12345', '#123456' ) );
	Assert::same( '#123456', Sanitizer::color( '#1234567', '#123456' ) );
	Assert::same( '', Sanitizer::color( 'javascript:alert(1)' ) );
} );

test( 'Sanitizer: URLs with dangerous schemes are dropped', function () {
	Assert::same( 'https://instagram.com/cafe', Sanitizer::url( 'https://instagram.com/cafe' ) );
	Assert::same( '', Sanitizer::url( 'javascript:alert(1)' ) );
	Assert::same( '', Sanitizer::url( 'data:text/html;base64,AAAA' ) );
	Assert::same( 'tel:+989121234567', Sanitizer::url( 'tel:+989121234567' ) );
} );

test( 'Sanitizer: times are validated in 24h format', function () {
	Assert::same( '08:00', Sanitizer::time( '8:00' ) );
	Assert::same( '22:30', Sanitizer::time( '22:30' ) );
	Assert::same( '09:05', Sanitizer::time( '۰۹:۰۵' ) );
	Assert::same( '', Sanitizer::time( '25:00' ) );
	Assert::same( '', Sanitizer::time( '08:75' ) );
	Assert::same( '', Sanitizer::time( 'morning' ) );
} );

test( 'Sanitizer: integer ranges clamp or fall back', function () {
	Assert::same( 12, Sanitizer::int_range( '12', 1, 20 ) );
	Assert::same( 5, Sanitizer::int_range( '999', 1, 20, 5 ) );
	Assert::same( 3, Sanitizer::int_range( '۳', 1, 20, 5 ) );
	Assert::same( 7, Sanitizer::int_range( 'abc', 1, 20, 7 ) );
} );

test( 'Sanitizer: booleans accept the values HTML actually sends', function () {
	foreach ( array( '1', 1, true, 'on', 'yes', 'true' ) as $truthy ) {
		Assert::true( Sanitizer::bool( $truthy ), 'should be true: ' . var_export( $truthy, true ) );
	}

	foreach ( array( '0', 0, '', false, 'off', 'no', null ) as $falsy ) {
		Assert::false( Sanitizer::bool( $falsy ), 'should be false: ' . var_export( $falsy, true ) );
	}
} );

test( 'Sanitizer: choices are whitelisted', function () {
	$allowed = array( 'grid', 'list' );

	Assert::same( 'grid', Sanitizer::choice( 'grid', $allowed ) );
	Assert::same( 'list', Sanitizer::choice( 'list', $allowed, 'grid' ) );
	Assert::same( 'grid', Sanitizer::choice( 'carousel', $allowed, 'grid' ) );
	Assert::same( array( 'grid' ), Sanitizer::choice_list( array( 'grid', 'evil', 'grid' ), $allowed ) );
} );

test( 'Sanitizer: emails must be valid', function () {
	Assert::same( 'hello@example.com', Sanitizer::email( ' hello@example.com ' ) );
	Assert::same( '', Sanitizer::email( 'not-an-email' ) );
	Assert::same( '', Sanitizer::email( 'a@b' ) );
} );

test( 'Sanitizer: coordinates are bounded', function () {
	Assert::same( '35.6892', Sanitizer::coordinate( '35.6892', true ) );
	Assert::same( '', Sanitizer::coordinate( '91.5', true ) );
	Assert::same( '51.389', Sanitizer::coordinate( '51.389', false ) );
	Assert::same( '', Sanitizer::coordinate( 'abc', false ) );
} );
