<?php
/**
 * Orders: service types, cart lines, cart, statuses, checkout validation.
 *
 * These are the tests that protect the till in Phase 4. Every one of them works
 * without WooCommerce: the money rules and the flow rules are plain PHP by design,
 * so they can be exercised here and the shop only ever sees already-validated data.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

use CafePresso\CafeCore\Core\Settings;
use CafePresso\CafeCore\Orders\Cart;
use CafePresso\CafeCore\Orders\CartLine;
use CafePresso\CafeCore\Orders\CheckoutRequest;
use CafePresso\CafeCore\Orders\OrderList;
use CafePresso\CafeCore\Orders\OrderStatus;
use CafePresso\CafeCore\Orders\OrderSummary;
use CafePresso\CafeCore\Orders\ServiceType;
use CafePresso\CafeCore\Products\ProductMeta;

/**
 * A product the cart tests can order: 50,000 base, an optional size and extras.
 *
 * @param array<string,mixed> $meta Extra meta overrides.
 * @return int
 */
function cafecore_orderable_product( array $meta = array() ): int {
	return cafecore_test_product(
		array_merge(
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
							array( 'id' => 'small', 'label' => 'Small', 'price_delta' => 0.0, 'is_default' => true, 'is_active' => true ),
							array( 'id' => 'large', 'label' => 'Large', 'price_delta' => 9000.0, 'is_default' => false, 'is_active' => true ),
						),
					),
					array(
						'id'           => 'extras',
						'title'        => 'Extras',
						'selection'    => 'multiple',
						'required'     => false,
						'min_selected' => 0,
						'max_selected' => 2,
						'options'      => array(
							array( 'id' => 'shot', 'label' => 'Extra shot', 'price_delta' => 8000.0, 'is_default' => false, 'is_active' => true ),
							array( 'id' => 'syrup', 'label' => 'Syrup', 'price_delta' => 6000.0, 'is_default' => false, 'is_active' => true ),
						),
					),
				),
			),
			$meta
		),
		'publish',
		'Flat white'
	);
}

/**
 * @return void
 */
function cafecore_reset_cart(): void {
	Cart::clear();
}

/* -------------------------------------------------------------------------
 * ServiceType
 * ---------------------------------------------------------------------- */

test( 'ServiceType: delivery is off by default, dine-in is the fallback', function () {
	cafecore_test_reset();

	Assert::same( array( ServiceType::DINE_IN, ServiceType::PICKUP ), ServiceType::enabled() );
	Assert::same( ServiceType::DINE_IN, ServiceType::sanitize( 'delivery' ), 'a disabled type collapses to an enabled one' );
	Assert::same( ServiceType::DINE_IN, ServiceType::sanitize( 'nonsense' ) );
} );

test( 'ServiceType: a site with every switch off still offers one service', function () {
	cafecore_test_reset();

	Settings::update(
		array(
			'orders' => array(
				'service_dine_in'  => false,
				'service_pickup'   => false,
				'service_delivery' => false,
			),
		)
	);

	Assert::same( array( ServiceType::DINE_IN ), ServiceType::enabled(), 'never an empty list' );
} );

test( 'ServiceType: the delivery fee only applies to delivery', function () {
	cafecore_test_reset();

	Settings::update(
		array(
			'orders' => array(
				'service_delivery' => true,
				'delivery_fee'     => 25000.0,
			),
		)
	);

	Assert::same( 25000.0, ServiceType::fee( ServiceType::DELIVERY ) );
	Assert::same( 0.0, ServiceType::fee( ServiceType::PICKUP ) );
	Assert::same( 0.0, ServiceType::fee( ServiceType::DINE_IN ) );
} );

test( 'ServiceType: the minimum order never applies to a guest at a table', function () {
	cafecore_test_reset();

	Settings::update( array( 'orders' => array( 'min_order' => 100000.0 ) ) );

	Assert::same( 0.0, ServiceType::minimum( ServiceType::DINE_IN ), 'one espresso at a table is a valid order' );
	Assert::same( 100000.0, ServiceType::minimum( ServiceType::PICKUP ) );

	$ok   = ServiceType::validate( ServiceType::DINE_IN, 50000.0 );
	$fail = ServiceType::validate( ServiceType::PICKUP, 50000.0 );

	Assert::true( $ok['ok'] );
	Assert::false( $fail['ok'] );
	Assert::same( 'min_order', $fail['code'] );
	Assert::contains( '100,000', $fail['message'] );
} );

test( 'ServiceType: the minimum is inclusive', function () {
	cafecore_test_reset();

	Settings::update( array( 'orders' => array( 'min_order' => 50000.0 ) ) );

	Assert::true( ServiceType::validate( ServiceType::PICKUP, 50000.0 )['ok'], 'exactly the minimum is allowed' );
	Assert::false( ServiceType::validate( ServiceType::PICKUP, 49999.0 )['ok'] );
} );

