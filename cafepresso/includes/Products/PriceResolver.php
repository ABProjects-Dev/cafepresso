<?php
/**
 * Price resolution – the single authority on what a product costs.
 *
 * The browser may send anything. This class takes a product id, the selected
 * option ids and a quantity, re-reads every price from the database, and returns
 * either a complete, itemised price or a structured error. Nothing else in the
 * product may add up prices.
 *
 * Money is handled as float but rounded to 4 decimals at every step, matching the
 * DECIMAL(15,4) storage, and compared with an epsilon where needed.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\Products;

use CafePresso\CafeCore\Helpers\Numbers;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Computes product prices and validates option selections.
 */
final class PriceResolver {

	/**
	 * Resolves the price of one unit of a product with a set of options.
	 *
	 * @param int      $product_id     Product post id.
	 * @param string[] $selected       Selected option ids ("size-large", …).
	 * @param int      $quantity       Quantity, 1..99.
	 * @param int|null $now_timestamp  Reference time for timed sales (tests pass a fixed value).
	 * @return array<string,mixed> {
	 *     @type bool   $ok          Whether the request is valid.
	 *     @type string $code        Machine error code when !ok.
	 *     @type string $message     Human message when !ok.
	 *     @type string $product     Product name.
	 *     @type float  $base        Base (or active sale) unit price.
	 *     @type float  $unit        Unit price including options.
	 *     @type int    $quantity    Sanitized quantity.
	 *     @type float  $total       Quantity × unit.
	 *     @type bool   $on_sale     Whether a sale price is active right now.
	 *     @type array  $selections  Itemised selected options.
	 *     @type string $currency    Currency code ('' when WooCommerce is absent).
	 * }
	 */
	public static function resolve( int $product_id, array $selected = array(), int $quantity = 1, ?int $now_timestamp = null ): array {
		$now = null === $now_timestamp ? time() : $now_timestamp;

		$product = get_post( $product_id );

		if ( ! $product instanceof \WP_Post || ProductPostType::POST_TYPE !== $product->post_type ) {
			return self::error( 'not_found', __( 'This item is no longer available.', 'cafepresso' ) );
		}

		if ( 'publish' !== $product->post_status ) {
			return self::error( 'unpublished', __( 'This item is not available.', 'cafepresso' ) );
		}

		if ( ! ProductMeta::is_available( $product_id ) ) {
			return self::error( 'out_of_stock', __( 'Sorry, this item is out of stock right now.', 'cafepresso' ) );
		}

		$quantity = max( 1, min( 99, $quantity ) );

		$pricing = self::base_price( $product_id, $now );
		$base    = $pricing['price'];

		$groups = (array) ProductMeta::get( $product_id, ProductMeta::OPTION_GROUPS, array() );

		$validation = self::validate_selection( $groups, $selected );

		if ( ! $validation['ok'] ) {
			return self::error( $validation['code'], $validation['message'] );
		}

		$option_total = 0.0;
		$items        = array();

		foreach ( $validation['chosen'] as $choice ) {
			$option_total += $choice['price_delta'];

			$items[] = array(
				'group_id'    => $choice['group_id'],
				'group_title' => $choice['group_title'],
				'option_id'   => $choice['id'],
				'label'       => $choice['label'],
				'price_delta' => $choice['price_delta'],
			);
		}

		$unit  = Numbers::round_money( max( 0.0, $base + $option_total ) );
		$total = Numbers::round_money( $unit * $quantity );

		$linked_product = ProductMeta::linked_woocommerce_product( $product_id );
		$product_name   = null !== $linked_product && method_exists( $linked_product, 'get_name' )
			? (string) $linked_product->get_name()
			: (string) $product->post_title;

		/**
		 * Filters the resolved price. Anything returned here is what the caller
		 * will charge, so it is also the last hook before an order line.
		 *
		 * @param array $price Resolved price array.
		 * @param int   $product_id Product id.
		 */
		$result = array(
			'ok'         => true,
			'code'       => '',
			'message'    => '',
			'product_id' => $product_id,
			'product'    => $product_name,
			'base'       => $base,
			'unit'       => $unit,
			'quantity'   => $quantity,
			'total'      => $total,
			'on_sale'    => $pricing['on_sale'],
			'selections' => $items,
			'currency'   => self::currency(),
		);

		return (array) apply_filters( 'cafecore/pricing/resolved', $result, $product_id );
	}

