<?php
/**
 * Menu product ⇄ WooCommerce product mapping rules.
 *
 * The shop needs a real product to put in a cart, but a cafe owner must never
 * maintain the same cappuccino twice. So every menu product is mirrored into a
 * hidden, non-purchasable-by-browsing WooCommerce product (`_cp_wc_product_id`),
 * and this class owns the mapping rules: what the shop product should look like,
 * whether a re-sync is needed, and which category maps where.
 *
 * It never calls a WooCommerce function itself — it produces plain arrays that
 * whole-array reader `WooCommerce.php` feeds to `WC_Product`/`wp_insert_post`.
 * That keeps every rule testable in an environment without a shop.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\Integrations;

use CafePresso\CafeCore\Menu\CategoryTaxonomy;
use CafePresso\CafeCore\Products\PriceResolver;
use CafePresso\CafeCore\Products\ProductMeta;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Pure mapping between a menu product and its shop mirror.
 */
final class ProductBridge {

	/** Meta on the shop product pointing back at the menu item. */
	const META_MENU_ITEM = '_cp_menu_item_id';

	/** Prefix of the SKU generated for a mirrored product. */
	const SKU_PREFIX = 'CP-';

	/**
	 * The post array a mirrored WooCommerce product should have.
	 *
	 * The shop product is created with status `publish` because WooCommerce refuses
	 * to add an unpublished product to a cart; it is hidden from catalog and search
	 * so guests shop from the menu, not from a second, uglier menu.
	 *
	 * @param array{id:int,title:string,content?:string,excerpt?:string,slug?:string,price:float,regular?:float,sale?:float,stock:string,image_id?:int} $item Normalised menu item.
	 * @param int|null $existing_shop_id Existing shop product id, null to create.
	 * @return array<string,mixed>
	 */
	public static function product_args( array $item, ?int $existing_shop_id = null ): array {
		$price   = isset( $item['price'] ) ? (float) $item['price'] : 0.0;
		$regular = isset( $item['regular'] ) ? (float) $item['regular'] : $price;

		$args = array(
			'post_type'    => 'product',
			'post_title'   => isset( $item['title'] ) ? (string) $item['title'] : '',
			'post_content' => isset( $item['content'] ) ? (string) $item['content'] : '',
			'post_excerpt' => isset( $item['excerpt'] ) ? (string) $item['excerpt'] : '',
			'post_status'  => 'publish',
			'meta_input'   => array(
				self::META_MENU_ITEM => isset( $item['id'] ) ? (int) $item['id'] : 0,
				'_regular_price'     => self::amount( $regular ),
				// Without _sale_price WooCommerce shows the reduced price as the
				// only price: no strike-through, no "on sale" report.
				'_sale_price'        => $price < $regular ? self::amount( $price ) : '',
				'_price'             => self::amount( $price ),
				'_virtual'           => 'yes',
				'_sold_individually' => 'no',
				'_stock_status'      => self::stock( isset( $item['stock'] ) ? (string) $item['stock'] : ProductMeta::STOCK_IN ),
				'_visibility'        => 'hidden',
				'_cp_menu_item'      => isset( $item['id'] ) ? (int) $item['id'] : 0,
				'_cp_synced_price'   => self::amount( $price ),
			),
		);

		if ( isset( $item['slug'] ) && '' !== (string) $item['slug'] ) {
			$args['post_name'] = (string) $item['slug'] . '-shop';
		}

		if ( $existing_shop_id && $existing_shop_id > 0 ) {
			$args['ID'] = $existing_shop_id;
			unset( $args['post_name'] );
		}

		if ( isset( $item['image_id'] ) && (int) $item['image_id'] > 0 ) {
			$args['meta_input']['_thumbnail_id'] = (int) $item['image_id'];
		}

		return (array) apply_filters( 'cafecore/integrations/woocommerce/product_args', $args, $item );
	}