/* -------------------------------------------------------------------------
 * CartLine
 * ---------------------------------------------------------------------- */

test( 'CartLine: the price comes from the server, never from the request', function () {
	cafecore_test_reset();
	$product = cafecore_orderable_product();

	$line = CartLine::resolve( $product, array( 'large', 'shot' ), 2 );

	Assert::true( $line['ok'] );
	Assert::same( 67000.0, $line['unit'], '50,000 + 9,000 large + 8,000 shot' );
	Assert::same( 134000.0, $line['total'] );
	Assert::same( 2, $line['quantity'] );
	Assert::same( 'Flat white', $line['product'] );
} );

test( 'CartLine: quantity is clamped and garbage ids are rejected', function () {
	cafecore_test_reset();
	$product = cafecore_orderable_product();

	$line = CartLine::resolve( $product, array(), 500 );

	Assert::same( 99, $line['quantity'], 'clamped to the maximum' );

	$bad = CartLine::resolve( 0, array(), 1 );

	Assert::false( $bad['ok'] );
	Assert::same( 'invalid_product', $bad['code'] );
	Assert::same( 0, $bad['quantity'] );
} );

test( 'CartLine: an unavailable product cannot be ordered', function () {
	cafecore_test_reset();

	$product = cafecore_orderable_product( array( ProductMeta::STOCK => ProductMeta::STOCK_OUT ) );

	$line = CartLine::resolve( $product, array(), 1 );

	Assert::false( $line['ok'] );
	Assert::same( 'out_of_stock', $line['code'] );
} );

test( 'CartLine: an unknown option is refused instead of ignored', function () {
	cafecore_test_reset();
	$product = cafecore_orderable_product();

	$line = CartLine::resolve( $product, array( 'not-an-option' ), 1 );

	Assert::false( $line['ok'] );
	Assert::same( 'invalid_option', $line['code'] );
} );

test( 'CartLine: the signature ignores option order but keeps the service type', function () {
	cafecore_test_reset();
	$product = cafecore_orderable_product();

	$a = CartLine::resolve( $product, array( 'large', 'shot' ), 1, ServiceType::DINE_IN );
	$b = CartLine::resolve( $product, array( 'shot', 'large' ), 1, ServiceType::DINE_IN );
	$c = CartLine::resolve( $product, array( 'shot', 'large' ), 1, ServiceType::PICKUP );

	Assert::same( $a['signature'], $b['signature'] );
	Assert::false( $a['signature'] === $c['signature'], 'the delivery rules make it a different line' );
	Assert::same( 32, strlen( $a['signature'] ) );
} );

test( 'CartLine: option ids are read from lists, strings and group keys', function () {
	Assert::same( array( 'a', 'b' ), CartLine::option_ids( array( 'a', 'b' ) ) );
	Assert::same( array( 'a', 'b' ), CartLine::option_ids( 'a, b' ) );
	Assert::same( array( 'x' ), CartLine::option_ids( array( 'size' => 'x' ) ), 'group => option form' );
	Assert::same( array( 'a' ), CartLine::option_ids( array( 'a', 'a' ) ), 'duplicates collapse' );
	Assert::same( array(), CartLine::option_ids( null ) );
	Assert::same( array( 'ab' ), CartLine::option_ids( array( 'A B!' ) ), 'keys are normalised' );
} );

test( 'CartLine: checkout totals add the fee, and only the fee', function () {
	cafecore_test_reset();

	Settings::update(
		array(
			'orders' => array(
				'service_delivery' => true,
				'delivery_fee'     => 25000.0,
			),
		)
	);

	$delivery = CartLine::checkout_totals( 100000.0, ServiceType::DELIVERY );
	$pickup   = CartLine::checkout_totals( 100000.0, ServiceType::PICKUP );

	Assert::same( 25000.0, $delivery['fee'] );
	Assert::same( 125000.0, $delivery['total'] );
	Assert::same( 100000.0, $pickup['total'] );
} );

/* -------------------------------------------------------------------------
 * Cart
 * ---------------------------------------------------------------------- */

test( 'Cart: adding twice merges the line and re-prices it', function () {
	cafecore_test_reset();
	cafecore_reset_cart();

	$product = cafecore_orderable_product();

	$first  = Cart::add( $product, array( 'large' ), 1 );
	$second = Cart::add( $product, array( 'large' ), 2 );

	Assert::true( $first['ok'] );
	Assert::true( $second['ok'] );
	Assert::same( 1, $second['count'], 'one row, not two' );

	$lines = Cart::lines();

	Assert::same( 1, count( $lines ) );
	Assert::same( 3, $lines[0]['quantity'] );
	Assert::same( 59000.0, $lines[0]['unit'] );
	Assert::same( 177000.0, $lines[0]['total'], 'the merged line is priced for three' );
} );

