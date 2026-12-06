<?php
/**
 * The order endpoint, against a shop that can say no.
 *
 * A guest order is a WooCommerce order: it has a number the moment it exists, it
 * shows in the shop's order list, and it can be paid for. These tests pin the
 * three things that must never be true of one: it is never created when a line
 * cannot be honoured, it is never left half-made when something fails midway,
 * and it never carries a price the browser sent.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

use CafePresso\CafeCore\Core\Settings;
use CafePresso\CafeCore\Helpers\Throttle;
use CafePresso\CafeCore\Orders\Cart;
use CafePresso\CafeCore\Orders\PlaceOrder;
use CafePresso\CafeCore\Products\ProductMeta;

/**
 * The hidden mirror product behind a menu item.
 */
final class Cafecore_Fake_Shop_Product {

	/** @var int */
	public $id;

	/** @var int */
	public $menu_item_id;

	/**
	 * @param int $id           Shop product id.
	 * @param int $menu_item_id Menu item it mirrors.
	 */
	public function __construct( int $id, int $menu_item_id ) {
		$this->id           = $id;
		$this->menu_item_id = $menu_item_id;
	}

	/**
	 * @return int
	 */
	public function get_id() {
		return $this->id;
	}

	/**
	 * @return string
	 */
	public function get_type() {
		return 'simple';
	}

	/**
	 * @return string
	 */
	public function get_status() {
		return 'publish';
	}

	/**
	 * @return string
	 */
	public function get_name() {
		return 'Mirror of ' . (string) $this->menu_item_id;
	}

	/**
	 * @param string $key    Key.
	 * @param bool   $single Single.
	 * @return mixed
	 */
	public function get_meta( $key, $single = true ) {
		return '_cp_menu_item_id' === $key ? $this->menu_item_id : '';
	}
}

/**
 * One line of a fake order.
 */
final class Cafecore_Fake_Order_Item {

	/** @var string */
	public $name = '';

	/** @var float */
	public $subtotal = 0.0;

	/** @var float */
	public $total = 0.0;

	/** @var array<string,mixed> */
	public $meta = array();

	/** @var bool */
	public $saved = false;

	/**
	 * @param string $name Name.
	 * @return void
	 */
	public function set_name( $name ) {
		$this->name = (string) $name;
	}

	/**
	 * @param float $amount Amount.
	 * @return void
	 */
	public function set_subtotal( $amount ) {
		$this->subtotal = (float) $amount;
	}

	/**
	 * @param float $amount Amount.
	 * @return void
	 */
	public function set_total( $amount ) {
		$this->total = (float) $amount;
	}

	/**
	 * @param string $key    Key.
	 * @param mixed  $value  Value.
	 * @param bool   $unique Unique.
	 * @return void
	 */
	public function add_meta_data( $key, $value, $unique = false ) {
		$this->meta[ (string) $key ] = $value;
	}

	/**
	 * @return void
	 */
	public function save() {
		$this->saved = true;
	}
}

/**
 * A WooCommerce order that only knows what the endpoint asks it.
 */
final class Cafecore_Fake_New_Order {

	/** @var int */
	public $id;

	/** @var array<int,Cafecore_Fake_Order_Item> */
	public $items = array();

	/** @var array<string,mixed> */
	public $meta = array();

	/** @var array<int,array<string,mixed>> */
	public $addresses = array();

	/** @var string */
	public $status = 'pending';

	/** @var bool */
	public $deleted = false;

	/** @var bool */
	public $totals_calculated = false;

	/** @var bool Refuse every line, the way a shop does for an unpurchasable product. */
	public $refuse_lines = false;

	/**
	 * @param int $id Order id.
	 */
	public function __construct( int $id ) {
		$this->id = $id;
	}

	/**
	 * @param object $product  Shop product.
	 * @param int    $quantity Quantity.
	 * @return int|false
	 */
	public function add_product( $product, $quantity = 1 ) {
		if ( $this->refuse_lines || ! is_object( $product ) ) {
			return false;
		}

		$item_id            = count( $this->items ) + 1;
		$this->items[ $item_id ] = new Cafecore_Fake_Order_Item();

		return $item_id;
	}

	/**
	 * @param int $item_id Item id.
	 * @return Cafecore_Fake_Order_Item|null
	 */
	public function get_item( $item_id ) {
		return isset( $this->items[ $item_id ] ) ? $this->items[ $item_id ] : null;
	}

	/**
	 * @param string $key    Key.
	 * @param mixed  $value  Value.
	 * @param bool   $unique Unique.
	 * @return void
	 */
	public function add_meta_data( $key, $value, $unique = false ) {
		$this->meta[ (string) $key ] = $value;
	}

	/**
	 * @param array<string,mixed> $address Address.
	 * @param string              $type    billing|shipping.
	 * @return void
	 */
	public function set_address( $address, $type = 'billing' ) {
		$this->addresses[ (string) $type ] = (array) $address;
	}

	/**
	 * @return void
	 */
	public function calculate_totals() {
		$this->totals_calculated = true;
	}

