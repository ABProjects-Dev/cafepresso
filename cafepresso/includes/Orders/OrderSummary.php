<?php
/**
 * Invoice rows and the WhatsApp order message.
 *
 * Both are plain string work over an already-priced order, so they are built here
 * from arrays rather than from a WC_Order: that keeps the invoice printable when
 * WooCommerce is briefly deactivated, and lets the formatting be unit-tested.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\Orders;

use CafePresso\CafeCore\Core\Settings;
use CafePresso\CafeCore\Helpers\Numbers;
use CafePresso\CafeCore\Helpers\Sanitizer;
use CafePresso\CafeCore\Products\PriceResolver;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders the human-facing views of an order.
 */
final class OrderSummary {

	/**
	 * Item rows for the invoice and the admin order screen.
	 *
	 * @param array<int,array<string,mixed>> $lines Priced cart lines.
	 * @return array<int,array{name:string,options:string,quantity:int,unit:float,total:float}>
	 */
	public static function rows( array $lines ): array {
		$rows = array();

		foreach ( $lines as $line ) {
			if ( ! is_array( $line ) ) {
				continue;
			}

			$labels = array();

			foreach ( (array) ( isset( $line['selections'] ) ? $line['selections'] : array() ) as $selection ) {
				if ( is_array( $selection ) && isset( $selection['label'] ) && '' !== (string) $selection['label'] ) {
					$labels[] = (string) $selection['label'];
				}
			}

			$rows[] = array(
				'name'     => isset( $line['product'] ) ? (string) $line['product'] : '',
				'options'  => implode( ', ', $labels ),
				'quantity' => isset( $line['quantity'] ) ? (int) $line['quantity'] : 0,
				'unit'     => isset( $line['unit'] ) ? (float) $line['unit'] : 0.0,
				'total'    => isset( $line['total'] ) ? (float) $line['total'] : 0.0,
			);
		}

		return $rows;
	}

	/**
	 * The single name a shop line should carry: product plus its options, because
	 * the picker, the invoice and the kitchen ticket must agree on one string.
	 *
	 * @param string   $name   Product name.
	 * @param string[] $labels Option labels.
	 * @return string
	 */
	public static function line_name( string $name, array $labels ): string {
		$labels = array_values( array_filter( array_map( 'trim', array_map( 'strval', $labels ) ), 'strlen' ) );
		$name   = trim( $name );

		if ( ! $labels ) {
			return $name;
		}

		return $name . ' (' . implode( ', ', $labels ) . ')';
	}

	/**
	 * Totals block for an invoice.
	 *
	 * @param array{count?:int,quantity?:int,subtotal?:float,fee?:float,total?:float,service?:string,minimum?:float} $totals Cart totals.
	 * @return array<int,array{label:string,value:string,strong:bool}>
	 */
	public static function totals_rows( array $totals ): array {
		$service = isset( $totals['service'] ) ? (string) $totals['service'] : ServiceType::DINE_IN;
		$fee     = isset( $totals['fee'] ) ? (float) $totals['fee'] : 0.0;

		$rows = array(
			array(
				'label'  => __( 'Subtotal', 'cafepresso' ),
				'value'  => PriceResolver::format( isset( $totals['subtotal'] ) ? (float) $totals['subtotal'] : 0.0 ),
				'strong' => false,
			),
		);

		if ( $fee > 0 ) {
			$rows[] = array(
				'label'  => sprintf(
					/* translators: %s: service type label. */
					__( '%s fee', 'cafepresso' ),
					ServiceType::label( $service )
				),
				'value'  => PriceResolver::format( $fee ),
				'strong' => false,
			);
		}

		$rows[] = array(
			'label'  => __( 'Total', 'cafepresso' ),
			'value'  => PriceResolver::format( isset( $totals['total'] ) ? (float) $totals['total'] : 0.0 ),
			'strong' => true,
		);

		return $rows;
	}

