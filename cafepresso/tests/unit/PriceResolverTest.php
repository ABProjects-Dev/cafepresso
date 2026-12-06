<?php
/**
 * Price resolution and option validation.
 *
 * These are the tests that protect the till: every price shown to a guest and
 * every line pushed to WooCommerce goes through the code exercised here.
 *
 * The bootstrap provides an in-memory post/meta store so no database is needed.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

use CafePresso\CafeCore\Products\PriceResolver;
use CafePresso\CafeCore\Products\ProductMeta;

/**
 * Size group: small free, medium +5, large +9.
 *
 * @return array
 */
function cafecore_size_group(): array {
	return array(
		'id'           => 'size',
		'title'        => 'Size',
		'selection'    => 'single',
		'required'     => true,
		'min_selected' => 0,
		'max_selected' => 1,
		'options'      => array(
			array( 'id' => 's', 'label' => 'Small', 'price_delta' => 0.0, 'is_default' => true, 'is_active' => true ),
			array( 'id' => 'm', 'label' => 'Medium', 'price_delta' => 5000.0, 'is_default' => false, 'is_active' => true ),
			array( 'id' => 'l', 'label' => 'Large', 'price_delta' => 9000.0, 'is_default' => false, 'is_active' => true ),
		),
	);
}

/**
 * Extras group: optional multi-select, max 2.
 *
 * @return array
 */
function cafecore_extras_group(): array {
	return array(
		'id'           => 'extras',
		'title'        => 'Extras',
		'selection'    => 'multiple',
		'required'     => false,
		'min_selected' => 0,
		'max_selected' => 2,
		'options'      => array(
			array( 'id' => 'shot', 'label' => 'Extra shot', 'price_delta' => 8000.0, 'is_default' => false, 'is_active' => true ),
			array( 'id' => 'syrup', 'label' => 'Syrup', 'price_delta' => 6000.0, 'is_default' => false, 'is_active' => true ),
			array( 'id' => 'oat', 'label' => 'Oat milk', 'price_delta' => 7000.0, 'is_default' => false, 'is_active' => true ),
			array( 'id' => 'old', 'label' => 'Retired syrup', 'price_delta' => 1.0, 'is_default' => false, 'is_active' => false ),
		),
	);
}

test( 'PriceResolver: base price is used when there is no sale', function () {
	$id = cafecore_test_product( array( '_cp_price' => 85000 ) );

	$price = PriceResolver::base_price( $id, 1700000000 );

	Assert::floatEquals( 85000.0, $price['price'] );
	Assert::false( $price['on_sale'] );
} );

test( 'PriceResolver: sale price applies inside the window only', function () {
	$id = cafecore_test_product(
		array(
			'_cp_price'          => 100000,
			'_cp_sale_price'     => 80000,
			'_cp_sale_starts_at' => '2026-03-01 09:00:00',
			'_cp_sale_ends_at'   => '2026-03-05 22:00:00',
		)
	);

	$before = PriceResolver::base_price( $id, strtotime( '2026-02-28 12:00:00 UTC' ) );
	$inside = PriceResolver::base_price( $id, strtotime( '2026-03-03 12:00:00 UTC' ) );
	$after  = PriceResolver::base_price( $id, strtotime( '2026-03-06 12:00:00 UTC' ) );

	Assert::floatEquals( 100000.0, $before['price'] );
	Assert::false( $before['on_sale'] );

	Assert::floatEquals( 80000.0, $inside['price'] );
	Assert::true( $inside['on_sale'] );

	Assert::floatEquals( 100000.0, $after['price'] );
	Assert::false( $after['on_sale'] );
} );

test( 'PriceResolver: a sale price above the regular price is ignored', function () {
	$id = cafecore_test_product(
		array(
			'_cp_price'      => 50000,
			'_cp_sale_price' => 60000,
		)
	);

	$price = PriceResolver::base_price( $id );

	Assert::floatEquals( 50000.0, $price['price'] );
	Assert::false( $price['on_sale'] );
} );

test( 'PriceResolver: option deltas are added to the base price', function () {
	$id = cafecore_test_product(
		array(
			'_cp_price'         => 80000,
			'_cp_option_groups' => array( cafecore_size_group(), cafecore_extras_group() ),
		)
	);

	$result = PriceResolver::resolve( $id, array( 'm', 'shot', 'syrup' ), 1 );

	Assert::true( $result['ok'] );
	Assert::floatEquals( 80000.0, $result['base'] );
	Assert::floatEquals( 99000.0, $result['unit'] ); // 80000 + 5000 size + 8000 shot + 6000 syrup
	Assert::floatEquals( 99000.0, $result['total'] );
	Assert::same( 3, count( $result['selections'] ) );
} );

test( 'PriceResolver: quantity multiplies the unit price', function () {
	$id = cafecore_test_product(
		array(
			'_cp_price'         => 80000,
			'_cp_option_groups' => array( cafecore_size_group() ),
		)
	);

	$result = PriceResolver::resolve( $id, array( 'l' ), 3 );

	Assert::true( $result['ok'] );
	Assert::floatEquals( 89000.0, $result['unit'] );
	Assert::floatEquals( 267000.0, $result['total'] );
	Assert::same( 3, $result['quantity'] );
} );

test( 'PriceResolver: required group missing is rejected', function () {
	$id = cafecore_test_product(
		array(
			'_cp_price'         => 80000,
			'_cp_option_groups' => array( cafecore_size_group() ),
		)
	);

	$result = PriceResolver::resolve( $id, array(), 1 );

	Assert::false( $result['ok'] );
	Assert::same( 'required_missing', $result['code'] );
	Assert::floatEquals( 0.0, $result['total'] );
} );