	/**
	 * @param string $status Status.
	 * @param string $note   Note.
	 * @param bool   $manual Manual.
	 * @return bool
	 */
	public function update_status( $status, $note = '', $manual = false ) {
		$this->status = (string) $status;

		return true;
	}

	/**
	 * @return int
	 */
	public function get_id() {
		return $this->id;
	}

	/**
	 * @param bool $force_delete Force.
	 * @return void
	 */
	public function delete( $force_delete = false ) {
		$this->deleted = true;
	}

	/**
	 * @return string
	 */
	public function get_checkout_order_received_url() {
		return 'https://example.test/order-received/' . (string) $this->id;
	}
}

if ( ! function_exists( 'wc_get_product' ) ) {
	/**
	 * @param int $product_id Shop product id.
	 * @return mixed
	 */
	function wc_get_product( $product_id ) {
		$products = isset( $GLOBALS['cafecore_test_wc_products'] ) ? (array) $GLOBALS['cafecore_test_wc_products'] : array();

		// How often the shop was asked, so a test can prove something caches.
		$GLOBALS['cafecore_test_wc_product_reads'][ (int) $product_id ] = isset( $GLOBALS['cafecore_test_wc_product_reads'][ (int) $product_id ] )
			? $GLOBALS['cafecore_test_wc_product_reads'][ (int) $product_id ] + 1
			: 1;

		return isset( $products[ (int) $product_id ] ) ? $products[ (int) $product_id ] : false;
	}
}

if ( ! function_exists( 'wc_create_order' ) ) {
	/**
	 * @param array<string,mixed> $args Order args.
	 * @return mixed
	 */
	function wc_create_order( $args = array() ) {
		$behaviour = isset( $GLOBALS['cafecore_test_wc_create'] ) ? (string) $GLOBALS['cafecore_test_wc_create'] : 'ok';

		if ( 'throw' === $behaviour ) {
			throw new RuntimeException( 'the shop is having a moment' );
		}

		if ( 'error' === $behaviour ) {
			return new WP_Error( 'cannot_create', 'no' );
		}

		$order = new Cafecore_Fake_New_Order( 500 + count( (array) $GLOBALS['cafecore_test_wc_created'] ) );
		$order->refuse_lines = 'refuse' === $behaviour;

		$GLOBALS['cafecore_test_wc_created'][] = $order;

		// The shop's own lookup finds it, as it would in WooCommerce.
		$GLOBALS['cafecore_test_wc_orders'][ $order->id ] = $order;

		return $order;
	}
}

/**
 * A cafe with a shop, one menu item and its mirror product.
 *
 * @param int $shop_id Shop product id, unique per test (the endpoint caches).
 * @return int Menu item id.
 */
function cafecore_place_order_site( int $shop_id ): int {
	cafecore_test_reset();
	Cart::clear();

	$GLOBALS['cafecore_test_wc_products'] = array();
	$GLOBALS['cafecore_test_wc_product_reads'] = array();
	$GLOBALS['cafecore_test_wc_created']  = array();
	$GLOBALS['cafecore_test_wc_orders']   = array();
	$GLOBALS['cafecore_test_wc_create']   = 'ok';
	$GLOBALS['cafecore_test_options']['active_plugins'] = array( 'woocommerce/woocommerce.php' );

	Settings::update(
		array(
			'orders' => array(
				'enabled'          => true,
				'service_delivery' => false,
			),
		)
	);

	$product = cafecore_test_product(
		array(
			ProductMeta::PRICE         => 50000.0,
			ProductMeta::STOCK         => ProductMeta::STOCK_IN,
			ProductMeta::WC_PRODUCT_ID => $shop_id,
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
			),
		),
		'publish',
		'Espresso'
	);

	$GLOBALS['cafecore_test_wc_products'][ $shop_id ] = new Cafecore_Fake_Shop_Product( $shop_id, $product );

	return $product;
}

/**
 * Posts the checkout form.
 *
 * @param array<string,mixed> $fields Field overrides.
 * @return string Redirect target.
 */
function cafecore_place_order_post( array $fields = array() ): string {
	$_POST    = array_merge(
		array(
			'_wpnonce'         => 'test-nonce',
			'action'           => PlaceOrder::ACTION,
			'cafecore_service' => 'dine_in',
			'cafecore_name'    => 'Sara',
			'cafecore_phone'   => '09123456789',
			'cafecore_table'   => 'w2',
		),
		$fields
	);
	$_REQUEST = $_POST;

	$GLOBALS['cafecore_test_referer']  = 'https://example.test/checkout/';
	$GLOBALS['cafecore_test_redirect'] = null;

	try {
		( new PlaceOrder() )->handle();
	} catch ( \CafePresso\CafeCore\Core\RedirectSignal $signal ) {
		return $signal->location();
	}

	return (string) $GLOBALS['cafecore_test_redirect'];
}

