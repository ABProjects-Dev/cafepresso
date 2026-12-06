<?php
/**
 * Product meta sanitizers.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

use CafePresso\CafeCore\Products\ProductMeta;

test( 'ProductMeta: price sanitizer accepts Persian digits and stays non-negative', function () {
	Assert::floatEquals( 85000.0, (float) ProductMeta::sanitize( ProductMeta::PRICE, '۸۵۰۰۰' ) );
	Assert::floatEquals( 0.0, (float) ProductMeta::sanitize( ProductMeta::PRICE, '-5000' ) );
	Assert::floatEquals( 0.0, (float) ProductMeta::sanitize( ProductMeta::PRICE, 'free' ) );
} );

test( 'ProductMeta: prices are capped so a typo cannot create a 10^20 order', function () {
	$huge = ProductMeta::sanitize( ProductMeta::PRICE, '999999999999999999' );

	Assert::true( (float) $huge <= ProductMeta::MAX_PRICE );
	Assert::true( (float) $huge > 0 );
} );

test( 'ProductMeta: stock status only accepts the three known values', function () {
	Assert::same( 'instock', ProductMeta::sanitize( ProductMeta::STOCK, 'instock' ) );
	Assert::same( 'outofstock', ProductMeta::sanitize( ProductMeta::STOCK, 'outofstock' ) );
	Assert::same( 'onbackorder', ProductMeta::sanitize( ProductMeta::STOCK, 'onbackorder' ) );
	Assert::same( 'instock', ProductMeta::sanitize( ProductMeta::STOCK, 'hacked' ) );
} );

test( 'ProductMeta: booleans store as 1/0, not "on"/""', function () {
	Assert::same( 1, ProductMeta::sanitize( ProductMeta::IS_POPULAR, 'on' ) );
	Assert::same( 1, ProductMeta::sanitize( ProductMeta::IS_POPULAR, '1' ) );
	Assert::same( 0, ProductMeta::sanitize( ProductMeta::IS_POPULAR, '' ) );
	Assert::same( 0, ProductMeta::sanitize( ProductMeta::IS_POPULAR, 'false' ) );
} );

test( 'ProductMeta: datetime sanitizer stores UTC and rejects rolled-over dates', function () {
	Assert::same( '2026-03-01 09:30:00', ProductMeta::sanitize_datetime( '2026-03-01T09:30' ) );
	Assert::same( '', ProductMeta::sanitize_datetime( '2026-02-30T10:00' ) );
	Assert::same( '', ProductMeta::sanitize_datetime( 'tomorrow' ) );
	Assert::same( '', ProductMeta::sanitize_datetime( '2026-03-01T25:00' ) );
} );

test( 'ProductMeta: nutrition accepts per-100g numbers and drops junk keys', function () {
	$nutrition = ProductMeta::sanitize_nutrition(
		array(
			'calories' => '۲۵۰',
			'sugar'    => '12.6',
			'fat'      => '-2',
			'caffeine' => 'abc',
			'evil'     => '1',
		)
	);

	Assert::same( 250, $nutrition['calories'] );
	Assert::same( 13, $nutrition['sugar'] );
	Assert::same( 0, $nutrition['fat'] );
	Assert::same( 0, $nutrition['caffeine'] );
	Assert::false( isset( $nutrition['evil'] ) );
} );

test( 'ProductMeta: allergens are limited to the known list', function () {
	$allergens = ProductMeta::sanitize(
		ProductMeta::ALLERGENS,
		array( 'milk', 'nuts', 'unobtainium', 'milk' )
	);

	Assert::same( array( 'milk', 'nuts' ), array_values( $allergens ) );
} );

test( 'ProductMeta: gallery keeps only valid attachment ids', function () {
	$gallery = ProductMeta::sanitize( ProductMeta::GALLERY, array( 12, '12', 0, -4, 'x', 34 ) );

	Assert::same( array( 12, 34 ), array_values( $gallery ) );
} );

test( 'ProductMeta: prep time is clamped to a realistic range', function () {
	Assert::same( 0, ProductMeta::sanitize( ProductMeta::PREP_TIME, '-20' ) );
	Assert::same( 0, ProductMeta::sanitize( ProductMeta::PREP_TIME, '9999' ), 'out of range falls back' );
	Assert::same( ProductMeta::MAX_PREP_TIME, ProductMeta::sanitize( ProductMeta::PREP_TIME, (string) ProductMeta::MAX_PREP_TIME ) );
	Assert::same( 12, ProductMeta::sanitize( ProductMeta::PREP_TIME, '12' ) );
} );

test( 'ProductMeta: a product with no price is still "available"', function () {
	$id = cafecore_test_product( array( '_cp_stock_status' => 'instock' ) );

	Assert::true( ProductMeta::is_available( $id ) );
} );

test( 'ProductMeta: availability follows stock status', function () {
	$instock    = cafecore_test_product( array( '_cp_stock_status' => 'instock' ) );
	$backorder  = cafecore_test_product( array( '_cp_stock_status' => 'onbackorder' ) );
	$outofstock = cafecore_test_product( array( '_cp_stock_status' => 'outofstock' ) );

	Assert::true( ProductMeta::is_available( $instock ) );
	Assert::true( ProductMeta::is_available( $backorder ) );
	Assert::false( ProductMeta::is_available( $outofstock ) );
	Assert::false( ProductMeta::is_available( 999999 ) );
} );
