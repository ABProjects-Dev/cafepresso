<?php
/**
 * The menu ⇄ WooCommerce product bridge.
 *
 * The bridge is the one place where a cafe item becomes something a shop can sell.
 * Getting it wrong is expensive in a way a price bug is not: a wrong mirror means
 * an item that cannot be ordered at all, or two products for one cappuccino. None
 * of the rules below need WooCommerce to be loaded, which is why they are testable
 * here at all.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

use CafePresso\CafeCore\Integrations\ProductBridge;
use CafePresso\CafeCore\Menu\CategoryTaxonomy;
use CafePresso\CafeCore\Products\ProductMeta;

/**
 * @param array<string,mixed> $overrides Overrides.
 * @return array<string,mixed>
 */
function cafecore_bridge_item( array $overrides = array() ): array {
	return array_merge(
		array(
			'id'      => 42,
			'title'   => 'Flat white',
			'content' => 'Two shots, silky milk.',
			'excerpt' => 'Two shots',
			'slug'    => 'flat-white',
			'price'   => 52000.0,
			'regular' => 58000.0,
			'sale'    => 52000.0,
			'stock'   => ProductMeta::STOCK_IN,
		),
		$overrides
	);
}

test( 'ProductBridge: a hidden, published mirror keeps the shop out of the way', function () {
	$args = ProductBridge::product_args( cafecore_bridge_item() );

	Assert::same( 'product', $args['post_type'] );
	Assert::same( 'publish', $args['post_status'], 'WooCommerce refuses to sell an unpublished product' );
	Assert::same( 'Flat white', $args['post_title'] );
	Assert::same( 'flat-white-shop', $args['post_name'], 'the mirror never shadows the menu URL' );
	Assert::same( 'hidden', $args['meta_input']['_visibility'] );
	Assert::same( 42, $args['meta_input']['_cp_menu_item'] );
	Assert::same( '52000.00', $args['meta_input']['_price'] );
	Assert::same( '58000.00', $args['meta_input']['_regular_price'] );
	Assert::same( 'yes', $args['meta_input']['_virtual'], 'no shipping for a coffee' );
} );

test( 'ProductBridge: updating a mirror reuses the product instead of creating a twin', function () {
	$args = ProductBridge::product_args( cafecore_bridge_item(), 900 );

	Assert::same( 900, $args['ID'] );
	Assert::false( isset( $args['post_name'] ), 'the slug of an existing product is left alone' );
} );

test( 'ProductBridge: the image only reaches the mirror when there is one', function () {
	$without = ProductBridge::product_args( cafecore_bridge_item() );
	$with    = ProductBridge::product_args( cafecore_bridge_item( array( 'image_id' => 77 ) ) );

	Assert::false( isset( $without['meta_input']['_thumbnail_id'] ) );
	Assert::same( 77, $with['meta_input']['_thumbnail_id'] );
} );

test( 'ProductBridge: a re-sync is needed for money, name and stock — not for prose', function () {
	$current = array(
		'title' => 'Flat white',
		'price' => 52000.0,
		'stock' => ProductMeta::STOCK_IN,
	);

	Assert::false( ProductBridge::needs_sync( $current, cafecore_bridge_item() ) );
	Assert::true( ProductBridge::needs_sync( $current, cafecore_bridge_item( array( 'price' => 50000.0 ) ) ) );
	Assert::true( ProductBridge::needs_sync( $current, cafecore_bridge_item( array( 'title' => 'Flat white (new)' ) ) ) );
	Assert::true( ProductBridge::needs_sync( $current, cafecore_bridge_item( array( 'stock' => ProductMeta::STOCK_OUT ) ) ) );
	Assert::false( ProductBridge::needs_sync( $current, cafecore_bridge_item( array( 'content' => 'Rewritten.' ) ) ), 'description edits do not churn the shop' );
} );

test( 'ProductBridge: an unknown stock status falls back to in-stock', function () {
	Assert::same( ProductMeta::STOCK_IN, ProductBridge::stock( 'whatever' ) );
	Assert::same( ProductMeta::STOCK_OUT, ProductBridge::stock( ProductMeta::STOCK_OUT ) );
} );

test( 'ProductBridge: amounts are decimal strings, never floats with a binary tail', function () {
	Assert::same( '52000.00', ProductBridge::amount( 52000.0 ) );
	Assert::same( '0.10', ProductBridge::amount( 0.1 ) );
	Assert::same( '1.005', ProductBridge::amount( 1.0049, 3 ) );
	Assert::same( '0.00', ProductBridge::amount( -5.0 ), 'a negative price cannot exist' );
} );

test( 'ProductBridge: category mapping reads the stored shop term and skips the rest', function () {
	cafecore_test_reset();

	$GLOBALS['cafecore_test_term_meta'] = array(
		8 => array( CategoryTaxonomy::META_WC_CAT_ID => 15 ),
		9 => array(),
	);

	$ids = ProductBridge::wc_category_ids(
		array(
			array( 'term_id' => 8 ),
			array( 'term_id' => 8 ),
			array( 'term_id' => 9 ),
			array( 'term_id' => 0, 'wc_id' => 21 ),
			array( 'term_id' => 3, 'wc_id' => 0 ),
		)
	);

	Assert::same( array( 15, 21 ), $ids, 'duplicates and unmapped categories are dropped' );
} );

test( 'ProductBridge: the SKU is stable and findable in a stock report', function () {
	Assert::same( 'CP-42', ProductBridge::sku( 42 ) );
} );

test( 'ProductBridge: a mirror is only trusted when it points back at the same item', function () {
	cafecore_test_reset();

	$shop = cafecore_test_product( array( ProductBridge::META_MENU_ITEM => 42 ), 'publish', 'Flat white' );

	// Re-declare the post type, since the helper creates a menu item.
	$GLOBALS['cafecore_test_posts'][ $shop ]->post_type = 'product';

	Assert::true( ProductBridge::is_valid_mirror( 42, $shop ) );
	Assert::false( ProductBridge::is_valid_mirror( 43, $shop ), 'a mirror for another item is not trusted' );
	Assert::false( ProductBridge::is_valid_mirror( 42, 0 ) );
	Assert::false( ProductBridge::is_valid_mirror( 42, 999999 ), 'a missing product is not a mirror' );

	$menu_only = cafecore_test_product( array( ProductBridge::META_MENU_ITEM => 42 ) );

	Assert::false( ProductBridge::is_valid_mirror( 42, $menu_only ), 'a menu item is not a shop product' );
} );
