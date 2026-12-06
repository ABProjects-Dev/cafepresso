<?php
/**
 * WooCommerce adapter.
 *
 * Everything that needs a live shop class lives in this file and every entry
 * point is guarded, so the plugin runs (and its tests pass) without WooCommerce.
 * The rules — prices, service types, statuses, what an invoice looks like — are in
 * Orders\* and Integrations\ProductBridge; this class only moves arrays into
 * WooCommerce and back.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\Integrations;

use CafePresso\CafeCore\Helpers\Input;
use CafePresso\CafeCore\Helpers\Sanitizer;
use CafePresso\CafeCore\Orders\Cart;
use CafePresso\CafeCore\Orders\CheckoutRequest;
use CafePresso\CafeCore\Orders\OrderStatus;
use CafePresso\CafeCore\Orders\OrderSummary;
use CafePresso\CafeCore\Orders\ServiceType;
use CafePresso\CafeCore\Products\ProductMeta;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Bridges menu products and CafePresso carts into WooCommerce.
 */
final class WooCommerce {

	/** Order meta: service type. */
	const META_SERVICE = '_cp_service_type';

	/** Order meta: where the order goes. */
	const META_DESTINATION = '_cp_destination';

	/** Order meta: table number, when dining in. */
	const META_TABLE = '_cp_table';

	/** Order meta: guest note. */
	const META_NOTE = '_cp_note';

	/** Cart item key prefix, so our lines are recognisable in the session. */
	const CART_PREFIX = 'cafecore_';

	/**
	 * Registers the shop hooks. Called only when WooCommerce is active.
	 *
	 * @return void
	 */
	public function register(): void {
		( new OrderStatus() )->register();

		add_filter( 'woocommerce_add_to_cart_validation', array( $this, 'validate_add' ), 10, 3 );
		add_filter( 'woocommerce_add_cart_item_data', array( $this, 'add_cart_item_data' ), 10, 4 );
		add_action( 'woocommerce_before_calculate_totals', array( $this, 'apply_line_prices' ), 20, 1 );
		add_filter( 'woocommerce_get_item_data', array( $this, 'display_item_data' ), 10, 2 );
		add_action( 'woocommerce_checkout_create_order_line_item', array( $this, 'write_line_item' ), 10, 3 );

		add_action( 'woocommerce_cart_calculate_fees', array( $this, 'apply_delivery_fee' ) );
		add_action( 'woocommerce_checkout_update_order_meta', array( $this, 'write_order_meta' ) );
		add_action( 'woocommerce_checkout_order_processed', array( $this, 'after_checkout' ), 10, 1 );

		add_action( 'save_post_' . \CafePresso\CafeCore\Products\ProductPostType::POST_TYPE, array( $this, 'sync_product' ), 20, 1 );
		add_filter( 'cafecore/cart/checkout', array( $this, 'guard_checkout' ) );
	}

	/* ---------------------------------------------------------------------
	 * Product mirror
	 * ------------------------------------------------------------------ */

	/**
	 * Keeps the hidden shop product in step with the menu item.
	 *
	 * @param int $post_id Menu product id.
	 * @return void
	 */
	public function sync_product( int $post_id ): void {
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}

		if ( 'publish' !== get_post_status( $post_id ) ) {
			return;
		}

		$item = ProductBridge::item_from_product( $post_id );

		if ( null === $item ) {
			return;
		}

		$shop_id = (int) ProductMeta::get( $post_id, ProductMeta::WC_PRODUCT_ID, 0 );

		if ( $shop_id > 0 && ! ProductBridge::is_valid_mirror( $post_id, $shop_id ) ) {
			// A valid, standalone WooCommerce product is an explicit source link,
			// not a stale mirror id. Leave it untouched; the menu reads it live.
			if ( null !== ProductMeta::woocommerce_product_by_id( $shop_id ) ) {
				return;
			}

			$shop_id = 0;
		}

		$menu_categories = $this->menu_categories( $post_id );

		// Saving a menu item fires this on every edit. When nothing the shop
		// shows has changed, skip the write: no post revision, no term churn, no
		// "product updated" email from the shop.
		if ( $shop_id > 0 ) {
			$current = $this->mirror_state( $shop_id );

			if ( null !== $current && ! ProductBridge::needs_sync( $current, array_merge( $item, array( 'categories' => $menu_categories ) ) ) ) {
				return;
			}
		}