test( 'Cart: a different option set is a different line', function () {
	cafecore_test_reset();
	cafecore_reset_cart();

	$product = cafecore_orderable_product();

	Cart::add( $product, array( 'large' ), 1 );
	Cart::add( $product, array(), 1 );

	Assert::same( 2, count( Cart::lines() ) );
	Assert::same( 2, Cart::totals()['quantity'] );
} );

test( 'Cart: an unavailable item stays visible and fails checkout', function () {
	cafecore_test_reset();
	cafecore_reset_cart();

	$product = cafecore_orderable_product();

	Cart::add( $product, array(), 1 );

	// The owner sells out while the guest is still browsing.
	update_post_meta( $product, ProductMeta::STOCK, ProductMeta::STOCK_OUT );

	$lines = Cart::lines();

	Assert::same( 1, count( $lines ), 'the guest can still see what they chose' );
	Assert::false( $lines[0]['ok'] );
	Assert::same( 'out_of_stock', $lines[0]['code'] );

	$checkout = Cart::checkout();

	Assert::false( $checkout['ok'] );
	Assert::same( 'out_of_stock', $checkout['code'] );
} );

test( 'Cart: update to zero removes, update to a number re-prices', function () {
	cafecore_test_reset();
	cafecore_reset_cart();

	$product = cafecore_orderable_product();
	$added   = Cart::add( $product, array(), 1 );
	$line    = $added['line'];

	$updated = Cart::update( (string) $line['signature'], 4 );

	Assert::true( $updated['ok'] );
	Assert::same( 4, Cart::lines()[0]['quantity'] );
	Assert::same( 200000.0, Cart::totals()['subtotal'] );

	$removed = Cart::update( (string) $line['signature'], 0 );

	Assert::true( $removed['ok'] );
	Assert::same( 0, $removed['count'] );
	Assert::same( array(), Cart::lines() );
} );

test( 'Cart: removing an unknown line is an error, not a silent success', function () {
	cafecore_test_reset();
	cafecore_reset_cart();

	$result = Cart::remove( 'deadbeefdeadbeefdeadbeefdeadbeef' );

	Assert::false( $result['ok'] );
	Assert::same( 'invalid_line', $result['code'] );
} );

test( 'Cart: checkout refuses without WooCommerce and says why', function () {
	cafecore_test_reset();
	cafecore_reset_cart();

	$product = cafecore_orderable_product();

	Cart::add( $product, array(), 1 );

	$checkout = Cart::checkout();

	Assert::false( $checkout['ok'] );
	Assert::same( 'woocommerce_missing', $checkout['code'] );
	Assert::contains( 'counter', $checkout['message'] );
} );

test( 'Cart: checkout refuses an empty order', function () {
	cafecore_test_reset();
	cafecore_reset_cart();

	Assert::false( Cart::checkout()['ok'] );
} );

test( 'Cart: the service type survives a change and re-prices the fee', function () {
	cafecore_test_reset();
	cafecore_reset_cart();

	Settings::update(
		array(
			'orders' => array(
				'service_delivery' => true,
				'delivery_fee'     => 25000.0,
			),
		)
	);

	Cart::add( cafecore_orderable_product(), array(), 1 );

	Assert::same( ServiceType::DINE_IN, Cart::totals()['service'] );
	Assert::same( 50000.0, Cart::totals()['total'] );

	Assert::same( ServiceType::DELIVERY, Cart::set_service( 'delivery' ) );
	Assert::same( 75000.0, Cart::totals()['total'] );
	Assert::same( 25000.0, Cart::totals()['fee'] );
} );

/* -------------------------------------------------------------------------
 * OrderStatus
 * ---------------------------------------------------------------------- */

test( 'OrderStatus: keys round-trip through every accepted spelling', function () {
	Assert::same( 'preparing', OrderStatus::normalize( 'preparing' ) );
	Assert::same( 'preparing', OrderStatus::normalize( 'cp-preparing' ) );
	Assert::same( 'preparing', OrderStatus::normalize( 'wc-cp-preparing' ) );
	Assert::same( 'preparing', OrderStatus::normalize( ' WC-CP-Preparing ' ) );
	Assert::same( '', OrderStatus::normalize( 'processing' ) );
	Assert::same( 'wc-cp-ready', OrderStatus::key( 'ready' ) );
	Assert::same( '', OrderStatus::key( 'nope' ) );
} );

