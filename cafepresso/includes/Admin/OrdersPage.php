<?php
/**
 * Orders screen and invoice print.
 *
 * The owner's questions are "what is waiting", "what is being made", "what is
 * ready", and "can I hand this guest a receipt". The first three are one filtered
 * list with two buttons per row; the fourth is a print view that depends on
 * nothing but the order itself.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\Admin;

use CafePresso\CafeCore\Core\Capabilities;
use CafePresso\CafeCore\Core\Requirements;
use CafePresso\CafeCore\Helpers\Input;
use CafePresso\CafeCore\Helpers\Sanitizer;
use CafePresso\CafeCore\Helpers\View;
use CafePresso\CafeCore\Orders\OrderList;
use CafePresso\CafeCore\Orders\OrderStatus;
use CafePresso\CafeCore\Orders\OrderSummary;
use CafePresso\CafeCore\Orders\ServiceType;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Order list, status changes and the printable invoice.
 */
final class OrdersPage {

	const NONCE_STATUS   = 'cafecore_order_status';

	const NONCE_INVOICE  = 'cafecore_order_invoice';

	/**
	 * @return void
	 */
	public function register(): void {
		// Both handlers verify the capability and their own nonce first.
		add_action( 'admin_post_cafecore_order_status', array( $this, 'handle_status' ) ); // phpcs:ignore audit verified in handle_status().
		add_action( 'admin_post_cafecore_order_invoice', array( $this, 'handle_invoice' ) ); // phpcs:ignore audit verified in handle_invoice().
	}

	/**
	 * Moves an order to the next status.
	 *
	 * @return void
	 */
	public function handle_status(): void {
		Admin::guard( Capabilities::MANAGE_ORDERS );
		check_admin_referer( self::NONCE_STATUS );

		$order_id = Input::post_int( 'order_id', 0, PHP_INT_MAX, 0 );
		$target   = Sanitizer::key( Input::post_string( 'to_status' ) );
		$back     = add_query_arg( array( 'page' => 'cafecore-orders' ), admin_url( 'admin.php' ) );

		$result = self::transition( $order_id, $target );

		if ( ! $result['ok'] ) {
			$back = add_query_arg( 'cafecore_error', urlencode( (string) $result['message'] ), $back );
		} else {
			$back = add_query_arg( 'cafecore_saved', '1', $back );
		}

		Admin::finish( $back );
	}

	/**
	 * Applies the transition rules and writes to WooCommerce.
	 *
	 * Split out so the rules can be tested without an HTTP request: the handler is
	 * then only a thin wrapper around nonce + capability + this.
	 *
	 * @param int    $order_id Order id.
	 * @param string $target   Target status slug.
	 * @return array{ok:bool,message:string,from:string,to:string}
	 */
	public static function transition( int $order_id, string $target ): array {
		$to = OrderStatus::normalize( $target );

		if ( $order_id <= 0 || '' === $to ) {
			return array(
				'ok'      => false,
				'message' => __( 'That order or status could not be found.', 'cafepresso' ),
				'from'    => '',
				'to'      => '',
			);
		}

		if ( ! Requirements::has_woocommerce() || ! function_exists( 'wc_get_order' ) ) {
			return array(
				'ok'      => false,
				'message' => __( 'WooCommerce is not active, so orders cannot be updated.', 'cafepresso' ),
				'from'    => '',
				'to'      => $to,
			);
		}

		$order = wc_get_order( $order_id );

		if ( ! is_object( $order ) || ! method_exists( $order, 'get_status' ) ) {
			return array(
				'ok'      => false,
				'message' => __( 'That order no longer exists.', 'cafepresso' ),
				'from'    => '',
				'to'      => $to,
			);
		}

		$from = (string) $order->get_status();

		if ( ! OrderStatus::can_transition( $from, $to ) ) {
			return array(
				'ok'      => false,
				'message' => sprintf(
					/* translators: 1: current status, 2: requested status. */
					__( 'An order that is “%1$s” cannot become “%2$s”.', 'cafepresso' ),
					OrderStatus::label( $from ),
					OrderStatus::label( $to )
				),
				'from'    => OrderStatus::normalize( $from ),
				'to'      => $to,
			);
		}

		if ( method_exists( $order, 'update_status' ) ) {
			$order->update_status(
				OrderStatus::key( $to ),
				/* translators: %s: new status label. */
				sprintf( __( 'Status changed to %s from the orders screen.', 'cafepresso' ), OrderStatus::label( $to ) )
			);
		}

		/**
		 * Fires after an order changes cafe status.
		 *
		 * @param int    $order_id Order id.
		 * @param string $to       New short status.
		 * @param string $from     Previous status.
		 */
		do_action( 'cafecore/order/status', $order_id, $to, $from );

		return array(
			'ok'      => true,
			'message' => '',
			'from'    => OrderStatus::normalize( $from ),
			'to'      => $to,
		);
	}