	/**
	 * Whether the shop product is out of date and needs a re-sync.
	 *
	 * Compares what the shop *shows* — the name, the price, the stock, and, when
	 * the caller supplies them, the image and the categories — not a timestamp: a
	 * changed title or price must reach the shop, while a changed description is
	 * cosmetic and does not justify a write on every product save.
	 *
	 * @param array<string,mixed> $current Current shop state: title, price, stock,
	 *                                     optionally image_id and categories.
	 * @param array<string,mixed> $item    Normalised menu item.
	 * @return bool
	 */
	public static function needs_sync( array $current, array $item ): bool {
		$title = isset( $current['title'] ) ? (string) $current['title'] : '';
		$price = isset( $current['price'] ) ? (float) $current['price'] : 0.0;
		$stock = isset( $current['stock'] ) ? (string) $current['stock'] : '';

		if ( $title !== ( isset( $item['title'] ) ? (string) $item['title'] : '' ) ) {
			return true;
		}

		if ( abs( $price - ( isset( $item['price'] ) ? (float) $item['price'] : 0.0 ) ) > 0.0001 ) {
			return true;
		}

		if ( $stock !== self::stock( isset( $item['stock'] ) ? (string) $item['stock'] : ProductMeta::STOCK_IN ) ) {
			return true;
		}

		// The optional halves: a caller that cannot see them simply does not pass
		// them, and the comparison stays the money-and-name check it always was.
		if ( array_key_exists( 'image_id', $current ) && (int) $current['image_id'] !== (int) ( isset( $item['image_id'] ) ? $item['image_id'] : 0 ) ) {
			return true;
		}

		if ( array_key_exists( 'categories', $current ) ) {
			$have = array_values( array_unique( array_map( 'intval', (array) $current['categories'] ) ) );
			$want = self::wc_category_ids( isset( $item['categories'] ) ? (array) $item['categories'] : array() );

			sort( $have );
			sort( $want );

			if ( $have !== $want ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Maps our stock vocabulary onto WooCommerce's.
	 *
	 * @param string $status One of ProductMeta::STOCK_*.
	 * @return string instock|outofstock|onbackorder
	 */
	public static function stock( string $status ): string {
		$allowed = array( ProductMeta::STOCK_IN, ProductMeta::STOCK_OUT, ProductMeta::STOCK_BACKORDER );

		return in_array( $status, $allowed, true ) ? $status : ProductMeta::STOCK_IN;
	}

	/**
	 * Shop product categories for a menu item, from its menu categories.
	 *
	 * @param array<int,array{term_id:int,wc_id?:int,name?:string}> $categories Menu terms with their mapped shop term id.
	 * @return int[] WooCommerce term ids, 0 and duplicates removed.
	 */
	public static function wc_category_ids( array $categories ): array {
		$ids = array();

		foreach ( $categories as $category ) {
			if ( ! is_array( $category ) ) {
				continue;
			}

			$wc = isset( $category['wc_id'] ) ? (int) $category['wc_id'] : 0;

			if ( $wc <= 0 && isset( $category['term_id'] ) ) {
				$wc = (int) CategoryTaxonomy::get( (int) $category['term_id'], CategoryTaxonomy::META_WC_CAT_ID, 0 );
			}

			if ( $wc > 0 ) {
				$ids[] = $wc;
			}
		}

		return array_values( array_unique( $ids ) );
	}

	/**
	 * Money as WooCommerce stores it: a plain decimal string with the shop's
	 * number of decimals, never a float with a binary tail.
	 *
	 * @param float $amount Amount.
	 * @param int   $decimals Decimals.
	 * @return string
	 */
	public static function amount( float $amount, int $decimals = 2 ): string {
		return number_format( max( 0.0, $amount ), max( 0, min( 8, $decimals ) ), '.', '' );
	}

	/**
	 * The normalised item the bridge expects, built from a menu product.
	 *
	 * @param int $post_id Menu product id.
	 * @return array<string,mixed>|null
	 */
	public static function item_from_product( int $post_id ): ?array {
		$post = get_post( $post_id );

		if ( ! $post instanceof \WP_Post ) {
			return null;
		}

		$priced = PriceResolver::base_price( $post_id );
		$meta   = ProductMeta::all( $post_id );
		$image  = (int) get_post_thumbnail_id( $post_id );

		return array(
			'id'       => $post_id,
			'title'    => (string) $post->post_title,
			'content'  => (string) $post->post_content,
			'excerpt'  => (string) $post->post_excerpt,
			'slug'     => (string) $post->post_name,
			'price'    => (float) $priced['price'],
			'regular'  => (float) $priced['regular'],
			'sale'     => (bool) $priced['on_sale'] ? (float) $priced['price'] : 0.0,
			'stock'    => (string) $meta[ ProductMeta::STOCK ],
			'image_id' => $image,
		);
	}

	/**
	 * Generated SKU so a shop owner can find the mirror in a stock report.
	 *
	 * @param int $post_id Menu product id.
	 * @return string
	 */
	public static function sku( int $post_id ): string {
		return self::SKU_PREFIX . $post_id;
	}

	/**
	 * Whether a cart line's WooCommerce product id is trustworthy for a menu
	 * product: the stored mirror must exist and point back at the same item.
	 *
	 * @param int $post_id Menu product id.
	 * @param int $shop_id Candidate shop product id.
	 * @return bool
	 */
	public static function is_valid_mirror( int $post_id, int $shop_id ): bool {
		if ( $post_id <= 0 || $shop_id <= 0 ) {
			return false;
		}

		$product = get_post( $shop_id );

		if ( ! $product instanceof \WP_Post || 'product' !== $product->post_type ) {
			return false;
		}

		return (int) get_post_meta( $shop_id, self::META_MENU_ITEM, true ) === $post_id;
	}
}
