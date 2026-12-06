<?php
/**
 * Reading orders for the admin screen, without requiring WooCommerce classes.
 *
 * WooCommerce's `wc_get_orders()` needs the shop, but the *filtering, sorting and
 * page slicing* of an order list are ordinary array work. Doing it here means the
 * screen can be unit-tested and the query stays one place instead of being spread
 * through a template.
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
 * Filtering and paging for the orders screen.
 */
final class OrderList {

	const PER_PAGE = 20;

	/**
	 * Status slugs offered as filters, in kitchen order.
	 *
	 * @return array<string,string>
	 */
	public static function filters(): array {
		$out = array( '' => __( 'All open orders', 'cafepresso' ) );

		foreach ( OrderStatus::definitions() as $slug => $definition ) {
			if ( 'completed' === $slug ) {
				continue;
			}

			$out[ $slug ] = (string) $definition['label'];
		}

		return $out;
	}

	/**
	 * Whether a status belongs on the "open orders" screen, i.e. still needs work.
	 *
	 * @param string $status Status.
	 * @return bool
	 */
	public static function is_open( string $status ): bool {
		$slug = OrderStatus::normalize( $status );

		return in_array( $slug, array( 'received', 'preparing', 'ready' ), true );
	}

	/**
	 * Keeps the orders that match a status filter.
	 *
	 * The default (''), used by the kitchen screen, deliberately drops completed
	 * and cancelled orders: a cafe at 9am must not scroll through yesterday.
	 *
	 * @param array<int,array{status?:string}> $orders Orders.
	 * @param string                           $status Status slug or ''.
	 * @return array<int,array<string,mixed>>
	 */
	public static function filter( array $orders, string $status ): array {
		$status = OrderStatus::normalize( $status );
		$out    = array();

		foreach ( $orders as $order ) {
			if ( ! is_array( $order ) ) {
				continue;
			}

			$current = isset( $order['status'] ) ? (string) $order['status'] : '';

			if ( '' === $status ) {
				if ( self::is_open( $current ) ) {
					$out[] = $order;
				}

				continue;
			}

			if ( OrderStatus::normalize( $current ) === $status ) {
				$out[] = $order;
			}
		}

		return $out;
	}

	/**
	 * Newest first. Ties are broken by id so the order is stable across requests.
	 *
	 * @param array<int,array{created?:string|int,id?:int}> $orders Orders.
	 * @return array<int,array<string,mixed>>
	 */
	public static function sort( array $orders ): array {
		usort(
			$orders,
			static function ( $a, $b ): int {
				$a_time = isset( $a['created'] ) ? (int) $a['created'] : 0;
				$b_time = isset( $b['created'] ) ? (int) $b['created'] : 0;

				if ( $a_time === $b_time ) {
					return ( isset( $b['id'] ) ? (int) $b['id'] : 0 ) <=> ( isset( $a['id'] ) ? (int) $a['id'] : 0 );
				}

				return $b_time <=> $a_time;
			}
		);

		return $orders;
	}

	/**
	 * One page of orders plus the counters the screen needs.
	 *
	 * @param array<int,array<string,mixed>> $orders All orders.
	 * @param string                         $status Status filter.
	 * @param int                            $page   1-based page.
	 * @param int                            $per_page Per page.
	 * @return array{orders:array,page:int,pages:int,total:int,from:int,to:int}
	 */
	public static function page( array $orders, string $status = '', int $page = 1, int $per_page = self::PER_PAGE ): array {
		$per_page = max( 1, min( 100, $per_page ) );
		$filtered = self::sort( self::filter( $orders, $status ) );
		$total    = count( $filtered );
		$pages    = (int) max( 1, (int) ceil( $total / $per_page ) );
		$page     = max( 1, min( $pages, $page ) );
		$slice    = array_slice( $filtered, ( $page - 1 ) * $per_page, $per_page );

		return array(
			'orders' => $slice,
			'page'   => $page,
			'pages'  => $pages,
			'total'  => $total,
			'from'   => $total > 0 ? ( $page - 1 ) * $per_page + 1 : 0,
			'to'     => $total > 0 ? ( $page - 1 ) * $per_page + count( $slice ) : 0,
		);
	}

