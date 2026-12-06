<?php
/**
 * Places an order.
 *
 * The guest posts one form; this handler is the only writer. It:
 *   1. checks the nonce (and a per-IP throttle, because the endpoint is public),
 *   2. reloads the cart and re-prices every line on the server,
 *   3. validates the customer fields and the service type rules,
 *   4. hands the validated data to WooCommerce to create the order,
 *   5. empties the cart and sends the guest to the order receipt.
 *
 * The browser never sends a price, so there is nothing to tamper with. When
 * WooCommerce is missing the handler refuses instead of creating a half order.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\Orders;

use CafePresso\CafeCore\Core\Requirements;
use CafePresso\CafeCore\Helpers\Input;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Public order endpoint.
 */
final class PlaceOrder {

	const ACTION = 'cafecore_place_order';

	const NONCE = 'cafecore_place_order';

	/** Orders accepted from one client per window. */
	const THROTTLE_LIMIT = 6;

	/** Throttle window, in seconds. */
	const THROTTLE_WINDOW = 600;

	/**
	 * @return void
	 */
	public function register(): void {
		// The handler verifies its own nonce and throttles; both actions are needed
		// because a guest is not logged in.
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle' ) ); // phpcs:ignore audit verified in handle().
		add_action( 'admin_post_nopriv_' . self::ACTION, array( $this, 'handle' ) ); // phpcs:ignore audit verified in handle().
	}

	/**
	 * Handles the submission.
	 *
	 * @return void
	 */
	public function handle(): void {
		check_admin_referer( self::NONCE );

		$back = $this->checkout_url();

		if ( ! $this->throttle_ok() ) {
			$this->fail( $back, __( 'Too many orders from this device. Please wait a few minutes.', 'cafepresso' ) );
			return;
		}

		$service = Cart::set_service( Input::post_key( 'cafecore_service', ServiceType::DINE_IN ) );

		$checkout = Cart::checkout();

		if ( empty( $checkout['ok'] ) ) {
			$this->fail( $back, (string) $checkout['message'] );
			return;
		}

		$request = CheckoutRequest::validate(
			array(
				'name'    => Input::post_string( 'cafecore_name' ),
				'phone'   => Input::post_string( 'cafecore_phone' ),
				'email'   => Input::post_string( 'cafecore_email' ),
				'address' => Input::post_string( 'cafecore_address' ),
				'note'    => Input::post_textarea( 'cafecore_note' ),
				'table'   => Input::post_string( 'cafecore_table' ),
			),
			$service
		);

		if ( empty( $request['ok'] ) ) {
			$this->fail( $back, (string) $request['message'] );
			return;
		}

		$order_id = $this->create_order( (array) $checkout['lines'], (array) $checkout['totals'], (array) $request['data'], $service );

		if ( is_string( $order_id ) ) {
			$this->fail( $back, $order_id );
			return;
		}

		Cart::clear();
		$this->note_throttle();

		wp_safe_redirect( $this->receipt_url( $order_id ) );

		if ( defined( 'CAFECORE_TESTS' ) && CAFECORE_TESTS ) {
			throw new \CafePresso\CafeCore\Core\RedirectSignal( $this->receipt_url( $order_id ) );
		}

		exit;
	}

	/**
	 * Creates the WooCommerce order from already-priced lines.
	 *
	 * @param array<int,array<string,mixed>> $lines   Priced lines.
	 * @param array<string,mixed>            $totals  Totals.
	 * @param array<string,string>           $customer Validated customer data.
	 * @param string                         $service Service type.
	 * @return int|string Order id, or a translated error message.
	 */
	private function create_order( array $lines, array $totals, array $customer, string $service ) {
		if ( ! Requirements::has_woocommerce() || ! function_exists( 'wc_create_order' ) ) {
			return __( 'Checkout is not available right now. Please order at the counter.', 'cafepresso' );
		}

		$order = wc_create_order(
			array(
				'created_via' => 'cafecore',
				'status'      => 'pending',
			)
		);

		if ( is_wp_error( $order ) || ! is_object( $order ) || ! method_exists( $order, 'add_product' ) ) {
			return __( 'The order could not be created. Please try again, or call us.', 'cafepresso' );
		}

		foreach ( $lines as $line ) {
			if ( empty( $line['ok'] ) ) {
				continue;
			}

			$shop_id = (int) get_post_meta( (int) $line['product_id'], \CafePresso\CafeCore\Products\ProductMeta::WC_PRODUCT_ID, true );
			$shop    = $shop_id > 0 && function_exists( 'wc_get_product' ) ? wc_get_product( $shop_id ) : null;

			if ( null === $shop ) {
				return __( 'One of your items is no longer available. Please rebuild your order.', 'cafepresso' );
			}

			$labels = array();

			foreach ( (array) $line['selections'] as $selection ) {
				if ( isset( $selection['label'] ) ) {
					$labels[] = (string) $selection['label'];
				}
			}

			$item_id = $order->add_product( $shop, (int) $line['quantity'] );

			if ( $item_id && method_exists( $order, 'get_item' ) ) {
				$item = $order->get_item( $item_id );

				if ( is_object( $item ) ) {
					if ( method_exists( $item, 'set_name' ) ) {
						$item->set_name( OrderSummary::line_name( (string) $line['product'], $labels ) );
					}

					if ( method_exists( $item, 'set_subtotal' ) ) {
						$item->set_subtotal( (float) $line['total'] );
						$item->set_total( (float) $line['total'] );
					}

					if ( method_exists( $item, 'add_meta_data' ) ) {
						$item->add_meta_data( '_cp_menu_item_id', (int) $line['product_id'], true );
						$item->add_meta_data( self::meta_service(), $service, true );

						if ( $labels ) {
							$item->add_meta_data( '_cp_options', implode( ', ', $labels ), true );
						}
					}

					if ( method_exists( $item, 'save' ) ) {
						$item->save();
					}
				}
			}
		}

		$fee_amount = (float) ( isset( $totals['fee'] ) ? $totals['fee'] : 0.0 );

		if ( $fee_amount > 0 && class_exists( '\\WC_Order_Item_Fee' ) && method_exists( $order, 'add_fee' ) ) {
			$order->add_fee( $this->fee_item( $service, $fee_amount ) );
		}

		$this->fill_address( $order, $customer, $service );

		if ( method_exists( $order, 'add_meta_data' ) ) {
			$order->add_meta_data( \CafePresso\CafeCore\Integrations\WooCommerce::META_SERVICE, $service, true );
			$order->add_meta_data( \CafePresso\CafeCore\Integrations\WooCommerce::META_DESTINATION, CheckoutRequest::destination( $customer, $service ), true );

			if ( '' !== (string) $customer['note'] ) {
				$order->add_meta_data( \CafePresso\CafeCore\Integrations\WooCommerce::META_NOTE, (string) $customer['note'], true );
			}

			if ( '' !== (string) $customer['table'] ) {
				$order->add_meta_data( \CafePresso\CafeCore\Integrations\WooCommerce::META_TABLE, (string) $customer['table'], true );
			}
		}

		if ( method_exists( $order, 'calculate_totals' ) ) {
			$order->calculate_totals();
		}

		$order->update_status( 'cp-received', __( 'Order received by the cafe.', 'cafepresso' ) );

		$order_id = (int) $order->get_id();

		/**
		 * Fires after a guest order is created.
		 *
		 * @param int    $order_id Order id.
		 * @param string $service  Service type.
		 */
		do_action( 'cafecore/order/created', $order_id, $service );

		return $order_id;
	}