test( 'PlaceOrder: a complete checkout becomes one order with the choice recorded twice', function () {
	$product = cafecore_place_order_site( 9001 );

	Cart::add( $product, array( 'large' ), 2 );

	$location = cafecore_place_order_post();

	Assert::same( 'https://example.test/order-received/500', $location );
	Assert::same( 1, count( $GLOBALS['cafecore_test_wc_created'] ) );

	$order = $GLOBALS['cafecore_test_wc_created'][0];
	$item  = $order->get_item( 1 );

	Assert::same( 'cp-received', $order->status );
	Assert::true( $order->totals_calculated );
	Assert::false( $order->deleted );
	Assert::true( $item->saved );

	Assert::same( 118000.0, $item->total, 'priced by the server: 2 × (50,000 + 9,000)' );
	Assert::same( 'Espresso (Large)', $item->name );
	Assert::same( $product, $item->meta['_cp_menu_item_id'] );
	Assert::same( 'dine_in', $item->meta['_cp_service_type'] );
	Assert::same( 'Large', $item->meta['_cp_options'], 'the label, for the order screen and the invoice' );
	Assert::same( 'large', $item->meta['_cp_option_ids'], 'the id, for anything that re-reads the choice' );

	Assert::same( 'dine_in', $order->meta['_cp_service_type'] );
	Assert::same( 'Table w2', $order->meta['_cp_destination'] );
	Assert::same( 'w2', $order->meta['_cp_table'] );
	Assert::same( 'Sara', $order->addresses['billing']['first_name'] );

	Assert::same( 0, count( Cart::lines() ), 'the cart is emptied once the order exists' );
	Assert::same( 1, Throttle::count( Throttle::key( 'cafecore_order' ) ), 'a placed order counts against the window' );
} );

test( 'PlaceOrder: a mirror product that vanished leaves no order behind', function () {
	$product = cafecore_place_order_site( 9002 );

	Cart::add( $product, array(), 1 );

	// Deleted between the cart being filled and the guest pressing the button.
	$GLOBALS['cafecore_test_wc_products'] = array();

	$location = cafecore_place_order_post();

	Assert::contains( 'cafecore_error=', $location );
	Assert::contains( urlencode( urlencode( 'no longer available' ) ), $location );
	Assert::same( 0, count( $GLOBALS['cafecore_test_wc_created'] ), 'no empty pending order in the shop' );
	Assert::same( 1, count( Cart::lines() ), 'and the guest keeps their cart' );
} );

test( 'PlaceOrder: an order the shop could not finish is thrown away, not left half-made', function () {
	$product = cafecore_place_order_site( 9003 );

	Cart::add( $product, array(), 1 );

	// The shop refuses the line, as it does for a product that is not purchasable.
	$GLOBALS['cafecore_test_wc_create'] = 'refuse';

	$location = cafecore_place_order_post();

	Assert::contains( urlencode( urlencode( 'The order could not be created' ) ), $location );
	Assert::same( 1, count( $GLOBALS['cafecore_test_wc_created'] ) );
	Assert::true( $GLOBALS['cafecore_test_wc_created'][0]->deleted, 'the half-made order is deleted' );
	Assert::same( 1, count( Cart::lines() ), 'the guest keeps their cart and can try again' );

	// A plugin's hook throwing mid-order ends the same way.
	$GLOBALS['cafecore_test_wc_create']  = 'throw';
	$GLOBALS['cafecore_test_wc_created'] = array();

	$lines = array();

	add_filter(
		'cafecore/diagnostics/log',
		static function ( $line ) use ( &$lines ) {
			$lines[] = $line;

			return '';
		}
	);

	$location = cafecore_place_order_post();

	Assert::contains( urlencode( urlencode( 'The order could not be created' ) ), $location );
	Assert::same( 1, count( Cart::lines() ) );
	Assert::same( array(), $lines, 'nothing is logged while debug mode is off' );

	// With debug mode on, the owner gets a line saying what broke.
	\CafePresso\CafeCore\Core\Settings::update( array( 'general' => array( 'debug_mode' => true ) ) );

	$location = cafecore_place_order_post();

	Assert::contains( urlencode( urlencode( 'The order could not be created' ) ), $location );
	Assert::same( 1, count( $lines ) );
	Assert::contains( 'Creating a guest order failed', $lines[0] );
	Assert::contains( 'the shop is having a moment', $lines[0] );

	// And a shop that answers with an error object creates nothing at all.
	$GLOBALS['cafecore_test_wc_create']  = 'error';
	$GLOBALS['cafecore_test_wc_created'] = array();

	$location = cafecore_place_order_post();

	Assert::contains( urlencode( urlencode( 'The order could not be created' ) ), $location );
	Assert::same( 0, count( $GLOBALS['cafecore_test_wc_created'] ) );
} );

test( 'PlaceOrder: a flood of orders is refused before the cart is touched', function () {
	$product = cafecore_place_order_site( 9004 );

	$key = Throttle::key( 'cafecore_order' );

	for ( $placed = 0; $placed < PlaceOrder::THROTTLE_LIMIT; $placed++ ) {
		Throttle::hit( $key, PlaceOrder::THROTTLE_WINDOW );
	}

	Cart::add( $product, array(), 1 );

	$location = cafecore_place_order_post();

	Assert::contains( urlencode( urlencode( 'Too many orders' ) ), $location );
	Assert::same( 0, count( $GLOBALS['cafecore_test_wc_created'] ) );
	Assert::same( 1, count( Cart::lines() ) );
} );