	/**
	 * Plain-text invoice body, used by the print view and by the WhatsApp message.
	 *
	 * Deliberately ASCII-free of markup: it is the same text on a thermal printer,
	 * in WhatsApp, and inside an <pre>.
	 *
	 * @param array<string,mixed> $order {reference,created,service,destination,customer,phone,note,rows,totals}.
	 * @return string
	 */
	public static function plain_text( array $order ): string {
		$lines = array();

		$lines[] = (string) Settings::get( 'general.business_name', '' );
		$lines[] = __( 'Order', 'cafepresso' ) . ': ' . ( isset( $order['reference'] ) ? (string) $order['reference'] : '' );
		$lines[] = __( 'Date', 'cafepresso' ) . ': ' . ( isset( $order['created'] ) ? (string) $order['created'] : '' );
		$lines[] = __( 'Service', 'cafepresso' ) . ': ' . ServiceType::label( isset( $order['service'] ) ? (string) $order['service'] : ServiceType::DINE_IN );
		$lines[] = __( 'Where', 'cafepresso' ) . ': ' . ( isset( $order['destination'] ) ? (string) $order['destination'] : '' );
		$lines[] = __( 'Name', 'cafepresso' ) . ': ' . ( isset( $order['customer'] ) ? (string) $order['customer'] : '' );
		$lines[] = __( 'Phone', 'cafepresso' ) . ': ' . ( isset( $order['phone'] ) ? (string) $order['phone'] : '' );
		$lines[] = str_repeat( '-', 32 );

		foreach ( (array) ( isset( $order['rows'] ) ? $order['rows'] : array() ) as $row ) {
			$line = (int) $row['quantity'] . ' x ' . self::clean( (string) $row['name'] );

			if ( '' !== (string) $row['options'] ) {
				$line .= ' (' . (string) $row['options'] . ')';
			}

			$lines[] = $line;
			$lines[] = str_repeat( ' ', 2 ) . ( isset( $row['total_label'] ) ? (string) $row['total_label'] : PriceResolver::format( (float) $row['total'] ) );
		}

		$lines[] = str_repeat( '-', 32 );

		foreach ( (array) ( isset( $order['totals'] ) ? $order['totals'] : array() ) as $row ) {
			$lines[] = (string) $row['label'] . ': ' . (string) $row['value'];
		}

		if ( isset( $order['note'] ) && '' !== (string) $order['note'] ) {
			$lines[] = str_repeat( '-', 32 );
			$lines[] = __( 'Note', 'cafepresso' ) . ': ' . (string) $order['note'];
		}

		$footer = (string) Settings::get( 'orders.invoice_footer', '' );

		if ( '' !== $footer ) {
			$lines[] = str_repeat( '-', 32 );
			$lines[] = $footer;
		}

		return implode( "\n", array_filter( array_map( 'trim', $lines ), 'strlen' ) ) . "\n";
	}

	/**
	 * `https://wa.me/<number>?text=…` for sending an order to the cafe.
	 *
	 * Returns '' when no WhatsApp number is configured, so callers can hide the
	 * button instead of rendering a dead link.
	 *
	 * @param array<string,mixed> $order Same shape as plain_text().
	 * @param string              $number Destination number (any human format).
	 * @return string
	 */
	public static function whatsapp_link( array $order, string $number ): string {
		$to = Sanitizer::whatsapp( $number );

		if ( '' === $to ) {
			return '';
		}

		$text = self::plain_text( $order );

		if ( function_exists( 'mb_substr' ) ) {
			$text = mb_substr( $text, 0, 1800, 'UTF-8' );
		}

		return 'https://wa.me/' . $to . '?text=' . rawurlencode( $text );
	}

	/**
	 * Strips control characters, which would corrupt a receipt and a WhatsApp
	 * message alike (a form feed inside a product name, for instance).
	 *
	 * @param string $text Raw text.
	 * @return string
	 */
	public static function clean( string $text ): string {
		return trim( (string) preg_replace( '/[\x00-\x1F\x7F]+/', ' ', $text ) );
	}

	/**
	 * Formats money the way the rest of the plugin does, for templates.
	 *
	 * @param float $amount Amount.
	 * @return string
	 */
	public static function money( float $amount ): string {
		return Numbers::money( $amount );
	}
}
