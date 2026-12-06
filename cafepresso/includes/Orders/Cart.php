<?php
/**
 * The guest's cart.
 *
 * Stored server-side in the WooCommerce session so a refresh, a lost connection
 * or a phone switching from Wi-Fi to mobile data never loses an order. Prices are
 * never stored: a line keeps the product id, the option ids and the quantity, and
 * everything else is re-resolved on every read. That means a price change by the
 * owner or the end of a timed sale is picked up on the next page load instead of
 * being frozen at the moment the guest tapped "add".
 *
 * Without WooCommerce (or outside a session) the cart falls back to a request
 * scoped array, so the logic is fully unit-testable.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\Orders;

use CafePresso\CafeCore\Core\Requirements;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Add / update / remove cart lines and compute checkout totals.
 */
final class Cart {

	const SESSION_KEY = 'cafecore_cart';

	/** Upper bound on distinct lines, so a hostile client cannot grow the session. */
	const MAX_LINES = 50;

	/**
	 * Request-scoped fallback when no WooCommerce session exists.
	 *
	 * @var array<string,mixed>
	 */
	private static $memory = array(
		'service' => ServiceType::DINE_IN,
		'lines'   => array(),
	);

	/**
	 * Priced lines in the current cart, re-resolved from storage.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function lines(): array {
		$raw   = self::read();
		$lines = array();

		foreach ( $raw['lines'] as $stored ) {
			if ( ! is_array( $stored ) || empty( $stored['product_id'] ) ) {
				continue;
			}

			$line = CartLine::resolve(
				(int) $stored['product_id'],
				isset( $stored['options'] ) ? (array) $stored['options'] : array(),
				isset( $stored['quantity'] ) ? (int) $stored['quantity'] : 1,
				(string) $raw['service']
			);

			// A line whose product was deleted or sold out is kept, flagged, so the
			// guest sees *which* item is the problem instead of it vanishing.
			if ( empty( $line['ok'] ) ) {
				$line['stored_signature'] = isset( $stored['signature'] ) ? (string) $stored['signature'] : '';
			}

			$lines[] = $line;
		}

		return $lines;
	}

	/**
	 * Add a line.
	 *
	 * Identical lines merge: adding a second espresso does not create a second
	 * row, it raises the quantity and re-prices the whole line.
	 *
	 * @param mixed $product_id Raw product id.
	 * @param mixed $options    Raw option ids.
	 * @param mixed $quantity   Raw quantity.
	 * @return array<string,mixed> { ok, code, message, line, count }
	 */
	public static function add( $product_id, $options = array(), $quantity = 1 ): array {
		$raw = self::read();

		// The menu hides its "add" forms when ordering is closed, but this method
		// is what the public endpoint calls: the switch has to be enforced here
		// or a posted form still fills a cart nobody can check out.
		if ( ! ServiceType::ordering_enabled() ) {
			return array(
				'ok'      => false,
				'code'    => 'ordering_disabled',
				'message' => __( 'Ordering is currently closed.', 'cafepresso' ),
				'line'    => array(),
				'count'   => count( $raw['lines'] ),
			);
		}

		$line = CartLine::resolve(
			$product_id,
			$options,
			$quantity,
			(string) $raw['service']
		);

		if ( empty( $line['ok'] ) ) {
			return array(
				'ok'      => false,
				'code'    => (string) $line['code'],
				'message' => (string) $line['message'],
				'line'    => $line,
				'count'   => count( $raw['lines'] ),
			);
		}

		$options = array();

		foreach ( (array) $line['selections'] as $selection ) {
			if ( isset( $selection['option_id'] ) ) {
				$options[] = (string) $selection['option_id'];
			}
		}

		$found = false;

		foreach ( $raw['lines'] as $index => $stored ) {
			$existing = CartLine::resolve(
				(int) $stored['product_id'],
				isset( $stored['options'] ) ? (array) $stored['options'] : array(),
				isset( $stored['quantity'] ) ? (int) $stored['quantity'] : 1,
				(string) $raw['service']
			);

			if ( empty( $existing['ok'] ) || $existing['signature'] !== $line['signature'] ) {
				continue;
			}

			$quantity = (int) $stored['quantity'] + (int) $line['quantity'];

			if ( $quantity > 99 ) {
				return array(
					'ok'      => false,
					'code'    => 'quantity_limit',
					'message' => __( 'That is the maximum quantity for one item.', 'cafepresso' ),
					'line'    => $line,
					'count'   => count( $raw['lines'] ),
				);
			}

			$raw['lines'][ $index ]['quantity'] = $quantity;
			$found                              = true;
			break;
		}

		if ( ! $found ) {
			if ( count( $raw['lines'] ) >= self::MAX_LINES ) {
				return array(
					'ok'      => false,
					'code'    => 'cart_full',
					'message' => __( 'Your order is full. Please check out what you have first.', 'cafepresso' ),
					'line'    => $line,
					'count'   => count( $raw['lines'] ),
				);
			}

			$raw['lines'][] = array(
				'product_id' => (int) $line['product_id'],
				'options'    => $options,
				'quantity'   => (int) $line['quantity'],
				'signature'  => (string) $line['signature'],
			);
		}

		self::write( $raw );

		/**
		 * Fires after a line is added to the cart.
		 *
		 * @param array $line  Priced line.
		 * @param array $lines All lines after the change.
		 */
		do_action( 'cafecore/cart/added', $line, self::lines() );

		return array(
			'ok'      => true,
			'code'    => '',
			'message' => __( 'Added to the order', 'cafepresso' ),
			'line'    => $line,
			'count'   => count( $raw['lines'] ),
		);
	}

