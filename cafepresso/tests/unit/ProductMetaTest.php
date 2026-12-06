<?php
/**
 * Product meta sanitizers.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

use CafePresso\CafeCore\Products\ProductDuplicator;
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

test( 'ProductMeta: what an owner types into a sale window is the site clock, stored as UTC', function () {
	$GLOBALS['cafecore_test_timezone'] = 'Asia/Tehran';

	// 09:30 in Tehran is 06:00 UTC. Before this conversion the sale started at
	// 12:30 local because 09:30 was taken to be UTC.
	Assert::same( '2026-03-01 06:00:00', ProductMeta::local_to_utc( '2026-03-01T09:30' ) );
	Assert::same( '2026-03-01 06:00:00', ProductMeta::local_to_utc( '2026-03-01 09:30' ) );

	// What the form shows is the same wall clock, so a round trip is lossless.
	$utc = ProductMeta::local_to_utc( '2026-03-01T09:30' );
	Assert::same( '2026-03-01T09:30', \CafePresso\CafeCore\Products\ProductMetaBoxes::to_input_datetime( $utc ) );

	// Nothing typed, or nonsense typed, stays nothing.
	Assert::same( '', ProductMeta::local_to_utc( '' ) );
	Assert::same( '', ProductMeta::local_to_utc( 'tomorrow' ) );
	Assert::same( '', ProductMeta::local_to_utc( '2026-02-30T10:00' ) );

	unset( $GLOBALS['cafecore_test_timezone'] );
	Assert::same( '2026-03-01 09:30:00', ProductMeta::local_to_utc( '2026-03-01T09:30' ), 'UTC site: unchanged' );
} );

test( 'ProductMeta: a linked shop product is read from the shop once per request', function () {
	if ( ! function_exists( 'wc_get_product' ) ) {
		return;
	}

	cafecore_test_reset();

	$shop = new class() {
		/** @return string */
		public function get_type() {
			return 'simple';
		}

		/** @return string */
		public function get_status() {
			return 'publish';
		}

		/**
		 * @param string $key    Meta key.
		 * @param bool   $single Single.
		 * @return mixed
		 */
		public function get_meta( $key, $single = true ) {
			return '';
		}

		/** @return bool */
		public function is_in_stock() {
			return true;
		}
	};

	$GLOBALS['cafecore_test_wc_products']       = array( 7 => $shop );
	$GLOBALS['cafecore_test_wc_product_reads']  = array();

	$post_id = cafecore_test_product( array( ProductMeta::WC_PRODUCT_ID => 7 ) );

	// Three questions about the same product, as the menu asks them.
	Assert::true( ProductMeta::has_external_woocommerce_product( $post_id ) );
	Assert::true( null !== ProductMeta::linked_woocommerce_product( $post_id ) );
	Assert::true( ProductMeta::is_available( $post_id ) );
	Assert::true( ProductMeta::is_linkable_product( $shop ) );

	Assert::same( 1, (int) $GLOBALS['cafecore_test_wc_product_reads'][7], 'one lookup, not one per question' );

	// A mirror points back at its menu item, so it is not an external product
	// and can never be linked to one.
	$mirrored = cafecore_test_product( array( ProductMeta::WC_PRODUCT_ID => 8 ) );

	$mirror = new class( $mirrored ) {
		/** @var int */
		private $menu_item_id;

		/**
		 * @param int $menu_item_id Menu item the mirror belongs to.
		 */
		public function __construct( int $menu_item_id ) {
			$this->menu_item_id = $menu_item_id;
		}

		/** @return string */
		public function get_type() {
			return 'simple';
		}

		/** @return string */
		public function get_status() {
			return 'publish';
		}

		/**
		 * @param string $key    Meta key.
		 * @param bool   $single Single.
		 * @return mixed
		 */
		public function get_meta( $key, $single = true ) {
			return '_cp_menu_item_id' === $key ? $this->menu_item_id : '';
		}
	};

	$GLOBALS['cafecore_test_wc_products'][8] = $mirror;

	Assert::false( ProductMeta::is_linkable_product( $mirror ) );
	Assert::false( ProductMeta::has_external_woocommerce_product( $mirrored ) );
	Assert::null( ProductMeta::linked_woocommerce_product( $mirrored ) );

	// Flushing re-reads.
	ProductMeta::flush_shop_cache();

	Assert::true( ProductMeta::has_external_woocommerce_product( $post_id ) );
	Assert::same( 2, (int) $GLOBALS['cafecore_test_wc_product_reads'][7] );
} );

test( 'ProductDuplicator: a copy is a draft that carries the dish but not the shop link', function () {
	cafecore_test_reset();

	$source = cafecore_test_product(
		array(
			ProductMeta::PRICE         => 45000.0,
			ProductMeta::STOCK         => 'outofstock',
			ProductMeta::PREP_TIME     => 7,
			ProductMeta::WC_PRODUCT_ID => 77,
		),
		'publish',
		'Latte'
	);

	$GLOBALS['cafecore_test_thumbnail'][ $source ]                       = 42;
	$GLOBALS['cafecore_test_object_terms'][ $source ]['cp_menu_category'] = array( 5 );

	$copy_id = ProductDuplicator::duplicate( get_post( $source ) );

	Assert::true( $copy_id > 0 && $copy_id !== $source );

	$copy = get_post( $copy_id );

	Assert::same( 'draft', $copy->post_status, 'a copy is never published behind the owner\'s back' );
	Assert::same( 'cp_menu_item', $copy->post_type );
	Assert::same( 'Latte (copy)', $copy->post_title );

	// The dish itself is copied.
	Assert::floatEquals( 45000.0, (float) ProductMeta::get( $copy_id, ProductMeta::PRICE ) );
	Assert::same( 'outofstock', ProductMeta::get( $copy_id, ProductMeta::STOCK ) );
	Assert::same( 7, (int) ProductMeta::get( $copy_id, ProductMeta::PREP_TIME ) );
	Assert::same( 42, get_post_thumbnail_id( $copy_id ) );
	Assert::same( array( 5 ), $GLOBALS['cafecore_test_object_terms'][ $copy_id ]['cp_menu_category'] );

	// The link to the hidden shop product is not: two menu items sharing one
	// mirror overwrote each other in the shop on the next save.
	Assert::same( 0, (int) ProductMeta::get( $copy_id, ProductMeta::WC_PRODUCT_ID, 0 ) );
	Assert::same( 77, (int) ProductMeta::get( $source, ProductMeta::WC_PRODUCT_ID, 0 ), 'and the original keeps its own' );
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
