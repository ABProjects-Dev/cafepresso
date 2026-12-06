<?php
/**
 * One cart line, priced and validated on the server.
 *
 * The browser sends exactly three things: a product id, a list of option ids and
 * a quantity. Everything else — the unit price, the option labels, the total, the
 * availability — is rebuilt here from stored data through PriceResolver. A line
 * that arrives with its own price is ignored, not trusted.
 *
 * This class never touches WooCommerce: it returns a normalised array that the
 * WooCommerce bridge maps onto a cart item. That split is what makes the money
 * logic unit-testable without a shop.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\Orders;

use CafePresso\CafeCore\Helpers\Numbers;
use CafePresso\CafeCore\Helpers\Sanitizer;
use CafePresso\CafeCore\Products\PriceResolver;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Validates and prices a requested cart line.
 */
final class CartLine {

	/**
	 * Builds a cart line from untrusted input.
	 *
	 * @param mixed       $product_id Raw product id.
	 * @param mixed       $options    Raw option ids.
	 * @param mixed       $quantity   Raw quantity.
	 * @param string      $service    Service type (validated by ServiceType).
	 * @param int|null    $now        Reference timestamp for timed sales.
	 * @return array<string,mixed> {
	 *     @type bool   $ok          Whether the line may be added.
	 *     @type string $code        Machine-readable failure, '' on success.
	 *     @type string $message     Human message, '' on success.
	 *     @type int    $product_id  Sanitized product id.
	 *     @type string $product     Product name.
	 *     @type int    $quantity    Sanitized quantity.
	 *     @type float  $unit        Unit price including options.
	 *     @type float  $total       Unit × quantity.
	 *     @type array  $selections  Itemised options.
	 *     @type string $signature   Stable key used to merge identical lines.
	 * }
	 */
	public static function resolve( $product_id, $options = array(), $quantity = 1, string $service = ServiceType::DINE_IN, ?int $now = null ): array {
		$product_id = Sanitizer::int_range( $product_id, 1, PHP_INT_MAX, 0 );
		// A quantity that is out of range is clamped, not rejected: a guest who typed
		// 500 wants "as many as you allow", and 99 is the answer.
		$quantity   = is_scalar( $quantity ) ? max( 1, min( 99, absint( $quantity ) ) ) : 1;
		$selected   = self::option_ids( $options );

		if ( $product_id <= 0 ) {
			return self::error( 'invalid_product', __( 'That item could not be found.', 'cafepresso' ) );
		}

		$resolved = PriceResolver::resolve( $product_id, $selected, $quantity, $now );

		if ( empty( $resolved['ok'] ) ) {
			return self::error( (string) $resolved['code'], (string) $resolved['message'], $product_id );
		}

		$line = array(
			'ok'         => true,
			'code'       => '',
			'message'    => '',
			'product_id' => $product_id,
			'product'    => (string) $resolved['product'],
			'quantity'   => (int) $resolved['quantity'],
			'unit'       => (float) $resolved['unit'],
			'total'      => (float) $resolved['total'],
			'base'       => (float) $resolved['base'],
			'on_sale'    => ! empty( $resolved['on_sale'] ),
			'selections' => (array) $resolved['selections'],
			'currency'   => (string) $resolved['currency'],
			'service'    => ServiceType::sanitize( $service ),
		);

		$line['signature'] = self::signature( $product_id, $line['selections'], $line['service'] );

		/**
		 * Filters a priced cart line right before it is handed to the shop bridge.
		 *
		 * @param array $line       Priced line.
		 * @param array $resolved   Raw PriceResolver result.
		 */
		return (array) apply_filters( 'cafecore/cart/line', $line, $resolved );
	}

	/**
	 * Merges two cart lines that describe the same product + options + service.
	 *
	 * Returns the merged quantity and total, never a caller-computed amount: the
	 * price of the merged line is re-resolved, because merging 2 + 3 must not
	 * reuse a unit price that was valid for a different quantity tier.
	 *
	 * @param array $existing Existing line.
	 * @param array $incoming Incoming line.
	 * @return array|null Null when the lines are different.
	 */
	public static function merge( array $existing, array $incoming ): ?array {
		if ( empty( $existing['signature'] ) || $existing['signature'] !== ( isset( $incoming['signature'] ) ? $incoming['signature'] : '' ) ) {
			return null;
		}

		$quantity = (int) $existing['quantity'] + (int) $incoming['quantity'];

		$merged = self::resolve(
			(int) $existing['product_id'],
			array_map(
				static function ( $selection ) {
					return isset( $selection['option_id'] ) ? (string) $selection['option_id'] : ( isset( $selection['id'] ) ? (string) $selection['id'] : '' );
				},
				(array) $existing['selections']
			),
			$quantity,
			(string) $existing['service']
		);

		return empty( $merged['ok'] ) ? null : $merged;
	}