test( 'OrderStatus: the kitchen flow only moves forward, except when it does not', function () {
	Assert::true( OrderStatus::can_transition( 'received', 'preparing' ) );
	Assert::true( OrderStatus::can_transition( 'preparing', 'ready' ) );
	Assert::true( OrderStatus::can_transition( 'ready', 'completed' ) );
	Assert::false( OrderStatus::can_transition( 'received', 'completed' ), 'no skipping the kitchen' );
	Assert::false( OrderStatus::can_transition( 'received', 'received' ), 'no no-op writes' );
	Assert::true( OrderStatus::can_transition( 'preparing', 'received' ), 'an undo is allowed one step back' );
	Assert::true( OrderStatus::can_transition( 'completed', 'ready' ), 'a mistaken completion can be reopened' );
	Assert::true( OrderStatus::can_transition( 'ready', 'cancelled' ) );
	Assert::false( OrderStatus::can_transition( 'cancelled', 'ready' ), 'a cancelled order is not silently revived' );
	Assert::true( OrderStatus::can_transition( 'pending', 'preparing' ), 'a pending shop order may enter the flow' );
	Assert::false( OrderStatus::can_transition( 'pending', 'received' ) );
} );

test( 'OrderStatus: next choices are exactly the legal moves', function () {
	$ready  = array_keys( OrderStatus::next_choices( 'ready' ) );
	$cancel = array_keys( OrderStatus::next_choices( 'cancelled' ) );

	sort( $ready );

	Assert::same( array( 'cancelled', 'completed', 'preparing' ), $ready, 'open, done, undo' );
	Assert::same( array( 'received' ), $cancel, 'only an explicit revival' );
} );

test( 'OrderStatus: labels are human for our statuses and for WooCommerce ones', function () {
	Assert::same( 'Ready', OrderStatus::label( 'wc-cp-ready' ) );
	Assert::same( 'Processing', OrderStatus::label( 'wc-processing' ) );
	Assert::same( 'Processing', OrderStatus::label( 'processing' ) );
	Assert::same( 'weird-status', OrderStatus::label( 'weird-status' ), 'an unknown status is shown as-is, never hidden' );
} );

test( 'OrderStatus: the dropdown keeps core statuses and appends ours', function () {
	$page = new OrderStatus();

	$out = $page->add_to_dropdown( array( 'wc-pending' => 'Pending', 'wc-completed' => 'Completed' ) );

	Assert::true( isset( $out['wc-pending'] ) );
	Assert::same( 'Received', $out['wc-cp-received'] );
	Assert::same( 'Cancelled', $out['wc-cp-cancelled'] );
	Assert::same( 7, count( $out ) );
} );

/* -------------------------------------------------------------------------
 * CheckoutRequest
 * ---------------------------------------------------------------------- */

test( 'CheckoutRequest: a name and a reachable phone are the whole requirement', function () {
	cafecore_test_reset();

	$result = CheckoutRequest::validate(
		array(
			'name'  => '  Sara  ',
			'phone' => '+98 912 345 6789',
		),
		ServiceType::PICKUP
	);

	Assert::true( $result['ok'] );
	Assert::same( 'Sara', $result['data']['name'] );
	Assert::same( '09123456789', $result['data']['phone'], 'stored in one canonical form' );
} );

test( 'CheckoutRequest: delivery needs an address, dine-in does not', function () {
	cafecore_test_reset();

	$base = array(
		'name'  => 'Sara',
		'phone' => '09123456789',
	);

	Settings::update( array( 'orders' => array( 'service_delivery' => true ) ) );

	$delivery = CheckoutRequest::validate( $base, ServiceType::DELIVERY );

	Assert::false( $delivery['ok'] );
	Assert::true( isset( $delivery['errors']['address'] ) );

	$dine = CheckoutRequest::validate( $base, ServiceType::DINE_IN );

	Assert::true( $dine['ok'] );
} );

test( 'CheckoutRequest: a typed-in broken email is an error, an absent one is fine', function () {
	cafecore_test_reset();

	$base = array(
		'name'  => 'Sara',
		'phone' => '09123456789',
	);

	Assert::true( CheckoutRequest::validate( $base, ServiceType::PICKUP )['ok'] );

	$broken = CheckoutRequest::validate( array_merge( $base, array( 'email' => 'not-an-email' ) ), ServiceType::PICKUP );

	Assert::false( $broken['ok'] );
	Assert::true( isset( $broken['errors']['email'] ) );
} );

test( 'CheckoutRequest: markup in the name and the note is stripped, not stored', function () {
	cafecore_test_reset();

	$result = CheckoutRequest::validate(
		array(
			'name'  => '<script>alert(1)</script>Sara',
			'phone' => '09123456789',
			'note'  => '<b>extra hot</b> please',
		),
		ServiceType::PICKUP
	);

	Assert::true( $result['ok'] );
	Assert::false( false !== strpos( $result['data']['name'], '<' ), 'no tags in the name' );
	Assert::false( false !== strpos( $result['data']['note'], '<b>' ), 'no tags in the note' );
	Assert::contains( 'extra hot', $result['data']['note'] );
} );