	/**
	 * Loads orders from WooCommerce in the shape the screen wants.
	 *
	 * Returns an empty array when WooCommerce is absent, which the screen turns
	 * into "install WooCommerce" rather than an error.
	 *
	 * @param string $status Status filter, '' for open orders.
	 * @param int    $limit  Upper bound.
	 * @return array<int,array<string,mixed>>
	 */
	public static function fetch( string $status = '', int $limit = 100 ): array {
		if ( ! Requirements::has_woocommerce() || ! function_exists( 'wc_get_orders' ) ) {
			return array();
		}

		$slug = OrderStatus::normalize( $status );

		$args = array(
			'limit'   => max( 1, min( 500, $limit ) ),
			'orderby' => 'date',
			'order'   => 'DESC',
			'type'    => 'shop_order',
		);

		if ( '' !== $slug ) {
			$args['status'] = array( 'wc-cp-' . $slug );
		} else {
			$args['status'] = array( 'wc-cp-received', 'wc-cp-preparing', 'wc-cp-ready' );
		}

		$orders = wc_get_orders( $args );

		if ( ! is_array( $orders ) ) {
			return array();
		}

		$out = array();

		foreach ( $orders as $order ) {
			$row = self::normalize( $order );

			if ( null !== $row ) {
				$out[] = $row;
			}
		}

		return $out;
	}

	/**
	 * Flattens a WC_Order into what the template shows.
	 *
	 * Uses duck typing and method_exists() because the exact WC_Order API differs
	 * between WooCommerce versions, and this file must never fatal on a shop that
	 * is older or newer than the one we tested.
	 *
	 * @param mixed $order WC_Order-like object.
	 * @return array<string,mixed>|null
	 */
	public static function normalize( $order ): ?array {
		if ( ! is_object( $order ) || ! method_exists( $order, 'get_id' ) ) {
			return null;
		}

		$id     = (int) $order->get_id();
		$status = method_exists( $order, 'get_status' ) ? (string) $order->get_status() : '';
		$items  = array();

		if ( method_exists( $order, 'get_items' ) ) {
			foreach ( (array) $order->get_items() as $item ) {
				if ( ! is_object( $item ) ) {
					continue;
				}

				$items[] = array(
					'name'     => method_exists( $item, 'get_name' ) ? (string) $item->get_name() : '',
					'quantity' => method_exists( $item, 'get_quantity' ) ? (int) $item->get_quantity() : 0,
					'total'    => method_exists( $item, 'get_total' ) ? (float) $item->get_total() : 0.0,
					'options'  => method_exists( $item, 'get_meta' ) ? (string) $item->get_meta( '_cp_options', true ) : '',
				);
			}
		}

		$created = method_exists( $order, 'get_date_created' ) ? $order->get_date_created() : null;
		$stamp   = is_object( $created ) && method_exists( $created, 'getTimestamp' ) ? (int) $created->getTimestamp() : 0;

		return array(
			'id'          => $id,
			'status'      => $status,
			'status_slug' => OrderStatus::normalize( $status ),
			'label'       => OrderStatus::label( $status ),
			'created'     => $stamp,
			'created_label' => $stamp > 0 ? ( function_exists( 'wp_date' ) ? (string) wp_date( 'Y-m-d H:i', $stamp ) : gmdate( 'Y-m-d H:i', $stamp ) ) : '',
			'total'       => method_exists( $order, 'get_total' ) ? (float) $order->get_total() : 0.0,
			'service'     => method_exists( $order, 'get_meta' ) ? (string) $order->get_meta( \CafePresso\CafeCore\Integrations\WooCommerce::META_SERVICE, true ) : '',
			'destination' => method_exists( $order, 'get_meta' ) ? (string) $order->get_meta( \CafePresso\CafeCore\Integrations\WooCommerce::META_DESTINATION, true ) : '',
			'customer'    => method_exists( $order, 'get_formatted_billing_full_name' ) ? (string) $order->get_formatted_billing_full_name() : '',
			'phone'       => method_exists( $order, 'get_billing_phone' ) ? (string) $order->get_billing_phone() : '',
			'note'        => method_exists( $order, 'get_meta' ) ? (string) $order->get_meta( \CafePresso\CafeCore\Integrations\WooCommerce::META_NOTE, true ) : '',
			'items'       => $items,
			'next'        => OrderStatus::next_choices( $status ),
			'edit_url'    => method_exists( $order, 'get_edit_order_url' ) ? (string) $order->get_edit_order_url() : '',
		);
	}
}