	/**
	 * Current base price, honouring a timed sale window.
	 *
	 * @param int      $product_id Product id.
	 * @param int|null $now        Reference timestamp.
	 * @return array{price:float,on_sale:bool,regular:float}
	 */
	public static function base_price( int $product_id, ?int $now = null ): array {
		$now = null === $now ? time() : $now;

		if ( ProductMeta::has_external_woocommerce_product( $product_id ) ) {
			$linked = ProductMeta::linked_woocommerce_product( $product_id );

			if ( null === $linked || ! method_exists( $linked, 'get_price' ) || ! method_exists( $linked, 'get_regular_price' ) ) {
				return array(
					'price'   => 0.0,
					'on_sale' => false,
					'regular' => 0.0,
				);
			}

			$regular = (float) $linked->get_regular_price();
			$price   = (float) $linked->get_price();
			$on_sale = method_exists( $linked, 'is_on_sale' ) && $linked->is_on_sale();

			return array(
				'price'   => Numbers::round_money( max( 0.0, $price ) ),
				'on_sale' => (bool) $on_sale,
				'regular' => Numbers::round_money( max( 0.0, $regular ) ),
			);
		}

		$regular = (float) ProductMeta::get( $product_id, ProductMeta::PRICE, 0.0 );
		$sale    = (float) ProductMeta::get( $product_id, ProductMeta::SALE_PRICE, 0.0 );
		$start   = (string) ProductMeta::get( $product_id, ProductMeta::SALE_START, '' );
		$end     = (string) ProductMeta::get( $product_id, ProductMeta::SALE_END, '' );

		$price = Numbers::round_money( $regular );

		if ( $sale <= 0 || $sale >= $regular ) {
			return array(
				'price'   => $price,
				'on_sale' => false,
				'regular' => $price,
			);
		}

		$start_ts = '' !== $start ? (int) strtotime( $start . ' UTC' ) : 0;
		$end_ts   = '' !== $end ? (int) strtotime( $end . ' UTC' ) : 0;

		$started  = 0 === $start_ts || $now >= $start_ts;
		$not_over = 0 === $end_ts || $now <= $end_ts;

		if ( $started && $not_over ) {
			return array(
				'price'   => Numbers::round_money( $sale ),
				'on_sale' => true,
				'regular' => $price,
			);
		}

		return array(
			'price'   => $price,
			'on_sale' => false,
			'regular' => $price,
		);
	}

	/**
	 * Validates a selection against the product's groups.
	 *
	 * @param array<int,array<string,mixed>> $groups   Product groups.
	 * @param string[]                       $selected Selected option ids.
	 * @return array{ok:bool,code:string,message:string,chosen:array<int,array<string,mixed>>}
	 */
	public static function validate_selection( array $groups, array $selected ): array {
		$selected = array_values( array_unique( array_map( 'strval', array_filter( (array) $selected, 'is_scalar' ) ) ) );

		if ( ! $groups ) {
			// Products without options must not accept stray selections.
			if ( $selected ) {
				return self::invalid( 'invalid_option', __( 'This item has no options to choose from.', 'cafepresso' ) );
			}

			return array(
				'ok'      => true,
				'code'    => '',
				'message' => '',
				'chosen'  => array(),
			);
		}

		$seen    = array();
		$chosen  = array();
		$unknown = array();

		foreach ( $selected as $option_id ) {
			if ( isset( $seen[ $option_id ] ) ) {
				continue; // Duplicates are ignored, never charged twice.
			}
			$seen[ $option_id ] = true;

			$match = self::find_option( $groups, $option_id );

			if ( null === $match ) {
				$unknown[] = $option_id;
				continue;
			}

			$chosen[] = $match;
		}

		if ( $unknown ) {
			return self::invalid(
				'invalid_option',
				__( 'One of the chosen options is not available for this item.', 'cafepresso' )
			);
		}

		// Group rules: single-selection groups take at most one, min/max respected,
		// required groups must be satisfied.
		foreach ( $groups as $group ) {
			$group_id = isset( $group['id'] ) ? (string) $group['id'] : '';
			$count    = 0;

			foreach ( $chosen as $choice ) {
				if ( $choice['group_id'] === $group_id ) {
					++$count;
				}
			}

			$selection    = isset( $group['selection'] ) ? (string) $group['selection'] : OptionGroup::SELECT_SINGLE;
			$required     = ! empty( $group['required'] );
			$min          = isset( $group['min_selected'] ) ? (int) $group['min_selected'] : 0;
			$max          = isset( $group['max_selected'] ) ? (int) $group['max_selected'] : 0;
			$title        = isset( $group['title'] ) ? (string) $group['title'] : '';

			if ( OptionGroup::SELECT_SINGLE === $selection && $count > 1 ) {
				return self::invalid(
					'too_many',
					sprintf(
						/* translators: %s: option group title. */
						__( 'Choose only one option for “%s”.', 'cafepresso' ),
						$title
					)
				);
			}

			if ( $count < $min ) {
				return self::invalid(
					'too_few',
					sprintf(
						/* translators: 1: option group title, 2: minimum count. */
						__( 'Choose at least %2$d options for “%1$s”.', 'cafepresso' ),
						$title,
						$min
					)
				);
			}

			if ( $max > 0 && $count > $max ) {
				return self::invalid(
					'too_many',
					sprintf(
						/* translators: 1: option group title, 2: maximum count. */
						__( 'Choose at most %2$d options for “%1$s”.', 'cafepresso' ),
						$title,
						$max
					)
				);
			}

			if ( $required && 0 === $count ) {
				return self::invalid(
					'required_missing',
					sprintf(
						/* translators: %s: option group title. */
						__( 'Please choose an option for “%s”.', 'cafepresso' ),
						$title
					)
				);
			}

			if ( $min > 0 && 0 === $count ) {
				return self::invalid(
					'too_few',
					sprintf(
						/* translators: 1: option group title, 2: minimum count. */
						__( 'Choose at least %2$d options for “%1$s”.', 'cafepresso' ),
						$title,
						$min
					)
				);
			}
		}

		return array(
			'ok'      => true,
			'code'    => '',
			'message' => '',
			'chosen'  => $chosen,
		);
	}

