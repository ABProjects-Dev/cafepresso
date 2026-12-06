<?php
/**
 * Renders a static preview of the checkout screen and the invoice.
 *
 * Same idea as dev/render-menu-preview.php: the templates are real, the data is
 * sample data, and the output is a standalone HTML file with the real CSS next to
 * it. Useful for reviewing a look (and for a jsdom check in CI-less environments)
 * without WordPress, a database or WooCommerce.
 *
 * Usage:  php dev/render-checkout-preview.php [output-dir]
 *         (default: dev/checkout-preview)
 *
 * @package CafePresso\DevTools
 */

declare(strict_types=1);

$root = dirname( __DIR__ );

// `require_once`: tools/check-accessibility.php renders the previews in-process.
require_once $root . '/cafepresso/tests/bootstrap.php';

use CafePresso\CafeCore\Core\Settings;
use CafePresso\CafeCore\Frontend\Checkout;
use CafePresso\CafeCore\Helpers\View;
use CafePresso\CafeCore\Orders\Cart;
use CafePresso\CafeCore\Orders\OrderSummary;
use CafePresso\CafeCore\Products\ProductMeta;

$output = $argv[1] ?? $root . '/dev/checkout-preview';

if ( ! is_dir( $output ) && ! mkdir( $output, 0755, true ) && ! is_dir( $output ) ) {
	fwrite( STDERR, "Could not create {$output}\n" );
	exit( 1 );
}

cafecore_test_reset();

Settings::update(
	array(
		'orders'  => array(
			'service_delivery' => true,
			'delivery_fee'     => 25000.0,
			'min_order'        => 100000.0,
			'thank_you_note'   => 'We will see you soon.',
			'invoice_footer'   => 'Thank you — tax included.',
		),
		'contact' => array( 'whatsapp' => '+98 912 345 6789' ),
		'general' => array( 'business_name' => 'Kafé Neshiman' ),
	)
);

$product = cafecore_test_product(
	array(
		ProductMeta::PRICE         => 50000.0,
		ProductMeta::STOCK         => ProductMeta::STOCK_IN,
		ProductMeta::OPTION_GROUPS => array(
			array(
				'id'           => 'size',
				'title'        => 'Size',
				'selection'    => 'single',
				'required'     => false,
				'min_selected' => 0,
				'max_selected' => 1,
				'options'      => array(
					array( 'id' => 's', 'label' => 'Small', 'price_delta' => 0.0, 'is_default' => true, 'is_active' => true ),
					array( 'id' => 'l', 'label' => 'Large', 'price_delta' => 9000.0, 'is_default' => false, 'is_active' => true ),
				),
			),
		),
	),
	'publish',
	'Flat white'
);

Cart::add( $product, array( 'l' ), 2 );
Cart::set_service( 'delivery' );

$checkout = ( new Checkout() )->render();
$cart     = Cart::totals();

$invoice = array(
	'reference'   => '#1042',
	'created'     => '2026-12-05 09:15',
	'service'     => (string) $cart['service'],
	'destination' => '12 Main St, Tehran',
	'customer'    => 'Sara Ahmadi',
	'phone'       => '09123456789',
	'note'        => 'Please ring the bell',
	'status'      => 'Received',
	'business'    => 'Kafé Neshiman',
	'address'     => '1 Valiasr St',
	'phone_biz'   => '021 8800 0000',
	'rows'        => OrderSummary::rows( Cart::lines() ),
	'totals'      => array_map(
		static function ( array $row ): array {
			return array( 'label' => $row['label'], 'value' => $row['value'] );
		},
		OrderSummary::totals_rows( $cart )
	),
);

$files = array(
	'checkout.html' => '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8">'
		. '<meta name="viewport" content="width=device-width, initial-scale=1">'
		. '<title>Checkout preview</title><link rel="stylesheet" href="frontend.css">'
		. '<style>body{margin:0;padding:24px;background:#faf7f2;font-family:system-ui,sans-serif}</style>'
		. '</head><body>' . $checkout . '</body></html>',
	'invoice.html'  => View::render(
		'admin/invoice.php',
		array(
			'order'  => $invoice,
			'plain'  => OrderSummary::plain_text( $invoice ),
			'footer' => 'Thank you — tax included.',
		)
	),
	'order.txt'     => OrderSummary::plain_text( $invoice ),
);

foreach ( $files as $name => $contents ) {
	file_put_contents( $output . '/' . $name, $contents );
}

copy( $root . '/cafepresso/assets/css/frontend.css', $output . '/frontend.css' );

echo "Wrote checkout.html, invoice.html, order.txt and frontend.css to {$output}\n";
