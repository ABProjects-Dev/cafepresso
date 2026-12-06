<?php
/**
 * Rate-limit buckets for the public endpoints.
 *
 * The bucket is what decides whether a hotel's Wi-Fi locks out every guest
 * because one of them tapped "add to order" forty times, so these tests care
 * about what the key is built from and about the window arithmetic.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

use CafePresso\CafeCore\Helpers\Throttle;

test( 'Throttle: the bucket is per client, not per address', function () {
	cafecore_test_reset();

	$_SERVER['REMOTE_ADDR'] = '203.0.113.7';

	$guest = Throttle::key( 'cafecore_cart' );

	Assert::same( $guest, Throttle::key( 'cafecore_cart' ), 'the same client keeps the same bucket' );
	Assert::true( 0 === strpos( $guest, 'cafecore_cart_' ) );
	Assert::false( false !== strpos( $guest, '203.0.113.7' ), 'the address is hashed, never stored' );

	// Two guests behind one address: a cafe's Wi-Fi, a carrier's NAT.
	$GLOBALS['cafecore_test_user_id'] = 12;

	$first = Throttle::key( 'cafecore_cart' );

	$GLOBALS['cafecore_test_user_id'] = 13;

	$second = Throttle::key( 'cafecore_cart' );

	Assert::false( $first === $second, 'one guest must not spend another guest\'s allowance' );
	Assert::false( $first === $guest );

	// A different address is a different bucket as well.
	unset( $GLOBALS['cafecore_test_user_id'] );
	$_SERVER['REMOTE_ADDR'] = '198.51.100.4';

	Assert::false( Throttle::key( 'cafecore_cart' ) === $guest );

	// And a different endpoint never shares a bucket.
	$_SERVER['REMOTE_ADDR'] = '203.0.113.7';

	Assert::false( Throttle::key( 'cafecore_contact' ) === $guest );

	unset( $_SERVER['REMOTE_ADDR'] );
} );

test( 'Throttle: a bucket counts hits and refuses once the limit is reached', function () {
	cafecore_test_reset();

	$key = Throttle::key( 'cafecore_cart' );

	Assert::same( 0, Throttle::count( $key ) );
	Assert::true( Throttle::allowed( $key, 2 ) );

	Assert::same( 1, Throttle::hit( $key, 300 ) );
	Assert::same( 2, Throttle::hit( $key, 300 ) );

	Assert::same( 2, Throttle::count( $key ) );
	Assert::false( Throttle::allowed( $key, 2 ), 'two of two are spent' );
	Assert::true( Throttle::allowed( $key, 3 ), 'a larger limit still has room' );

	// A limit of zero must not mean "no limit" by accident: it clamps to one.
	$other = Throttle::key( 'cafecore_contact' );

	Assert::true( Throttle::allowed( $other, 0 ) );
	Throttle::hit( $other, 300 );
	Assert::false( Throttle::allowed( $other, 0 ) );

	// Nothing is ever negative.
	Assert::same( 0, Throttle::count( 'cafecore_cart_nothing_here' ) );
} );