	/**
	 * Applies the defaults of every group, so the UI (and an "add to cart" without
	 * a selection) starts from a valid state.
	 *
	 * @param array<int,array<string,mixed>> $groups Product groups.
	 * @return string[]
	 */
	public static function default_selection( array $groups ): array {
		$selected = array();

		foreach ( $groups as $group ) {
			$required = ! empty( $group['required'] );
			$min      = isset( $group['min_selected'] ) ? (int) $group['min_selected'] : 0;

			if ( ! $required && $min < 1 ) {
				continue;
			}

			foreach ( (array) ( isset( $group['options'] ) ? $group['options'] : array() ) as $option ) {
				if ( ! empty( $option['is_default'] ) && ! empty( $option['is_active'] ) ) {
					$selected[] = (string) $option['id'];
					break;
				}
			}
		}

		return $selected;
	}

	/**
	 * Finds an option by id across all groups. Inactive options are invisible:
	 * a client cannot re-enable something the owner switched off.
	 *
	 * @param array<int,array<string,mixed>> $groups Group list.
	 * @param string                         $option_id Option id.
	 * @return array<string,mixed>|null Normalised option with group context.
	 */
	private static function find_option( array $groups, string $option_id ): ?array {
		foreach ( $groups as $group ) {
			foreach ( (array) ( isset( $group['options'] ) ? $group['options'] : array() ) as $option ) {
				if ( ! is_array( $option ) || ! isset( $option['id'] ) ) {
					continue;
				}

				if ( (string) $option['id'] !== $option_id ) {
					continue;
				}

				if ( empty( $option['is_active'] ) ) {
					continue;
				}

				return array(
					'id'          => (string) $option['id'],
					'label'       => isset( $option['label'] ) ? (string) $option['label'] : '',
					'price_delta' => isset( $option['price_delta'] ) ? (float) $option['price_delta'] : 0.0,
					'group_id'    => isset( $group['id'] ) ? (string) $group['id'] : '',
					'group_title' => isset( $group['title'] ) ? (string) $group['title'] : '',
				);
			}
		}

		return null;
	}

	/**
	 * Currency code used for display, '' when WooCommerce is absent.
	 *
	 * @return string
	 */
	public static function currency(): string {
		if ( function_exists( 'get_woocommerce_currency' ) ) {
			return (string) get_woocommerce_currency();
		}

		return '';
	}

	/**
	 * Formats an amount for display honouring the numeral setting.
	 *
	 * @param float $amount   Amount.
	 * @param int   $decimals Decimals.
	 * @return string
	 */
	public static function format( float $amount, int $decimals = 0 ): string {
		return Numbers::money( $amount, $decimals );
	}

	/**
	 * @param string $code    Error code.
	 * @param string $message Human message.
	 * @return array<string,mixed>
	 */
	private static function error( string $code, string $message ): array {
		return array(
			'ok'         => false,
			'code'       => $code,
			'message'    => $message,
			'product_id' => 0,
			'product'    => '',
			'base'       => 0.0,
			'unit'       => 0.0,
			'quantity'   => 0,
			'total'      => 0.0,
			'on_sale'    => false,
			'selections' => array(),
			'currency'   => self::currency(),
		);
	}

	/**
	 * @param string $code    Error code.
	 * @param string $message Human message.
	 * @return array{ok:bool,code:string,message:string,chosen:array}
	 */
	private static function invalid( string $code, string $message ): array {
		return array(
			'ok'      => false,
			'code'    => $code,
			'message' => $message,
			'chosen'  => array(),
		);
	}
}