test( 'CheckoutRequest: long input is truncated at the documented limits', function () {
	cafecore_test_reset();

	$result = CheckoutRequest::validate(
		array(
			'name'    => str_repeat( 'a', 500 ),
			'phone'   => '09123456789',
			'address' => str_repeat( 'b', 500 ),
			'note'    => str_repeat( 'c', 900 ),
			'table'   => str_repeat( '7', 40 ),
		),
		ServiceType::DINE_IN
	);

	// Exactly at the limit, and not a character more: these are stored values,
	// so nothing is appended to say "this was cut".
	Assert::same( CheckoutRequest::MAX_NAME, mb_strlen( $result['data']['name'], 'UTF-8' ) );
	Assert::same( CheckoutRequest::MAX_ADDRESS, mb_strlen( $result['data']['address'], 'UTF-8' ) );
	Assert::same( CheckoutRequest::MAX_NOTE, mb_strlen( $result['data']['note'], 'UTF-8' ) );
	Assert::same( 20, mb_strlen( $result['data']['table'], 'UTF-8' ) );
	Assert::false( false !== strpos( $result['data']['table'], '…' ), 'a table code stays a table code' );

	// Short input is left alone.
	$short = CheckoutRequest::validate( array( 'name' => 'Sara', 'phone' => '09123456789' ), ServiceType::PICKUP );

	Assert::same( 'Sara', $short['data']['name'] );
} );

test( 'CheckoutRequest: the destination line describes where the order goes', function () {
	Assert::same( 'Table 4', CheckoutRequest::destination( array( 'table' => '4' ), ServiceType::DINE_IN ) );
	Assert::same( 'At the table', CheckoutRequest::destination( array(), ServiceType::DINE_IN ) );
	Assert::same( 'At the counter', CheckoutRequest::destination( array(), ServiceType::PICKUP ) );
	Assert::same( '12 Main St', CheckoutRequest::destination( array( 'address' => '12 Main St' ), ServiceType::DELIVERY ) );
} );

/* -------------------------------------------------------------------------
 * OrderSummary
 * ---------------------------------------------------------------------- */

test( 'OrderSummary: invoice rows carry the options as one line', function () {
	$rows = OrderSummary::rows(
		array(
			array(
				'product'    => 'Flat white',
				'quantity'   => 2,
				'unit'       => 59000.0,
				'total'      => 118000.0,
				'selections' => array(
					array( 'option_id' => 'large', 'label' => 'Large' ),
					array( 'option_id' => 'shot', 'label' => 'Extra shot' ),
				),
			),
		)
	);

	Assert::same( 1, count( $rows ) );
	Assert::same( 'Large, Extra shot', $rows[0]['options'] );
	Assert::same( 118000.0, $rows[0]['total'] );
} );

test( 'OrderSummary: a shop line name is product plus options', function () {
	Assert::same( 'Espresso', OrderSummary::line_name( 'Espresso', array() ) );
	Assert::same( 'Espresso (Double, Oat)', OrderSummary::line_name( 'Espresso', array( 'Double', 'Oat' ) ) );
	Assert::same( 'Espresso', OrderSummary::line_name( 'Espresso', array( '', '  ' ) ) );
} );

test( 'OrderSummary: totals show a fee row only when there is a fee', function () {
	cafecore_test_reset();

	$plain = OrderSummary::totals_rows( array( 'subtotal' => 50000.0, 'fee' => 0.0, 'total' => 50000.0 ) );
	$fee   = OrderSummary::totals_rows(
		array(
			'subtotal' => 50000.0,
			'fee'      => 25000.0,
			'total'    => 75000.0,
			'service'  => ServiceType::DELIVERY,
		)
	);

	Assert::same( 2, count( $plain ) );
	Assert::same( 3, count( $fee ) );
	Assert::true( $fee[2]['strong'] );
	Assert::contains( 'Delivery', $fee[1]['label'] );
} );

test( 'OrderSummary: the plain-text invoice is one printable block and never empty', function () {
	cafecore_test_reset();

	$text = OrderSummary::plain_text(
		array(
			'reference'   => '#1042',
			'created'     => '2026-12-05 09:15',
			'service'     => ServiceType::PICKUP,
			'destination' => 'At the counter',
			'customer'    => 'Sara',
			'phone'       => '09123456789',
			'note'        => '',
			'rows'        => array(
				array( 'name' => "Sara's flat\nwhite", 'options' => 'Large', 'quantity' => 1, 'total' => 59000.0 ),
			),
			'totals'      => array(
				array( 'label' => 'Total', 'value' => '59,000' ),
			),
		)
	);

	Assert::contains( '#1042', $text );
	Assert::contains( '1 x Sara', $text );
	Assert::false( false !== strpos( $text, "\n\nwhite" ), 'control characters are stripped from the item name' );
	Assert::contains( 'Total: 59,000', $text );
	Assert::same( "\n", substr( $text, -1 ) );
} );