	/**
	 * Changes the quantity of a line. Zero removes it.
	 *
	 * @param string $signature Line signature.
	 * @param mixed  $quantity  New quantity.
	 * @return array{ok:bool,code:string,message:string,count:int}
	 */
	public static function update( string $signature, $quantity ): array {
		$raw       = self::read();
		$signature = preg_replace( '/[^a-f0-9]/', '', strtolower( $signature ) );
		$signature = is_string( $signature ) ? $signature : '';
		$quantity  = \CafePresso\CafeCore\Helpers\Sanitizer::int_range( $quantity, 0, 99, 0 );

		if ( '' === $signature ) {
			return self::result( false, 'invalid_line', __( 'That item is no longer in your order.', 'cafepresso' ), count( $raw['lines'] ) );
		}

		if ( 0 === $quantity ) {
			return self::remove( $signature );
		}

		foreach ( $raw['lines'] as $index => $stored ) {
			if ( ! isset( $stored['signature'] ) || (string) $stored['signature'] !== $signature ) {
				continue;
			}

			$line = CartLine::resolve(
				(int) $stored['product_id'],
				isset( $stored['options'] ) ? (array) $stored['options'] : array(),
				$quantity,
				(string) $raw['service']
			);

			if ( empty( $line['ok'] ) ) {
				return self::result( false, (string) $line['code'], (string) $line['message'], count( $raw['lines'] ) );
			}

			$raw['lines'][ $index ]['quantity'] = $quantity;
			self::write( $raw );

			return self::result( true, '', '', count( $raw['lines'] ) );
		}

		return self::result( false, 'invalid_line', __( 'That item is no longer in your order.', 'cafepresso' ), count( $raw['lines'] ) );
	}

	/**
	 * Removes a line.
	 *
	 * @param string $signature Line signature.
	 * @return array{ok:bool,code:string,message:string,count:int}
	 */
	public static function remove( string $signature ): array {
		$raw    = self::read();
		$before = count( $raw['lines'] );
		$kept   = array();

		foreach ( $raw['lines'] as $stored ) {
			if ( isset( $stored['signature'] ) && (string) $stored['signature'] === $signature ) {
				continue;
			}

			$kept[] = $stored;
		}

		if ( count( $kept ) === $before ) {
			return self::result( false, 'invalid_line', __( 'That item is no longer in your order.', 'cafepresso' ), $before );
		}

		$raw['lines'] = $kept;
		self::write( $raw );

		return self::result( true, '', __( 'Removed from the order', 'cafepresso' ), count( $kept ) );
	}

	/**
	 * Current service type.
	 *
	 * @return string
	 */
	public static function service(): string {
		$raw = self::read();

		return ServiceType::sanitize( (string) $raw['service'] );
	}

	/**
	 * Sets the service type for the whole cart.
	 *
	 * @param mixed $service Raw value.
	 * @return string The value actually stored.
	 */
	public static function set_service( $service ): string {
		$raw             = self::read();
		$raw['service']  = ServiceType::sanitize( $service );
		self::write( $raw );

		return (string) $raw['service'];
	}

	/**
	 * Totals for display, fees included.
	 *
	 * @return array{count:int,quantity:int,subtotal:float,fee:float,total:float,service:string,minimum:float}
	 */
	public static function totals(): array {
		$lines    = self::lines();
		$sum      = CartLine::totals( $lines );
		$service  = self::service();
		$checkout = CartLine::checkout_totals( (float) $sum['subtotal'], $service );

		return array(
			'count'    => $sum['count'],
			'quantity' => $sum['quantity'],
			'subtotal' => (float) $sum['subtotal'],
			'fee'      => (float) $checkout['fee'],
			'total'    => (float) $checkout['total'],
			'service'  => $service,
			'minimum'  => (float) $checkout['minimum'],
		);
	}

