<?php
/**
 * The WooCommerce adapter: the shop hooks that must only ever touch our orders.
 *
 * A site can run WooCommerce for its own products and CafePresso for the cafe at
 * the same time. Every hook in this file therefore answers one question first:
 * "is this one of ours?" — because a delivery fee, a cafe status or a block of
 * `_cp_*` meta on the shop's own order is worse than a missing feature: the order
 * screen would list it as a cafe order nobody took.
 *
 * `wc_get_order()` is stubbed once in tests/bootstrap.php. The fakes below are
 * duck-typed on purpose. The adapter never assumes a
 * particular WooCommerce version's class shape, so neither do these tests.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

use CafePresso\CafeCore\Core\Settings;
use CafePresso\CafeCore\Integrations\WooCommerce;
use CafePresso\CafeCore\Orders\Cart;
use CafePresso\CafeCore\Orders\ServiceType;

/**
 * A line item that only knows what the adapter asks it.
 */
final class Cafecore_Fake_WC_Item {

	/** @var array<string,mixed> */
	public $meta = array();

	/** @var string */
	public $name;

	/**
	 * @param string              $name Name.
	 * @param array<string,mixed> $meta Meta.
	 */
	public function __construct( string $name = 'Shop product', array $meta = array() ) {
		$this->name = $name;
		$this->meta = $meta;
	}

	/**
	 * @param string $key    Key.
	 * @param bool   $single Single.
	 * @return mixed
	 */
	public function get_meta( $key, $single = true ) {
		return isset( $this->meta[ $key ] ) ? $this->meta[ $key ] : '';
	}

	/**
	 * @param string $key   Key.
	 * @param mixed  $value Value.
	 * @param bool   $unique Unique.
	 * @return void
	 */
	public function add_meta_data( $key, $value, $unique = false ) {
		$this->meta[ $key ] = $value;
	}

	/**
	 * @return string
	 */
	public function get_name() {
		return $this->name;
	}

	/**
	 * @param string $name Name.
	 * @return void
	 */
	public function set_name( $name ) {
		$this->name = (string) $name;
	}
}

/**
 * An order the adapter can read and re-status.
 */
final class Cafecore_Fake_WC_Order {

	/** @var int */
	public $id;

	/** @var array<int,Cafecore_Fake_WC_Item> */
	public $items;

	/** @var string */
	public $status = 'processing';

	/** @var array<int,string> */
	public $history = array();

	/**
	 * @param int                            $id    Order id.
	 * @param array<int,Cafecore_Fake_WC_Item> $items Line items.
	 */
	public function __construct( int $id, array $items ) {
		$this->id    = $id;
		$this->items = $items;
	}

	/**
	 * @return int
	 */
	public function get_id() {
		return $this->id;
	}

	/**
	 * @return array<int,Cafecore_Fake_WC_Item>
	 */
	public function get_items() {
		return $this->items;
	}

	/**
	 * @param string $status  Status.
	 * @param string $note    Note.
	 * @param bool   $manual  Manual.
	 * @return bool
	 */
	public function update_status( $status, $note = '', $manual = false ) {
		$this->status    = (string) $status;
		$this->history[] = (string) $status;

		return true;
	}
}

/**
 * A cart that records the fees it was given.
 */
final class Cafecore_Fake_WC_Cart {

	/** @var array<int,array<string,mixed>> */
	public $items;

	/** @var array<int,array{name:string,amount:float}> */
	public $fees = array();