/* -------------------------------------------------------------------------
 * OrderList
 * ---------------------------------------------------------------------- */

/**
 * @return array<int,array<string,mixed>>
 */
function cafecore_order_fixtures(): array {
	return array(
		array( 'id' => 1, 'status' => 'wc-cp-received', 'created' => 1000, 'total' => 30000.0 ),
		array( 'id' => 2, 'status' => 'wc-cp-preparing', 'created' => 2000, 'total' => 40000.0 ),
		array( 'id' => 3, 'status' => 'wc-cp-ready', 'created' => 3000, 'total' => 50000.0 ),
		array( 'id' => 4, 'status' => 'wc-cp-completed', 'created' => 4000, 'total' => 60000.0 ),
		array( 'id' => 5, 'status' => 'wc-cp-cancelled', 'created' => 5000, 'total' => 70000.0 ),
		array( 'id' => 6, 'status' => 'wc-processing', 'created' => 6000, 'total' => 80000.0 ),
	);
}

test( 'OrderList: the default view is open work only', function () {
	cafecore_test_reset();

	$open = OrderList::filter( cafecore_order_fixtures(), '' );

	Assert::same( 3, count( $open ) );
	Assert::same( array( 1, 2, 3 ), array_column( $open, 'id' ), 'completed, cancelled and foreign statuses are hidden' );
} );

test( 'OrderList: a status filter matches every spelling', function () {
	cafecore_test_reset();

	Assert::same( 1, count( OrderList::filter( cafecore_order_fixtures(), 'preparing' ) ) );
	Assert::same( 1, count( OrderList::filter( cafecore_order_fixtures(), 'cp-ready' ) ) );
	Assert::same( 1, count( OrderList::filter( cafecore_order_fixtures(), 'completed' ) ), 'a completed filter finds the completed order' );
	Assert::same( 1, count( OrderList::filter( cafecore_order_fixtures(), 'cancelled' ) ) );
} );

test( 'OrderList: newest first, with a stable tie-break', function () {
	$sorted = OrderList::sort(
		array(
			array( 'id' => 1, 'created' => 100 ),
			array( 'id' => 3, 'created' => 300 ),
			array( 'id' => 2, 'created' => 100 ),
		)
	);

	Assert::same( array( 3, 2, 1 ), array_column( $sorted, 'id' ) );
} );

test( 'OrderList: paging clamps out-of-range pages and reports the window', function () {
	cafecore_test_reset();

	$orders = array();

	for ( $i = 1; $i <= 45; $i++ ) {
		$orders[] = array( 'id' => $i, 'status' => 'wc-cp-received', 'created' => $i );
	}

	$first  = OrderList::page( $orders, '', 1, 20 );
	$last   = OrderList::page( $orders, '', 3, 20 );
	$tooFar = OrderList::page( $orders, '', 99, 20 );

	Assert::same( 3, $first['pages'] );
	Assert::same( 45, $first['total'] );
	Assert::same( 1, $first['from'] );
	Assert::same( 20, $first['to'] );
	Assert::same( 5, count( $last['orders'] ) );
	Assert::same( 3, $tooFar['page'], 'a stale link lands on the last page, not on nothing' );
} );

test( 'OrderList: nothing to show is a clean empty page, not an error', function () {
	cafecore_test_reset();

	$page = OrderList::page( array(), '' );

	Assert::same( array(), $page['orders'] );
	Assert::same( 0, $page['total'] );
	Assert::same( 1, $page['pages'] );
	Assert::same( 0, $page['from'] );
} );

/* -------------------------------------------------------------------------
 * Order screen rendering
 * ---------------------------------------------------------------------- */

test( 'Orders screen: it renders without WooCommerce and offers the install path', function () {
	cafecore_test_reset();

	$GLOBALS['cafecore_test_is_admin']  = true;
	$GLOBALS['cafecore_test_caps']      = array( \CafePresso\CafeCore\Core\Capabilities::MANAGE_ORDERS => true );
	$GLOBALS['cafecore_test_redirect']  = null;

	ob_start();
	( new \CafePresso\CafeCore\Admin\OrdersPage() )->render();
	$html = (string) ob_get_clean();

	Assert::contains( 'cafecore-orders', $html );
	Assert::contains( 'WooCommerce is not active', $html );
	Assert::contains( 'plugin-install.php?s=woocommerce', $html );
} );