		$args  = ProductBridge::product_args( $item, $shop_id > 0 ? $shop_id : null );
		$saved = wp_insert_post( $args, true );

		if ( is_wp_error( $saved ) || ! is_int( $saved ) || $saved <= 0 ) {
			return;
		}

		update_post_meta( $saved, '_sku', ProductBridge::sku( $post_id ) );
		update_post_meta( $post_id, ProductMeta::WC_PRODUCT_ID, (int) $saved );

		// The mirror exists now, and points back at this item: anything read
		// about that product earlier in this request is out of date.
		ProductMeta::flush_shop_cache();

		$categories = ProductBridge::wc_category_ids( $menu_categories );

		if ( $categories && function_exists( 'wp_set_object_terms' ) ) {
			wp_set_object_terms( $saved, $categories, 'product_cat' );
		}

		do_action( 'cafecore/integrations/woocommerce/synced', $post_id, (int) $saved );
	}

	/**
	 * What the mirror currently says, in the shape needs_sync() compares.
	 *
	 * @param int $shop_id Mirror product id.
	 * @return array<string,mixed>|null Null when the mirror is unreadable, which
	 *                                  means "write it again".
	 */
	private function mirror_state( int $shop_id ): ?array {
		$post = get_post( $shop_id );

		if ( ! $post instanceof \WP_Post ) {
			return null;
		}

		$terms      = get_the_terms( $shop_id, 'product_cat' );
		$categories = array();

		foreach ( is_array( $terms ) ? $terms : array() as $term ) {
			if ( isset( $term->term_id ) ) {
				$categories[] = (int) $term->term_id;
			}
		}

		return array(
			'title'      => (string) $post->post_title,
			'price'      => (float) get_post_meta( $shop_id, '_price', true ),
			'stock'      => (string) get_post_meta( $shop_id, '_stock_status', true ),
			'image_id'   => (int) get_post_thumbnail_id( $shop_id ),
			'categories' => $categories,
		);
	}

	/**
	 * Menu categories of a product, with the mapped shop term id.
	 *
	 * @param int $post_id Menu product id.
	 * @return array<int,array{term_id:int,name:string,wc_id:int}>
	 */
	private function menu_categories( int $post_id ): array {
		$terms = get_the_terms( $post_id, \CafePresso\CafeCore\Menu\CategoryTaxonomy::TAXONOMY );
		$out   = array();

		foreach ( is_array( $terms ) ? $terms : array() as $term ) {
			if ( ! isset( $term->term_id ) ) {
				continue;
			}

			$out[] = array(
				'term_id' => (int) $term->term_id,
				'name'    => isset( $term->name ) ? (string) $term->name : '',
				'wc_id'   => (int) \CafePresso\CafeCore\Menu\CategoryTaxonomy::get( (int) $term->term_id, \CafePresso\CafeCore\Menu\CategoryTaxonomy::META_WC_CAT_ID, 0 ),
			);
		}

		return $out;
	}

	/* ---------------------------------------------------------------------
	 * Cart
	 * ------------------------------------------------------------------ */

	/**
	 * Re-prices a line on the server before WooCommerce accepts it.
	 *
	 * The posted price is never read. A tampered cart, a stale sale price or an
	 * option that was retired in the meantime all fail here instead of at the till.
	 *
	 * @param bool $passed   Current validation state.
	 * @param int  $product_id Shop product id.
	 * @param int  $quantity Quantity.
	 * @return bool
	 */
	public function validate_add( $passed, $product_id, $quantity ): bool {
		$menu_id = $this->menu_id_for_shop_product( (int) $product_id );

		if ( 0 === $menu_id ) {
			return (bool) $passed;
		}

		$line = \CafePresso\CafeCore\Orders\CartLine::resolve(
			$menu_id,
			$this->posted_options(),
			(int) $quantity,
			Cart::service()
		);

		if ( empty( $line['ok'] ) ) {
			if ( function_exists( 'wc_add_notice' ) ) {
				wc_add_notice( (string) $line['message'], 'error' );
			}

			return false;
		}

		return (bool) $passed;
	}

	/**
	 * Stores the option ids with the cart item, not the price.
	 *
	 * The unit price is stored with the line and re-applied in
	 * `apply_line_prices()`: the mirror product carries the *base* price, and an
	 * option that costs extra has to reach the cart total, not just the label.
	 *
	 * @param array<string,mixed> $data         Cart item data.
	 * @param int                 $product_id   Shop product id.
	 * @param int                 $variation_id Variation id, 0 for a simple product.
	 * @param int                 $quantity     Quantity the guest asked for.
	 * @return array<string,mixed>
	 */
	public function add_cart_item_data( $data, $product_id, $variation_id = 0, $quantity = 1 ) {
		$data    = is_array( $data ) ? $data : array();
		$menu_id = $this->menu_id_for_shop_product( (int) $product_id );

		if ( 0 === $menu_id ) {
			return $data;
		}

		// The real quantity, because a tiered price ("three or more: cheaper")
		// changes the unit price and the cart must charge what the line is worth.
		$line = \CafePresso\CafeCore\Orders\CartLine::resolve(
			$menu_id,
			$this->posted_options(),
			max( 1, (int) $quantity ),
			Cart::service()
		);

		if ( empty( $line['ok'] ) ) {
			return $data;
		}

		$option_ids = array();

		foreach ( (array) $line['selections'] as $selection ) {
			if ( isset( $selection['option_id'] ) ) {
				$option_ids[] = (string) $selection['option_id'];
			}
		}

		$data['cafecore_menu_item'] = $menu_id;
		$data['cafecore_options']   = $option_ids;
		$data['cafecore_labels']    = array_map(
			static function ( $selection ) {
				return isset( $selection['label'] ) ? (string) $selection['label'] : '';
			},
			(array) $line['selections']
		);
		$data['cafecore_service']   = Cart::service();
		$data['cafecore_unit_price'] = (float) $line['unit'];
		$data['unique_key']         = md5( (string) $menu_id . '|' . implode( ',', $option_ids ) . '|' . $data['cafecore_service'] );

		return $data;
	}

	/**
	 * Prices our cart lines from what the server resolved, not from the mirror.
	 *
	 * WooCommerce multiplies the product's own price by the quantity; the price
	 * stored with the line is the server's answer for this product *with these
	 * options*, so that is what the line is worth.
	 *
	 * @param object|null $cart WooCommerce cart.
	 * @return void
	 */
	public function apply_line_prices( $cart = null ): void {
		if ( ! is_object( $cart ) || ! method_exists( $cart, 'get_cart' ) ) {
			return;
		}

		foreach ( (array) $cart->get_cart() as $item ) {
			if ( ! is_array( $item ) || empty( $item['cafecore_menu_item'] ) || ! isset( $item['cafecore_unit_price'] ) ) {
				continue;
			}

			$product = isset( $item['data'] ) ? $item['data'] : null;

			if ( is_object( $product ) && method_exists( $product, 'set_price' ) ) {
				$product->set_price( (float) $item['cafecore_unit_price'] );
			}
		}
	}

	/**
	 * Label => value rows under the item in the cart and at checkout.
	 *
	 * @param array<int,array<string,mixed>> $item_data Existing rows.
	 * @param array<string,mixed>            $cart_item Cart item.
	 * @return array<int,array<string,mixed>>
	 */
	public function display_item_data( $item_data, $cart_item ) {
		$item_data = is_array( $item_data ) ? $item_data : array();

		if ( empty( $cart_item['cafecore_labels'] ) || ! is_array( $cart_item['cafecore_labels'] ) ) {
			return $item_data;
		}

		foreach ( $cart_item['cafecore_labels'] as $label ) {
			$label = trim( (string) $label );

			if ( '' === $label ) {
				continue;
			}

			$item_data[] = array(
				'key'   => __( 'Option', 'cafepresso' ),
				'value' => $label,
			);
		}

		return $item_data;
	}

	/**
	 * Copies the options onto the order line, so the kitchen ticket and the
	 * invoice print them long after the cart session is gone.
	 *
	 * @param object              $item        WC_Order_Item_Product.
	 * @param string              $cart_item_key Cart item key.
	 * @param array<string,mixed> $values      Cart item values.
	 * @return void
	 */
	public function write_line_item( $item, $cart_item_key, $values ): void {
		if ( ! is_object( $item ) ) {
			return;
		}

		if ( empty( $values['cafecore_menu_item'] ) ) {
			return;
		}

		if ( method_exists( $item, 'add_meta_data' ) ) {
			$item->add_meta_data( '_cp_menu_item_id', (int) $values['cafecore_menu_item'], true );

			if ( ! empty( $values['cafecore_options'] ) ) {
				$item->add_meta_data( '_cp_option_ids', implode( ',', array_map( 'strval', (array) $values['cafecore_options'] ) ), true );
			}

			// The readable form the order screen and the invoice print. Written
			// here as well as by PlaceOrder so both routes into an order agree.
			if ( ! empty( $values['cafecore_labels'] ) ) {
				$item->add_meta_data( '_cp_options', implode( ', ', array_map( 'strval', (array) $values['cafecore_labels'] ) ), true );
			}

			if ( ! empty( $values['cafecore_service'] ) ) {
				$item->add_meta_data( self::META_SERVICE, (string) $values['cafecore_service'], true );
			}
		}

		$name = method_exists( $item, 'get_name' ) ? (string) $item->get_name() : '';
		$labels = ! empty( $values['cafecore_labels'] ) ? (array) $values['cafecore_labels'] : array();

		if ( '' !== $name && $labels && method_exists( $item, 'set_name' ) ) {
			$item->set_name( OrderSummary::line_name( $name, $labels ) );
		}
	}

	/**
	 * Adds the delivery fee as a cart fee instead of a fake product, so the
	 * receipt stays honest about what the guest bought.
	 *
	 * Only a cart that holds CafePresso lines is touched: the shop may sell its
	 * own things through the same cart, and those orders must not grow a "Delivery
	 * fee" the owner never set for them.
	 *
	 * @param object|null $cart WooCommerce cart.
	 * @return void
	 */
	public function apply_delivery_fee( $cart = null ): void {
		if ( ! is_object( $cart ) || ! method_exists( $cart, 'add_fee' ) ) {
			return;
		}

		if ( ! $this->cart_has_cafe_lines( $cart ) ) {
			return;
		}

		$service = $this->requested_service();
		$fee     = ServiceType::fee( $service );

		if ( $fee <= 0 ) {
			return;
		}

		$cart->add_fee( sprintf( /* translators: %s: service label. */ __( '%s fee', 'cafepresso' ), ServiceType::label( $service ) ), $fee, false );
	}

	/**
	 * Whether a shop cart holds at least one CafePresso line.
	 *
	 * @param object $cart WooCommerce cart.
	 * @return bool
	 */
	private function cart_has_cafe_lines( $cart ): bool {
		if ( ! method_exists( $cart, 'get_cart' ) ) {
			return false;
		}

		foreach ( (array) $cart->get_cart() as $item ) {
			if ( is_array( $item ) && ! empty( $item['cafecore_menu_item'] ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether an order holds at least one CafePresso line.
	 *
	 * @param int $order_id Order id.
	 * @return bool
	 */
	private function order_has_cafe_lines( int $order_id ): bool {
		if ( ! function_exists( 'wc_get_order' ) ) {
			return false;
		}

		$order = wc_get_order( $order_id );

		if ( ! is_object( $order ) || ! method_exists( $order, 'get_items' ) ) {
			return false;
		}

		foreach ( (array) $order->get_items() as $item ) {
			if ( is_object( $item ) && method_exists( $item, 'get_meta' ) && (int) $item->get_meta( '_cp_menu_item_id', true ) > 0 ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Fails the checkout when our rules are not met, with a shop notice rather
	 * than a PHP error the guest cannot act on.
	 *
	 * @param array<string,mixed> $checkout CafePresso checkout state.
	 * @return array<string,mixed>
	 */
	public function guard_checkout( $checkout ) {
		$checkout = is_array( $checkout ) ? $checkout : array();

		if ( empty( $checkout['ok'] ) && function_exists( 'wc_add_notice' ) ) {
			wc_add_notice( (string) ( isset( $checkout['message'] ) ? $checkout['message'] : '' ), 'error' );
		}

		return $checkout;
	}

	/* ---------------------------------------------------------------------
	 * Order
	 * ------------------------------------------------------------------ */

	/**
	 * Writes our order-level fields.
	 *
	 * Shop orders that hold none of our lines are left exactly as WooCommerce
	 * made them: the plugin's meta on someone else's order would be read back by
	 * the order screen as if the cafe had taken it.
	 *
	 * @param int $order_id Order id.
	 * @return void
	 */
	public function write_order_meta( $order_id ): void {
		$order_id = (int) $order_id;

		if ( $order_id <= 0 || ! $this->order_has_cafe_lines( $order_id ) ) {
			return;
		}

		$service = $this->requested_service();
		$fields  = $this->posted_customer();

		update_post_meta( $order_id, self::META_SERVICE, $service );
		update_post_meta( $order_id, self::META_DESTINATION, CheckoutRequest::destination( $fields, $service ) );

		if ( '' !== $fields['note'] ) {
			update_post_meta( $order_id, self::META_NOTE, $fields['note'] );
		}

		if ( '' !== $fields['table'] ) {
			update_post_meta( $order_id, self::META_TABLE, $fields['table'] );
		}
	}

	/**
	 * Sets the cafe status after checkout and empties the CafePresso cart.
	 *
	 * WooCommerce creates the order as `pending`/`processing` depending on payment;
	 * we move it into the cafe flow so the kitchen screen sees it immediately.
	 * Orders without a CafePresso line are the shop's own and are not touched:
	 * they keep their status, and the guest's cafe cart is not emptied by them.
	 *
	 * @param int $order_id Order id.
	 * @return void
	 */
	public function after_checkout( $order_id ): void {
		$order_id = (int) $order_id;

		if ( $order_id <= 0 || ! $this->order_has_cafe_lines( $order_id ) ) {
			return;
		}

		Cart::clear();

		if ( ! function_exists( 'wc_get_order' ) ) {
			return;
		}

		$order = wc_get_order( $order_id );

		if ( is_object( $order ) && method_exists( $order, 'update_status' ) ) {
			$order->update_status( 'cp-received', __( 'Order received by the cafe.', 'cafepresso' ) );
		}

		/**
		 * Fires once a CafePresso order exists in WooCommerce.
		 *
		 * @param int    $order_id Order id.
		 * @param string $service  Service type.
		 */
		do_action( 'cafecore/order/created', $order_id, $this->requested_service() );
	}

	/* ---------------------------------------------------------------------
	 * Helpers
	 * ------------------------------------------------------------------ */

	/**
	 * Menu item id behind a shop product.
	 *
	 * @param int $shop_id Shop product id.
	 * @return int 0 when the product is not one of ours.
	 */
	public function menu_id_for_shop_product( int $shop_id ): int {
		$menu_id = (int) get_post_meta( $shop_id, ProductBridge::META_MENU_ITEM, true );

		return ProductBridge::is_valid_mirror( $menu_id, $shop_id ) ? $menu_id : 0;
	}

	/**
	 * Option ids from the request, whatever the theme posted.
	 *
	 * @return string[]
	 */
	private function posted_options(): array {
		return \CafePresso\CafeCore\Orders\CartLine::option_ids( Input::request_array( 'cafecore_options' ) );
	}

	/**
	 * Service type from the request or the cafe cart.
	 *
	 * @return string
	 */
	private function requested_service(): string {
		$raw = Input::request_raw( 'cafecore_service' );

		return '' === $raw ? Cart::service() : ServiceType::sanitize( Sanitizer::key( $raw ) );
	}

	/**
	 * Customer fields from the request, validated.
	 *
	 * @return array<string,string>
	 */
	private function posted_customer(): array {
		$input = array(
			'name'    => Sanitizer::text( $this->request_value( 'billing_first_name' ) . ' ' . $this->request_value( 'billing_last_name' ) ),
			'phone'   => $this->request_value( 'billing_phone' ),
			'email'   => $this->request_value( 'billing_email' ),
			'address' => $this->request_value( 'cafecore_address' ),
			'note'    => $this->request_value( 'order_comments' ),
			'table'   => $this->request_value( 'cafecore_table' ),
		);

		$result = CheckoutRequest::validate( $input, $this->requested_service() );

		return (array) $result['data'];
	}

	/**
	 * @param string $key Request key.
	 * @return string
	 */
	private function request_value( string $key ): string {
		return Input::request_raw( $key );
	}
}