	/**
	 * @param array<int,array<string,mixed>> $items Cart items.
	 */
	public function __construct( array $items ) {
		$this->items = $items;
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	public function get_cart() {
		return $this->items;
	}

	/**
	 * @param string $name   Name.
	 * @param float  $amount Amount.
	 * @param bool   $taxable Taxable.
	 * @return void
	 */
	public function add_fee( $name, $amount, $taxable = false ) {
		$this->fees[] = array(
			'name'   => (string) $name,
			'amount' => (float) $amount,
		);
	}
}

/**
 * @return void
 */
function cafecore_wc_setup(): void {
	cafecore_test_reset();
	$_POST    = array();
	$_REQUEST = array();
	$GLOBALS['cafecore_test_wc_orders'] = array();

	Settings::update(
		array(
			'orders' => array(
				'enabled'          => true,
				'service_delivery' => true,
				'delivery_fee'     => 25000.0,
			),
		)
	);
}

test( 'WooCommerce: a shop order is not given cafe meta, a cafe status or our cart', function () {
	cafecore_wc_setup();

	$GLOBALS['cafecore_test_wc_orders'][7] = new Cafecore_Fake_WC_Order( 7, array( new Cafecore_Fake_WC_Item( 'Bag of beans' ) ) );

	Cart::add( cafecore_test_product(), array(), 1 );

	$adapter = new WooCommerce();
	$adapter->write_order_meta( 7 );
	$adapter->after_checkout( 7 );

	Assert::same( '', (string) get_post_meta( 7, WooCommerce::META_SERVICE, true ), 'the shop order carries no service type' );
	Assert::same( '', (string) get_post_meta( 7, WooCommerce::META_DESTINATION, true ) );
	Assert::same( 'processing', $GLOBALS['cafecore_test_wc_orders'][7]->status, 'and keeps the status WooCommerce gave it' );
	Assert::same( 1, Cart::totals()['count'], 'a shop checkout does not empty the cafe cart' );
} );

test( 'WooCommerce: an order with a cafe line gets the meta, the status and empties the cart', function () {
	cafecore_wc_setup();

	$_POST = array(
		'cafecore_service'  => ServiceType::PICKUP,
		'billing_first_name' => 'Sara',
		'billing_phone'     => '09121234567',
	);

	$GLOBALS['cafecore_test_wc_orders'][8] = new Cafecore_Fake_WC_Order(
		8,
		array( new Cafecore_Fake_WC_Item( 'Espresso', array( '_cp_menu_item_id' => 42 ) ) )
	);

	Cart::add( cafecore_test_product(), array(), 1 );

	$adapter = new WooCommerce();
	$adapter->write_order_meta( 8 );
	$adapter->after_checkout( 8 );

	Assert::same( ServiceType::PICKUP, (string) get_post_meta( 8, WooCommerce::META_SERVICE, true ) );
	Assert::same( 0, Cart::totals()['count'], 'the cafe cart is emptied after a cafe checkout' );
	Assert::same( 'cp-received', $GLOBALS['cafecore_test_wc_orders'][8]->status );
} );

test( 'WooCommerce: the delivery fee is added to a cafe cart only', function () {
	cafecore_wc_setup();

	$_POST = array( 'cafecore_service' => ServiceType::DELIVERY );

	$adapter = new WooCommerce();

	$shop = new Cafecore_Fake_WC_Cart( array( array( 'product_id' => 5 ) ) );
	$adapter->apply_delivery_fee( $shop );
	Assert::same( 0, count( $shop->fees ), 'a cart of shop products is not charged our delivery fee' );

	$cafe = new Cafecore_Fake_WC_Cart( array( array( 'product_id' => 5 ), array( 'cafecore_menu_item' => 42 ) ) );
	$adapter->apply_delivery_fee( $cafe );
	Assert::same( 1, count( $cafe->fees ) );
	Assert::same( 25000.0, $cafe->fees[0]['amount'] );
} );

test( 'WooCommerce: a cafe cart line is priced from the server, options included', function () {
	cafecore_wc_setup();

	$product = cafecore_test_product( array( \CafePresso\CafeCore\Products\ProductMeta::PRICE => 40000.0 ) );

	// The mirror exists and points back at the menu item: that is what makes a
	// shop product one of ours.
	$mirror = cafecore_test_product();
	$GLOBALS['cafecore_test_posts'][ $mirror ]->post_type = 'product';
	update_post_meta( $mirror, \CafePresso\CafeCore\Integrations\ProductBridge::META_MENU_ITEM, $product );

	$data = ( new WooCommerce() )->add_cart_item_data( array(), $mirror, 0, 2 );

	Assert::same( $product, $data['cafecore_menu_item'] );
	Assert::same( 40000.0, $data['cafecore_unit_price'], 'the unit price is stored with the line' );

	$line = new class() {
		/** @var float */
		public $price = 1.0;

		/**
		 * @param float $price Price.
		 * @return void
		 */
		public function set_price( $price ) {
			$this->price = (float) $price;
		}
	};

	$cart = new Cafecore_Fake_WC_Cart(
		array(
			array( 'cafecore_menu_item' => $product, 'cafecore_unit_price' => 40000.0, 'data' => $line ),
			array( 'product_id' => 5, 'data' => $line ),
		)
	);

	( new WooCommerce() )->apply_line_prices( $cart );

	Assert::same( 40000.0, $line->price, 'WooCommerce is told what the line is worth' );
} );

test( 'WooCommerce: the option labels reach the order line the order screen reads', function () {
	cafecore_wc_setup();

	$item = new Cafecore_Fake_WC_Item( 'Espresso' );

	( new WooCommerce() )->write_line_item(
		$item,
		'abc',
		array(
			'cafecore_menu_item' => 42,
			'cafecore_options'   => array( 'size-large' ),
			'cafecore_labels'    => array( 'Large' ),
			'cafecore_service'   => ServiceType::PICKUP,
		)
	);

	Assert::same( 42, $item->get_meta( '_cp_menu_item_id' ) );
	Assert::same( 'size-large', $item->get_meta( '_cp_option_ids' ) );
	Assert::same( 'Large', $item->get_meta( '_cp_options' ), 'the readable form the order screen prints' );
	Assert::contains( 'Large', $item->get_name() );
} );