test( 'Orders screen: a transition to the same status is refused', function () {
	cafecore_test_reset();

	$result = \CafePresso\CafeCore\Admin\OrdersPage::transition( 0, 'ready' );

	Assert::false( $result['ok'] );
	Assert::contains( 'could not be found', $result['message'] );
} );

/* -------------------------------------------------------------------------
 * Endpoints (driven the way WordPress drives them)
 * ---------------------------------------------------------------------- */

/**
 * Runs a handler and returns the URL it redirected to.
 *
 * @param callable $handler Handler.
 * @return string
 */
function cafecore_run_order_handler( callable $handler ): string {
	try {
		$handler();
	} catch ( \CafePresso\CafeCore\Core\RedirectSignal $signal ) {
		return $signal->location();
	}

	return (string) $GLOBALS['cafecore_test_redirect'];
}

/**
 * @param array<string,mixed> $post Post data.
 * @return void
 */
function cafecore_order_post( array $post ): void {
	$_POST    = $post;
	$_REQUEST = $post;
}

test( 'Endpoint: adding an item redirects back with a message, never with a price', function () {
	cafecore_test_reset();
	cafecore_reset_cart();

	$product = cafecore_orderable_product();

	$GLOBALS['cafecore_test_referer'] = 'https://example.test/menu/';

	cafecore_order_post(
		array(
			'_wpnonce'              => 'test-nonce',
			'action'                => \CafePresso\CafeCore\Orders\CartEndpoint::ACTION_ADD,
			'cafecore_add_product'  => (string) $product,
			'cafecore_quantity'     => '2',
			'cafecore_options'      => array( 'large' ),
			'cafecore_sent_price'   => '1', // A tampered field: it must be ignored.
		)
	);

	$endpoint = new \CafePresso\CafeCore\Orders\CartEndpoint();
	$location = cafecore_run_order_handler( array( $endpoint, 'handle_add' ) );

	Assert::contains( 'example.test/menu/', $location );
	Assert::contains( 'cafecore_added=1', $location );

	$totals = Cart::totals();

	Assert::same( 2, $totals['quantity'] );
	Assert::same( 118000.0, $totals['subtotal'], 'priced by the server: 2 × (50,000 + 9,000)' );
} );

test( 'Endpoint: a missing nonce is a hard failure, not a silent add', function () {
	cafecore_test_reset();
	cafecore_reset_cart();

	cafecore_order_post(
		array(
			'action'               => \CafePresso\CafeCore\Orders\CartEndpoint::ACTION_ADD,
			'cafecore_add_product' => (string) cafecore_orderable_product(),
		)
	);

	$thrown = false;

	try {
		( new \CafePresso\CafeCore\Orders\CartEndpoint() )->handle_add();
	} catch ( RuntimeException $error ) {
		$thrown = true;
	}

	Assert::true( $thrown );
	Assert::same( 0, count( Cart::lines() ) );
} );

test( 'Endpoint: a sold-out item comes back as an error message, not an exception', function () {
	cafecore_test_reset();
	cafecore_reset_cart();

	$product = cafecore_orderable_product( array( ProductMeta::STOCK => ProductMeta::STOCK_OUT ) );

	$GLOBALS['cafecore_test_referer'] = 'https://example.test/menu/';

	cafecore_order_post(
		array(
			'_wpnonce'             => 'test-nonce',
			'action'               => \CafePresso\CafeCore\Orders\CartEndpoint::ACTION_ADD,
			'cafecore_add_product' => (string) $product,
		)
	);

	$location = cafecore_run_order_handler( array( new \CafePresso\CafeCore\Orders\CartEndpoint(), 'handle_add' ) );

	Assert::contains( 'cafecore_error=', $location );
	Assert::same( 0, count( Cart::lines() ) );
} );