	/**
	 * Delivery fee as a real order line, so receipts and reports agree.
	 *
	 * @param string $service Service type.
	 * @param float  $amount  Fee.
	 * @return object
	 */
	private function fee_item( string $service, float $amount ) {
		$fee = new \WC_Order_Item_Fee();

		$fee->set_name( sprintf( /* translators: %s: service label. */ __( '%s fee', 'cafepresso' ), ServiceType::label( $service ) ) );
		$fee->set_amount( $amount );
		$fee->set_total( $amount );

		return $fee;
	}

	/**
	 * Billing details, so WooCommerce emails and the invoice footer are complete.
	 *
	 * @param object              $order    Order.
	 * @param array<string,string> $customer Customer data.
	 * @param string              $service  Service type.
	 * @return void
	 */
	private function fill_address( $order, array $customer, string $service ): void {
		if ( ! is_object( $order ) || ! method_exists( $order, 'set_address' ) ) {
			return;
		}

		$address = array(
			'first_name' => (string) $customer['name'],
			'last_name'  => '',
			'phone'      => (string) $customer['phone'],
			'email'      => (string) $customer['email'],
			'address_1'  => ServiceType::DELIVERY === $service ? (string) $customer['address'] : '',
			'country'    => '',
		);

		$order->set_address( $address, 'billing' );

		if ( ServiceType::DELIVERY === $service ) {
			$order->set_address( $address, 'shipping' );
		}
	}

	/**
	 * URL of the checkout screen the guest came from.
	 *
	 * @return string
	 */
	private function checkout_url(): string {
		$referer = wp_get_referer();

		return is_string( $referer ) && '' !== $referer ? $referer : home_url( '/' );
	}

	/**
	 * Receipt page for a finished order.
	 *
	 * @param int $order_id Order id.
	 * @return string
	 */
	private function receipt_url( int $order_id ): string {
		if ( function_exists( 'wc_get_order' ) ) {
			$order = wc_get_order( $order_id );

			if ( is_object( $order ) && method_exists( $order, 'get_checkout_order_received_url' ) ) {
				$url = $order->get_checkout_order_received_url();

				if ( is_string( $url ) && '' !== $url ) {
					return $url;
				}
			}
		}

		return add_query_arg( array( 'cafecore_order' => $order_id ), home_url( '/' ) );
	}

	/**
	 * Sends the guest back with an error flag.
	 *
	 * @param string $url     Return URL.
	 * @param string $message Message.
	 * @return void
	 */
	private function fail( string $url, string $message ): void {
		$target = add_query_arg( 'cafecore_error', urlencode( $message ), $url );

		wp_safe_redirect( $target );

		if ( defined( 'CAFECORE_TESTS' ) && CAFECORE_TESTS ) {
			throw new \CafePresso\CafeCore\Core\RedirectSignal( $target );
		}

		exit;
	}

	/**
	 * @return string
	 */
	private static function meta_service(): string {
		return \CafePresso\CafeCore\Integrations\WooCommerce::META_SERVICE;
	}

	/**
	 * Whether this client still may place an order.
	 *
	 * @return bool
	 */
	private function throttle_ok(): bool {
		$key   = $this->throttle_key();
		$count = (int) get_transient( $key );

		return $count < self::THROTTLE_LIMIT;
	}

	/**
	 * @return void
	 */
	private function note_throttle(): void {
		$key   = $this->throttle_key();
		$count = (int) get_transient( $key );

		set_transient( $key, $count + 1, self::THROTTLE_WINDOW );
	}

	/**
	 * Throttle bucket: hashed address, never the raw IP, so the transient table
	 * carries no personal data.
	 *
	 * @return string
	 */
	private function throttle_key(): string {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? (string) $_SERVER['REMOTE_ADDR'] : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- hashed immediately below.

		return 'cafecore_order_' . substr( hash( 'sha256', $ip . wp_salt( 'nonce' ) ), 0, 24 );
	}
}
