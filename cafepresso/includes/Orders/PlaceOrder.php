<?php
/**
 * Places an order.
 *
 * The guest posts one form; this handler is the only writer. It:
 *   1. checks the nonce (and a per-client throttle, because the endpoint is public),
 *   2. reloads the cart and re-prices every line on the server,
 *   3. validates the customer fields and the service type rules,
 *   4. hands the validated data to WooCommerce to create the order,
 *   5. empties the cart and sends the guest to the order receipt.
 *
 * Nothing is written until everything has been checked, and a failure halfway
 * through creating the order takes the half-made order with it: an empty
 * `pending` order in the shop is a real order to WooCommerce — it has a number,
 * it shows in the orders list, and it can be paid for.
 *
 * The browser never sends a price, so there is nothing to tamper with. When
 * WooCommerce is missing the handler refuses instead of creating a half order.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\Orders;

use CafePresso\CafeCore\Core\Diagnostics;
use CafePresso\CafeCore\Core\Requirements;
use CafePresso\CafeCore\Helpers\Input;
use CafePresso\CafeCore\Helpers\Throttle;
use CafePresso\CafeCore\Products\ProductMeta;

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

		// Resolve every shop product *before* an order exists. A product deleted
		// between the cart being filled and the guest pressing "order" must not
		// leave a pending order behind with none of its lines in it.
		$shop_products = array();

		foreach ( $lines as $index => $line ) {
			if ( empty( $line['ok'] ) ) {
				continue;
			}

			$shop_id = (int) get_post_meta( (int) $line['product_id'], ProductMeta::WC_PRODUCT_ID, true );
			$shop    = $shop_id > 0 ? $this->shop_product( $shop_id ) : null;

			if ( null === $shop ) {
				return __( 'One of your items is no longer available. Please rebuild your order.', 'cafepresso' );
			}

			$shop_products[ $index ] = $shop;
		}

		$order = null;

		try {
			$order = wc_create_order(
				array(
					'created_via' => 'cafecore',
					'status'      => 'pending',
				)
			);

			if ( is_wp_error( $order ) || ! is_object( $order ) || ! method_exists( $order, 'add_product' ) ) {
				return __( 'The order could not be created. Please try again, or call us.', 'cafepresso' );
			}

			foreach ( $lines as $index => $line ) {
				if ( empty( $line['ok'] ) ) {
					continue;
				}

				$labels     = array();
				$option_ids = array();

				foreach ( (array) $line['selections'] as $selection ) {
					if ( isset( $selection['label'] ) ) {
						$labels[] = (string) $selection['label'];
					}

					if ( isset( $selection['option_id'] ) ) {
						$option_ids[] = (string) $selection['option_id'];
					}
				}

				$item_id = $order->add_product( $shop_products[ $index ], (int) $line['quantity'] );

				if ( ! $item_id ) {
					// The shop refused the line (not purchasable, out of stock, a
					// plugin's filter). An order missing a line the guest chose is
					// not an order they placed, so this one is thrown away.
					throw new \RuntimeException( 'A cart line could not be added to the order.' );
				}

				if ( method_exists( $order, 'get_item' ) ) {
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
								// Both forms, as the shop-cart route writes them: the
								// labels for the order screen and the invoice, the ids
								// for anything that has to re-read the choice.
								$item->add_meta_data( '_cp_options', implode( ', ', $labels ), true );
								$item->add_meta_data( '_cp_option_ids', implode( ',', $option_ids ), true );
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
		} catch ( \Throwable $error ) {
			// A plugin's hook, a payment gateway, a database hiccup: whatever it
			// was, the guest gets a sentence they can act on and the shop is not
			// left holding half an order.
			Diagnostics::log( 'Creating a guest order failed.', $error );

			$this->discard( $order );

			return __( 'The order could not be created. Please try again, or call us.', 'cafepresso' );
		}
	}

	/**
	 * The shop product behind a menu item, read once per request.
	 *
	 * @param int $shop_id Shop product id.
	 * @return object|null
	 */
	private function shop_product( int $shop_id ) {
		static $cache = array();

		if ( ! array_key_exists( $shop_id, $cache ) ) {
			$cache[ $shop_id ] = function_exists( 'wc_get_product' ) ? wc_get_product( $shop_id ) : null;
		}

		return is_object( $cache[ $shop_id ] ) ? $cache[ $shop_id ] : null;
	}

	/**
	 * Throws away an order that was created but never finished.
	 *
	 * @param mixed $order Order object, or null when none was created.
	 * @return void
	 */
	private function discard( $order ): void {
		if ( ! is_object( $order ) ) {
			return;
		}

		try {
			if ( method_exists( $order, 'delete' ) ) {
				$order->delete( true );

				return;
			}

			if ( method_exists( $order, 'get_id' ) ) {
				wp_delete_post( (int) $order->get_id(), true );
			}
		} catch ( \Throwable $error ) {
			// Nothing more can be done about a half-made order than was just tried.
			Diagnostics::log( 'A half-made order could not be deleted.', $error );
		}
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
		return Throttle::allowed( $this->throttle_key(), self::THROTTLE_LIMIT );
	}

	/**
	 * @return void
	 */
	private function note_throttle(): void {
		Throttle::hit( $this->throttle_key(), self::THROTTLE_WINDOW );
	}

	/**
	 * Throttle bucket: a hash of the address and the shop session, never the raw
	 * values, so the transient table carries no personal data.
	 *
	 * @return string
	 */
	private function throttle_key(): string {
		return Throttle::key( 'cafecore_order' );
	}
}