test( 'Endpoint: the checkout line form changes a quantity and removes a line', function () {
	cafecore_test_reset();
	cafecore_reset_cart();

	$product = cafecore_orderable_product();

	Cart::add( $product, array(), 2 );

	$signature = (string) Cart::lines()[0]['signature'];

	Assert::true( '' !== $signature, 'a line has a signature the form can post' );

	$GLOBALS['cafecore_test_referer'] = 'https://example.test/checkout/';

	cafecore_order_post(
		array(
			'_wpnonce'          => 'test-nonce',
			'action'            => \CafePresso\CafeCore\Orders\CartEndpoint::ACTION_UPDATE,
			'cafecore_line'     => $signature,
			'cafecore_quantity' => '5',
		)
	);

	$location = cafecore_run_order_handler( array( new \CafePresso\CafeCore\Orders\CartEndpoint(), 'handle_update' ) );

	Assert::contains( 'cafecore_saved=1', $location );
	Assert::same( 5, Cart::totals()['quantity'], 'the quantity changed' );
	Assert::same( 1, count( Cart::lines() ) );

	// A line that is not in the order is refused rather than invented.
	cafecore_order_post(
		array(
			'_wpnonce'          => 'test-nonce',
			'action'            => \CafePresso\CafeCore\Orders\CartEndpoint::ACTION_UPDATE,
			'cafecore_line'     => 'deadbeef',
			'cafecore_quantity' => '5',
		)
	);

	$location = cafecore_run_order_handler( array( new \CafePresso\CafeCore\Orders\CartEndpoint(), 'handle_update' ) );

	Assert::contains( 'cafecore_error=', $location );
	Assert::same( 5, Cart::totals()['quantity'] );

	cafecore_order_post(
		array(
			'_wpnonce'      => 'test-nonce',
			'action'        => \CafePresso\CafeCore\Orders\CartEndpoint::ACTION_UPDATE,
			'cafecore_line' => $signature,
			'cafecore_remove' => '1',
		)
	);

	$location = cafecore_run_order_handler( array( new \CafePresso\CafeCore\Orders\CartEndpoint(), 'handle_update' ) );

	Assert::contains( 'cafecore_saved=1', $location );
	Assert::same( 0, count( Cart::lines() ) );
} );

test( 'Endpoint: a posted form cannot fill a cart while ordering is switched off', function () {
	cafecore_test_reset();
	cafecore_reset_cart();

	$product = cafecore_orderable_product();

	\CafePresso\CafeCore\Core\Settings::update( array( 'orders' => array( 'enabled' => false ) ) );

	$direct = Cart::add( $product, array(), 1 );

	Assert::false( $direct['ok'] );
	Assert::same( 'ordering_disabled', $direct['code'] );

	$GLOBALS['cafecore_test_referer'] = 'https://example.test/menu/';

	cafecore_order_post(
		array(
			'_wpnonce'             => 'test-nonce',
			'action'               => \CafePresso\CafeCore\Orders\CartEndpoint::ACTION_ADD,
			'cafecore_add_product' => (string) $product,
		)
	);

	$location = cafecore_run_order_handler( array( new \CafePresso\CafeCore\Orders\CartEndpoint(), 'handle_add' ) );

	Assert::contains( 'cafecore_error=', $location );
	Assert::same( 0, count( Cart::lines() ) );
} );

test( 'Endpoint: placing an order without a shop sends the guest back with a reason', function () {
	cafecore_test_reset();
	cafecore_reset_cart();

	Cart::add( cafecore_orderable_product(), array(), 1 );

	$GLOBALS['cafecore_test_referer'] = 'https://example.test/order/';

	cafecore_order_post(
		array(
			'_wpnonce'         => 'test-nonce',
			'action'           => \CafePresso\CafeCore\Orders\PlaceOrder::ACTION,
			'cafecore_service' => 'pickup',
			'cafecore_name'    => 'Sara',
			'cafecore_phone'   => '09123456789',
		)
	);

	$location = cafecore_run_order_handler( array( new \CafePresso\CafeCore\Orders\PlaceOrder(), 'handle' ) );

	Assert::contains( 'example.test/order/', $location );
	Assert::contains( 'cafecore_error=', $location );
	Assert::same( 1, count( Cart::lines() ), 'a failed checkout keeps the cart' );
} );

test( 'Endpoint: a complete checkout still creates nothing while the shop is closed', function () {
	cafecore_test_reset();
	cafecore_reset_cart();

	Cart::add( cafecore_orderable_product(), array(), 1 );

	cafecore_order_post(
		array(
			'_wpnonce'         => 'test-nonce',
			'action'           => \CafePresso\CafeCore\Orders\PlaceOrder::ACTION,
			'cafecore_service' => 'pickup',
			'cafecore_name'    => 'Sara',
			'cafecore_phone'   => '09123456789',
		)
	);

	$location = cafecore_run_order_handler( array( new \CafePresso\CafeCore\Orders\PlaceOrder(), 'handle' ) );

	Assert::true( false !== strpos( str_replace( '+', ' ', urldecode( $location ) ), 'order at the counter' ), 'the guest is told what to do instead' );
	Assert::same( 1, count( Cart::lines() ), 'the cart survives so nothing is lost' );
} );

test( 'Endpoint: the checkout refuses before it asks for a name when the shop is closed', function () {
	cafecore_test_reset();
	cafecore_reset_cart();

	Cart::add( cafecore_orderable_product(), array(), 1 );

	// Documented decision: a closed shop reports itself first, because asking a
	// guest to type their name for an order that cannot exist is worse than telling
	// them to order at the counter.
	$checkout = Cart::checkout();

	Assert::same( 'woocommerce_missing', $checkout['code'] );
} );