test( 'PriceResolver: unknown option ids are rejected, never priced', function () {
	$id = cafecore_test_product(
		array(
			'_cp_price'         => 80000,
			'_cp_option_groups' => array( cafecore_size_group() ),
		)
	);

	$result = PriceResolver::resolve( $id, array( 'free-coffee' ), 1 );

	Assert::false( $result['ok'] );
	Assert::same( 'invalid_option', $result['code'] );
} );

test( 'PriceResolver: an inactive option cannot be selected by a crafted request', function () {
	$id = cafecore_test_product(
		array(
			'_cp_price'         => 80000,
			'_cp_option_groups' => array( cafecore_extras_group() ),
		)
	);

	$result = PriceResolver::resolve( $id, array( 'old' ), 1 );

	Assert::false( $result['ok'] );
	Assert::same( 'invalid_option', $result['code'] );
} );

test( 'PriceResolver: two options from a single-selection group are rejected', function () {
	$id = cafecore_test_product(
		array(
			'_cp_price'         => 80000,
			'_cp_option_groups' => array( cafecore_size_group() ),
		)
	);

	$result = PriceResolver::resolve( $id, array( 's', 'l' ), 1 );

	Assert::false( $result['ok'] );
	Assert::same( 'too_many', $result['code'] );
} );

test( 'PriceResolver: exceeding the max on a multi group is rejected', function () {
	$id = cafecore_test_product(
		array(
			'_cp_price'         => 80000,
			'_cp_option_groups' => array( cafecore_extras_group() ),
		)
	);

	$result = PriceResolver::resolve( $id, array( 'shot', 'syrup', 'oat' ), 1 );

	Assert::false( $result['ok'] );
	Assert::same( 'too_many', $result['code'] );
} );

test( 'PriceResolver: duplicate selections are charged once', function () {
	$id = cafecore_test_product(
		array(
			'_cp_price'         => 80000,
			'_cp_option_groups' => array( cafecore_extras_group() ),
		)
	);

	$result = PriceResolver::resolve( $id, array( 'shot', 'shot', 'shot' ), 1 );

	Assert::true( $result['ok'] );
	Assert::floatEquals( 88000.0, $result['unit'] );
	Assert::same( 1, count( $result['selections'] ) );
} );

test( 'PriceResolver: out-of-stock products cannot be priced', function () {
	$id = cafecore_test_product(
		array(
			'_cp_price'        => 80000,
			'_cp_stock_status' => 'outofstock',
		)
	);

	$result = PriceResolver::resolve( $id, array(), 1 );

	Assert::false( $result['ok'] );
	Assert::same( 'out_of_stock', $result['code'] );
} );

test( 'PriceResolver: a draft product is not purchasable', function () {
	$id = cafecore_test_product(
		array( '_cp_price' => 80000 ),
		'draft'
	);

	$result = PriceResolver::resolve( $id, array(), 1 );

	Assert::false( $result['ok'] );
	Assert::same( 'unpublished', $result['code'] );
} );

test( 'PriceResolver: a product without options rejects stray selections', function () {
	$id = cafecore_test_product( array( '_cp_price' => 30000 ) );

	$bad = PriceResolver::resolve( $id, array( 'shot' ), 1 );
	Assert::false( $bad['ok'] );

	$good = PriceResolver::resolve( $id, array(), 2 );
	Assert::true( $good['ok'] );
	Assert::floatEquals( 60000.0, $good['total'] );
} );

test( 'PriceResolver: quantity is clamped to a sane range', function () {
	$id = cafecore_test_product( array( '_cp_price' => 10000 ) );

	Assert::same( 99, PriceResolver::resolve( $id, array(), 100000 )['quantity'] );
	Assert::same( 1, PriceResolver::resolve( $id, array(), 0 )['quantity'] );
	Assert::same( 1, PriceResolver::resolve( $id, array(), -5 )['quantity'] );
} );

test( 'PriceResolver: a missing product returns a clean error', function () {
	$result = PriceResolver::resolve( 999999, array(), 1 );

	Assert::false( $result['ok'] );
	Assert::same( 'not_found', $result['code'] );
	Assert::true( '' !== $result['message'], 'the client gets a human message' );
	Assert::floatEquals( 0.0, $result['total'] );
} );

test( 'PriceResolver: totals are rounded to four decimals', function () {
	$id = cafecore_test_product(
		array(
			'_cp_price'         => 10.55555,
			'_cp_option_groups' => array(
				array(
					'id'           => 'tiny',
					'title'        => 'Tiny',
					'selection'    => 'multiple',
					'required'     => false,
					'min_selected' => 0,
					'max_selected' => 0,
					'options'      => array(
						array( 'id' => 'a', 'label' => 'A', 'price_delta' => 0.00005, 'is_default' => false, 'is_active' => true ),
					),
				),
			),
		)
	);

	$result = PriceResolver::resolve( $id, array( 'a' ), 3 );

	Assert::true( $result['ok'] );
	// 10.55555 -> 10.5556 and 0.00005 -> 0.0001 (4dp each), so the unit is
	// 10.5557; the total is rounded again after multiplying by 3.
	Assert::floatEquals( 10.5557, $result['unit'], 0.0001 );
	Assert::floatEquals( 31.6671, $result['total'], 0.0001 );
} );