	/**
	 * Streams a printable invoice.
	 *
	 * A plain HTML document with an inline print stylesheet: no PDF library, no
	 * extra dependency, and every browser's "print to PDF" already exists.
	 *
	 * @return void
	 */
	public function handle_invoice(): void {
		Admin::guard( Capabilities::MANAGE_ORDERS );
		check_admin_referer( self::NONCE_INVOICE );

		$order_id = Input::post_int( 'order_id', 0, PHP_INT_MAX, 0 );
		$order    = self::invoice_data( $order_id );

		if ( null === $order ) {
			wp_die(
				esc_html__( 'That order could not be found.', 'cafepresso' ),
				esc_html__( 'Order not found', 'cafepresso' ),
				array( 'response' => 404 )
			);
		}

		nocache_headers();
		header( 'Content-Type: text/html; charset=utf-8' );
		header( 'X-Content-Type-Options: nosniff' );

		// The template escapes every value itself.
		echo View::render( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- values escaped in the template.
			'admin/invoice.php',
			array(
				'order'  => $order,
				'plain'  => OrderSummary::plain_text( $order ),
				'footer' => (string) \CafePresso\CafeCore\Core\Settings::get( 'orders.invoice_footer', '' ),
			)
		);

		exit;
	}

	/**
	 * Everything the invoice and the plain-text view need, from a WC_Order.
	 *
	 * @param int $order_id Order id.
	 * @return array<string,mixed>|null
	 */
	public static function invoice_data( int $order_id ): ?array {
		$row = OrderList::normalize(
			Requirements::has_woocommerce() && function_exists( 'wc_get_order' ) ? wc_get_order( $order_id ) : null
		);

		if ( null === $row || $row['id'] <= 0 ) {
			return null;
		}

		$rows = array();

		foreach ( (array) $row['items'] as $item ) {
			$rows[] = array(
				'name'        => (string) $item['name'],
				'options'     => (string) $item['options'],
				'quantity'    => (int) $item['quantity'],
				'unit'        => (float) $item['total'],
				'total'       => (float) $item['total'],
				'total_label' => \CafePresso\CafeCore\Products\PriceResolver::format( (float) $item['total'] ),
			);
		}

		// The shop order total already includes any fee, so the subtotal is the sum
		// of the lines and the difference is the fee. Printing the total as its own
		// subtotal would make a delivery invoice add up twice.
		$subtotal = 0.0;

		foreach ( $rows as $invoice_row ) {
			$subtotal += (float) $invoice_row['total'];
		}

		$subtotal = \CafePresso\CafeCore\Helpers\Numbers::round_money( $subtotal );
		$total    = \CafePresso\CafeCore\Helpers\Numbers::round_money( (float) $row['total'] );

		$totals = array(
			'subtotal' => $subtotal,
			'fee'      => \CafePresso\CafeCore\Helpers\Numbers::round_money( max( 0.0, $total - $subtotal ) ),
			'total'    => $total,
			'service'  => (string) $row['service'],
		);

		return array(
			'reference'   => '#' . (string) $row['id'],
			'created'     => (string) $row['created_label'],
			'service'     => (string) $row['service'],
			'destination' => (string) $row['destination'],
			'customer'    => (string) $row['customer'],
			'phone'       => (string) $row['phone'],
			'note'        => (string) $row['note'],
			'status'      => (string) $row['label'],
			'rows'        => $rows,
			'totals'      => array_map(
				static function ( array $total ): array {
					return array(
						'label' => (string) $total['label'],
						'value' => (string) $total['value'],
					);
				},
				OrderSummary::totals_rows( $totals )
			),
			'business'    => (string) \CafePresso\CafeCore\Core\Settings::get( 'general.business_name', '' ),
			'address'     => (string) \CafePresso\CafeCore\Core\Settings::get( 'contact.address', '' ),
			'phone_biz'   => (string) \CafePresso\CafeCore\Core\Settings::get( 'contact.phone', '' ),
		);
	}

	/**
	 * Renders the screen.
	 *
	 * @return void
	 */
	public function render(): void {
		Admin::guard( Capabilities::MANAGE_ORDERS );

		$status = Sanitizer::key( Input::get_string( 'status' ) );
		$status = isset( OrderList::filters()[ $status ] ) ? $status : '';

		$orders = OrderList::fetch( $status );
		$page   = OrderList::page( $orders, $status, Input::get_int( 'paged', 1, PHP_INT_MAX, 1 ) );

		View::output(
			'admin/orders.php',
			array(
				'orders'        => (array) $page['orders'],
				'page'          => (int) $page['page'],
				'pages'         => (int) $page['pages'],
				'total'         => (int) $page['total'],
				'from'          => (int) $page['from'],
				'to'            => (int) $page['to'],
				'status'        => $status,
				'filters'       => OrderList::filters(),
				'woocommerce'   => Requirements::has_woocommerce(),
				'action_url'    => admin_url( 'admin-post.php' ),
				'nonce_status'  => self::NONCE_STATUS,
				'nonce_invoice' => self::NONCE_INVOICE,
				'service_labels' => ServiceType::choices(),
				'saved'         => '1' === Input::get_key( 'cafecore_saved' ),
				'error'         => Sanitizer::text( Input::get_string( 'cafecore_error' ) ),
			)
		);
	}
}
