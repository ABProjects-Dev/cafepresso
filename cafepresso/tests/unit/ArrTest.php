<?php
/**
 * Array helper tests.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

use CafePresso\CafeCore\Helpers\Arr;

test( 'Arr: dot-path get', function () {
	$source = array( 'a' => array( 'b' => array( 'c' => 42 ) ) );

	Assert::same( 42, Arr::get( $source, 'a.b.c' ) );
	Assert::same( 'fallback', Arr::get( $source, 'a.b.x', 'fallback' ) );
	Assert::same( 'fallback', Arr::get( $source, 'z.y.x', 'fallback' ) );
} );

test( 'Arr: dot-path set creates intermediate arrays', function () {
	$target = array();
	Arr::set( $target, 'a.b.c', 7 );

	Assert::same( 7, Arr::get( $target, 'a.b.c' ) );
} );

test( 'Arr: has() distinguishes null from missing', function () {
	$source = array( 'a' => array( 'b' => null ) );

	Assert::true( Arr::has( $source, 'a.b' ) );
	Assert::false( Arr::has( $source, 'a.c' ) );
} );

test( 'Arr: merge_known only keeps known keys and recurses into maps', function () {
	$defaults = array(
		'a' => 1,
		'b' => array( 'c' => 2, 'd' => 3 ),
	);
	$input = array(
		'a'    => 10,
		'b'    => array( 'c' => 20, 'evil' => 'x' ),
		'evil' => 'drop me',
	);

	$merged = Arr::merge_known( $defaults, $input );

	Assert::same( 10, $merged['a'] );
	Assert::same( 20, $merged['b']['c'] );
	Assert::same( 3, $merged['b']['d'] );
	Assert::false( array_key_exists( 'evil', $merged ) );
	Assert::false( array_key_exists( 'evil', $merged['b'] ) );
} );

test( 'Arr: ids() keeps positive integers and removes duplicates', function () {
	Assert::same( array( 3, 7 ), Arr::ids( array( '3', 7, 0, -2, 3.9, 'x' ) ) );
	Assert::same( array(), Arr::ids( null ) );
} );

test( 'Arr: is_assoc()', function () {
	Assert::false( Arr::is_assoc( array() ) );
	Assert::false( Arr::is_assoc( array( 'a', 'b' ) ) );
	Assert::true( Arr::is_assoc( array( 'k' => 'v' ) ) );
} );