	/**
	 * Everything needed to decide whether "check out" may be shown as enabled.
	 *
	 * @return array{ok:bool,code:string,message:string,lines:array,totals:array}
	 */
	public static function checkout(): array {
		$lines  = self::lines();
		$totals = self::totals();

		$fail = static function ( string $code, string $message ) use ( $lines, $totals ): array {
			return array(
				'ok'      => false,
				'code'    => $code,
				'message' => $message,
				'lines'   => $lines,
				'totals'  => $totals,
			);
		};

		if ( ! ServiceType::ordering_enabled() ) {
			return $fail( 'ordering_disabled', __( 'Ordering is currently closed.', 'cafepresso' ) );
		}

		if ( ! $lines ) {
			return $fail( 'empty_cart', __( 'Your order is empty.', 'cafepresso' ) );
		}

		// Availability before plumbing: telling a guest an item sold out is more
		// useful than telling them the shop is missing.
		foreach ( $lines as $line ) {
			if ( empty( $line['ok'] ) ) {
				return $fail(
					(string) $line['code'],
					sprintf(
						/* translators: %s: item name. */
						__( '“%s” is no longer available. Please remove it.', 'cafepresso' ),
						isset( $line['product'] ) && '' !== $line['product'] ? (string) $line['product'] : __( 'An item', 'cafepresso' )
					)
				);
			}
		}

		if ( ! Requirements::has_woocommerce() ) {
			return $fail( 'woocommerce_missing', __( 'Checkout is not available right now. Please order at the counter.', 'cafepresso' ) );
		}

		$validation = ServiceType::validate( (string) $totals['service'], (float) $totals['subtotal'] );

		if ( empty( $validation['ok'] ) ) {
			return $fail( (string) $validation['code'], (string) $validation['message'] );
		}

		/**
		 * Filters the checkout decision, so an integration can add its own rule
		 * (WooCommerce turns a failure into a shop notice).
		 *
		 * @param array $state Checkout state.
		 */
		return (array) apply_filters(
			'cafecore/cart/checkout',
			array(
				'ok'      => true,
				'code'    => '',
				'message' => '',
				'lines'   => $lines,
				'totals'  => $totals,
			)
		);
	}

	/**
	 * Empties the cart. Called after a successful checkout and by tests.
	 *
	 * @return void
	 */
	public static function clear(): void {
		self::write(
			array(
				'service' => ServiceType::DINE_IN,
				'lines'   => array(),
			)
		);

		do_action( 'cafecore/cart/cleared' );
	}

	/**
	 * Raw storage: WooCommerce session when there is one, memory otherwise.
	 *
	 * @return array{service:string,lines:array<int,array<string,mixed>>}
	 */
	private static function read(): array {
		$session = self::session();

		if ( null !== $session ) {
			$stored = $session->get( self::SESSION_KEY );
		} else {
			$stored = self::$memory;
		}

		return self::normalize( $stored );
	}

	/**
	 * @param array<string,mixed> $raw Raw storage.
	 * @return void
	 */
	private static function write( array $raw ): void {
		$raw  = self::normalize( $raw );
		$sess = self::session();

		if ( null !== $sess ) {
			$sess->set( self::SESSION_KEY, $raw );
			return;
		}

		self::$memory = $raw;
	}

	/**
	 * The WooCommerce session object, or null when there is none.
	 *
	 * @return object|null
	 */
	private static function session() {
		if ( ! function_exists( 'WC' ) ) {
			return null;
		}

		$wc = WC();

		if ( ! is_object( $wc ) || ! isset( $wc->session ) || ! is_object( $wc->session ) ) {
			return null;
		}

		return method_exists( $wc->session, 'get' ) && method_exists( $wc->session, 'set' ) ? $wc->session : null;
	}

	/**
	 * Shape guard around whatever came out of the session.
	 *
	 * @param mixed $stored Stored value.
	 * @return array{service:string,lines:array<int,array<string,mixed>>}
	 */
	private static function normalize( $stored ): array {
		$stored  = is_array( $stored ) ? $stored : array();
		$service = isset( $stored['service'] ) ? (string) $stored['service'] : ServiceType::DINE_IN;
		$lines   = isset( $stored['lines'] ) && is_array( $stored['lines'] ) ? $stored['lines'] : array();
		$clean   = array();

		foreach ( $lines as $line ) {
			if ( ! is_array( $line ) || empty( $line['product_id'] ) ) {
				continue;
			}

			$clean[] = array(
				'product_id' => (int) $line['product_id'],
				'options'    => isset( $line['options'] ) && is_array( $line['options'] ) ? array_values( array_map( 'strval', $line['options'] ) ) : array(),
				'quantity'   => isset( $line['quantity'] ) ? max( 1, min( 99, (int) $line['quantity'] ) ) : 1,
				'signature'  => isset( $line['signature'] ) ? (string) $line['signature'] : '',
			);
		}

		return array(
			'service' => ServiceType::sanitize( $service ),
			'lines'   => $clean,
		);
	}

	/**
	 * @param bool   $ok      Success.
	 * @param string $code    Code.
	 * @param string $message Message.
	 * @param int    $count   Line count.
	 * @return array{ok:bool,code:string,message:string,count:int}
	 */
	private static function result( bool $ok, string $code, string $message, int $count ): array {
		return array(
			'ok'      => $ok,
			'code'    => $code,
			'message' => $message,
			'count'   => $count,
		);
	}
}