	/**
	 * Sum of a set of lines, fees excluded. Used by the cart and the checkout.
	 *
	 * @param array<int,array<string,mixed>> $lines Lines.
	 * @return array{count:int,quantity:int,subtotal:float,valid:bool}
	 */
	public static function totals( array $lines ): array {
		$quantity = 0;
		$subtotal = 0.0;
		$valid    = true;

		foreach ( $lines as $line ) {
			if ( ! is_array( $line ) || empty( $line['ok'] ) ) {
				$valid = false;
				continue;
			}

			$quantity += (int) $line['quantity'];
			$subtotal += (float) $line['total'];
		}

		return array(
			'count'    => count( $lines ),
			'quantity' => $quantity,
			'subtotal' => Numbers::round_money( $subtotal ),
			'valid'    => $valid,
		);
	}

	/**
	 * Grand total for a service type: subtotal + its fee.
	 *
	 * @param float  $subtotal Items subtotal.
	 * @param string $service  Service type.
	 * @return array{fee:float,total:float,minimum:float}
	 */
	public static function checkout_totals( float $subtotal, string $service ): array {
		$type = ServiceType::sanitize( $service );
		$fee  = ServiceType::fee( $type );

		return array(
			'fee'     => $fee,
			'total'   => Numbers::round_money( $subtotal + $fee ),
			'minimum' => ServiceType::minimum( $type ),
		);
	}

	/**
	 * Reads option ids from list, comma string or `group[]/option[]` form input.
	 *
	 * @param mixed $options Raw.
	 * @return string[]
	 */
	public static function option_ids( $options ): array {
		if ( is_string( $options ) ) {
			$options = '' === trim( $options ) ? array() : explode( ',', $options );
		}

		if ( ! is_array( $options ) ) {
			return array();
		}

		$ids = array();

		foreach ( $options as $key => $value ) {
			// `option_id[]=x` style, or `group_id => option_id` pairs.
			$candidate = is_scalar( $value ) ? $value : ( is_scalar( $key ) && ! is_numeric( $key ) ? $key : '' );

			if ( ! is_scalar( $candidate ) ) {
				continue;
			}

			$candidate = Sanitizer::key( $candidate );

			if ( '' !== $candidate ) {
				$ids[] = $candidate;
			}
		}

		return array_values( array_unique( $ids ) );
	}

	/**
	 * Identity of a line, so two identical adds stack instead of duplicating.
	 *
	 * The service type is part of the signature: a dine-in espresso and a delivery
	 * espresso are different lines because the delivery rules apply to one of them.
	 *
	 * @param int      $product_id Product id.
	 * @param array    $selections Itemised selections.
	 * @param string   $service    Service type.
	 * @return string
	 */
	public static function signature( int $product_id, array $selections, string $service ): string {
		$ids = array();

		foreach ( $selections as $selection ) {
			if ( is_array( $selection ) && isset( $selection['option_id'] ) ) {
				$ids[] = (string) $selection['option_id'];
			}
		}

		sort( $ids );

		return substr(
			hash( 'sha256', $product_id . '|' . implode( ',', $ids ) . '|' . $service ),
			0,
			32
		);
	}

	/**
	 * @param string $code       Error code.
	 * @param string $message    Message.
	 * @param int    $product_id Product id when known.
	 * @return array<string,mixed>
	 */
	private static function error( string $code, string $message, int $product_id = 0 ): array {
		return array(
			'ok'         => false,
			'code'       => '' !== $code ? $code : 'invalid',
			'message'    => $message,
			'product_id' => $product_id,
			'product'    => '',
			'quantity'   => 0,
			'unit'       => 0.0,
			'total'      => 0.0,
			'base'       => 0.0,
			'on_sale'    => false,
			'selections' => array(),
			'currency'   => PriceResolver::currency(),
			'service'    => ServiceType::DINE_IN,
			'signature'  => '',
		);
	}
}
