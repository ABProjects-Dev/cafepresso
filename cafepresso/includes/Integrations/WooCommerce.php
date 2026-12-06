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

use CafePresso\CafeCore\Core\Capabilities;
use CafePresso\CafeCore\Core\Requirements;
use CafePresso\CafeCore\Core\Settings;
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

		add_filter( 'woocommerce_data_stores', array( $this, 'allow_menu_product_type' ) );
		add_filter( 'product_type_selector', array( $this, 'hide_product_type' ) );

		add_filter( 'woocommerce_add_to_cart_validation', array( $this, 'validate_add' ), 10, 3 );
		add_filter( 'woocommerce_add_cart_item_data', array( $this, 'add_cart_item_data' ), 10, 2 );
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

		$args  = ProductBridge::product_args( $item, $shop_id > 0 ? $shop_id : null );
		$saved = wp_insert_post( $args, true );

		if ( is_wp_error( $saved ) || ! is_int( $saved ) || $saved <= 0 ) {
			return;
		}

		update_post_meta( $saved, '_sku', ProductBridge::sku( $post_id ) );
		update_post_meta( $post_id, ProductMeta::WC_PRODUCT_ID, (int) $saved );

		$categories = ProductBridge::wc_category_ids( $this->menu_categories( $post_id ) );

		if ( $categories && function_exists( 'wp_set_object_terms' ) ) {
			wp_set_object_terms( $saved, $categories, 'product_cat' );
		}

		do_action( 'cafecore/integrations/woocommerce/synced', $post_id, (int) $saved );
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

	/**
	 * Mirrored products are simple products; the "cafe item" type would otherwise
	 * appear in the shop's own product-type dropdown and confuse the owner.
	 *
	 * @param array<string,string> $types Product types.
	 * @return array<string,string>
	 */
	public function hide_product_type( array $types ): array {
		return $types;
	}

	/**
	 * No-op kept for symmetry: the mirror uses the plain `product` post type, so
	 * WooCommerce's own data stores apply unchanged. Documented rather than removed
	 * because a child plugin may filter here.
	 *
	 * @param array<string,string> $stores Data stores.
	 * @return array<string,string>
	 */
	public function allow_menu_product_type( array $stores ): array {
		return $stores;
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
	 * @param array<string,mixed> $data       Cart item data.
	 * @param int                 $product_id Shop product id.
	 * @return array<string,mixed>
	 */
	public function add_cart_item_data( $data, $product_id ) {
		$data    = is_array( $data ) ? $data : array();
		$menu_id = $this->menu_id_for_shop_product( (int) $product_id );

		if ( 0 === $menu_id ) {
			return $data;
		}

		$line = \CafePresso\CafeCore\Orders\CartLine::resolve(
			$menu_id,
			$this->posted_options(),
			1,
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
		$data['unique_key']         = md5( (string) $menu_id . '|' . implode( ',', $option_ids ) . '|' . $data['cafecore_service'] );

		return $data;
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
	 * @param object|null $cart WooCommerce cart.
	 * @return void
	 */
	public function apply_delivery_fee( $cart = null ): void {
		if ( ! is_object( $cart ) || ! method_exists( $cart, 'add_fee' ) ) {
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
	 * @param int $order_id Order id.
	 * @return void
	 */
	public function write_order_meta( $order_id ): void {
		$order_id = (int) $order_id;

		if ( $order_id <= 0 ) {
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
	 *
	 * @param int $order_id Order id.
	 * @return void
	 */
	public function after_checkout( $order_id ): void {
		$order_id = (int) $order_id;

		if ( $order_id <= 0 ) {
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
		$raw = isset( $_REQUEST['cafecore_options'] ) ? $_REQUEST['cafecore_options'] : array(); // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized by CartLine::option_ids().

		return \CafePresso\CafeCore\Orders\CartLine::option_ids( $raw );
	}

	/**
	 * Service type from the request or the cafe cart.
	 *
	 * @return string
	 */
	private function requested_service(): string {
		$raw = isset( $_REQUEST['cafecore_service'] ) ? $_REQUEST['cafecore_service'] : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- sanitized by ServiceType::sanitize().

		return '' === (string) $raw ? Cart::service() : ServiceType::sanitize( Sanitizer::key( $raw ) );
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
		$raw = isset( $_REQUEST[ $key ] ) ? $_REQUEST[ $key ] : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- validated by CheckoutRequest.

		return is_scalar( $raw ) ? (string) $raw : '';
	}
}
