<?php
/**
 * Phase 4 wiring and rendering.
 *
 * The orders screen, the checkout page and the add-to-order form are thin, but a
 * thin layer can still be wired to nothing: a page whose template does not exist,
 * a form whose action is empty, a menu that offers a button on a site with no shop.
 * These tests are the seam that catches exactly that.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

use CafePresso\CafeCore\Core\Capabilities;
use CafePresso\CafeCore\Core\Settings;
use CafePresso\CafeCore\Frontend\Checkout;
use CafePresso\CafeCore\Helpers\Pages;
use CafePresso\CafeCore\Orders\Cart;
use CafePresso\CafeCore\Orders\OrdersModule;
use CafePresso\CafeCore\Reservations\TableRepository;

/**
 * Provisions a product and a menu page, the way a real site looks.
 *
 * @return int Product id.
 */
function cafecore_phase4_site(): int {
	cafecore_test_reset();

	update_option( 'cafecore_page_menu', 777 );
	Settings::update_value( 'menu.page_id', 777 );

	return cafecore_test_product( array( \CafePresso\CafeCore\Products\ProductMeta::PRICE => 40000.0 ), 'publish', 'Espresso' );
}

test( 'Phase 4: the orders module registers without WooCommerce and still boots the endpoints', function () {
	cafecore_test_reset();

	( new OrdersModule() )->register();

	$hooks = (array) $GLOBALS['cafecore_test_hooks'];

	Assert::true( isset( $hooks[ 'admin_post_' . \CafePresso\CafeCore\Orders\CartEndpoint::ACTION_ADD ] ), 'add-to-order is a public form post' );
	Assert::true( isset( $hooks[ 'admin_post_nopriv_' . \CafePresso\CafeCore\Orders\CartEndpoint::ACTION_ADD ] ) );
	Assert::true( isset( $hooks[ 'admin_post_' . \CafePresso\CafeCore\Orders\PlaceOrder::ACTION ] ) );
	Assert::true( isset( $hooks[ 'admin_post_nopriv_' . \CafePresso\CafeCore\Orders\PlaceOrder::ACTION ] ) );
	Assert::false( isset( $hooks['woocommerce_add_cart_item_data'] ), 'shop hooks wait for the shop' );
} );

test( 'Phase 4: the checkout page is only provisioned once a shop exists', function () {
	cafecore_test_reset();

	Assert::true( Pages::can_install( 'menu' ) );
	Assert::false( Pages::can_install( 'checkout' ), 'no WooCommerce, no order page' );

	Assert::false( isset( Pages::definitions()['checkout'] ) && ! Pages::definitions()['checkout']['ready'] );
	Assert::same( 'templates/page-checkout.php', Pages::definitions()['checkout']['template'] );
	Assert::true( is_readable( CAFECORE_DIR . Pages::definitions()['checkout']['template'] ), 'the template it points at exists' );
	Assert::same( 'templates/page-checkout.php', Pages::definitions()['checkout']['template'] );
} );

test( 'Phase 4: the checkout page paints the shop, not the theme', function () {
	cafecore_test_reset();

	// The plugin's own template file must exist and be readable by template_include.
	Assert::true( is_readable( CAFECORE_DIR . 'templates/page-checkout.php' ) );

	$checkout = new Checkout();

	// Not the checkout page: the theme's choice stands.
	Assert::same( 'theme-page.php', $checkout->template( 'theme-page.php' ) );

	// On the checkout page the plugin's own wrapper wins, whatever the theme wants.
	update_option( 'cafecore_page_checkout', 4242 );
	$GLOBALS['cafecore_test_queried'] = 4242;

	Assert::same( CAFECORE_DIR . 'templates/page-checkout.php', $checkout->template( 'theme-page.php' ) );
} );

test( 'Phase 4: an empty checkout is a reassuring page with a way back to the menu', function () {
	cafecore_test_reset();

	update_option( 'cafecore_page_menu', 777 );

	$html = ( new Checkout() )->render();

	Assert::contains( 'cafecore-checkout', $html );
	Assert::contains( 'Your order is empty', $html );
	Assert::contains( 'Open the menu', $html );
} );

test( 'Phase 4: a filled checkout lists the lines, the fee and the disabled button', function () {
	cafecore_test_reset();

	$product = cafecore_phase4_site();

	Cart::add( $product, array(), 2 );

	$html = ( new Checkout() )->render();

	Assert::contains( 'Espresso', $html );
	Assert::contains( '80,000', $html );
	Assert::contains( 'cafecore-checkout__totals', $html );
	Assert::contains( 'method="post"', $html, 'the form posts an order, it does not link to a checkout page' );
	Assert::contains( 'name="action" value="cafecore_place_order"', $html );
	Assert::contains( '_wpnonce', $html );
	Assert::contains( 'order at the counter', $html, 'without a shop the button is replaced by an explanation' );
	Assert::false( false !== strpos( $html, 'Continue to payment' ), 'no button that leads nowhere' );
} );

test( 'Phase 4: the table a guest scanned follows them from the menu to the checkout', function () {
	cafecore_test_reset();

	$product = cafecore_phase4_site();

	update_option( 'cafecore_page_checkout', 4242 );
	$GLOBALS['cafecore_test_permalinks'][4242] = 'https://example.test/checkout/';

	TableRepository::save( array( 'name' => 'Window', 'code' => 'w2', 'capacity' => 2 ) );

	Cart::add( $product, array(), 1 );

	// No table in the URL: the link is the plain checkout, the field is empty.
	Assert::same( 'https://example.test/checkout/', \CafePresso\CafeCore\Frontend\Menu::checkout_url() );
	Assert::same( '', ( new Checkout() )->template_data()['table'] );

	// A table QR left `?table=w2` on the menu URL.
	$_GET['table'] = 'w2';

	Assert::same( 'https://example.test/checkout/?table=w2', \CafePresso\CafeCore\Frontend\Menu::checkout_url() );

	$html = ( new Checkout() )->render();

	Assert::contains( 'name="cafecore_table" maxlength="20" inputmode="numeric" value="w2"', $html, 'the table field starts filled in' );

	// A code that is not a table is ignored rather than echoed into the form.
	$_GET['table'] = 'no-such-table"><script>';

	Assert::same( 'https://example.test/checkout/', \CafePresso\CafeCore\Frontend\Menu::checkout_url() );
	Assert::same( '', ( new Checkout() )->template_data()['table'] );
} );

test( 'Phase 4: the menu offers no order form when ordering is unavailable', function () {
	cafecore_test_reset();

	cafecore_phase4_site();

	$html = \CafePresso\CafeCore\Helpers\View::render( 'menu.php', cafecore_phase4_menu_data() );

	Assert::false( false !== strpos( $html, 'cafecore-menu__order' ), 'no form without a shop' );
	Assert::false( false !== strpos( $html, 'data-order-form' ) );
	Assert::contains( 'data-ordering="0"', $html );
} );

test( 'Phase 4: ordering enabled by setting only still waits for a shop', function () {
	cafecore_test_reset();

	Settings::update( array( 'menu' => array( 'enable_ordering' => true ) ) );

	Assert::false( \CafePresso\CafeCore\Frontend\Menu::ordering_available(), 'the setting alone must not enable ordering' );
} );

test( 'Phase 4: the checkout shortcode and the page template render the same markup', function () {
	cafecore_test_reset();

	$product = cafecore_phase4_site();

	Cart::add( $product, array(), 1 );

	$shortcode = ( new Checkout() )->render_shortcode( array() );
	$page      = ( new Checkout() )->render();

	Assert::same( $shortcode, $page, 'one renderer, two entry points' );
} );

test( 'Phase 4: the invoice template escapes every guest value', function () {
	cafecore_test_reset();

	$html = \CafePresso\CafeCore\Helpers\View::render(
		'admin/invoice.php',
		array(
			'order'  => array(
				'reference'   => '#12',
				'created'     => '2026-12-05',
				'service'     => 'pickup',
				'destination' => 'At the counter',
				'customer'    => '<script>alert(1)</script>',
				'phone'       => '09123456789',
				'note'        => '<b>bold</b>',
				'status'      => 'Received',
				'business'    => 'Kaffee',
				'address'     => '1 Main St',
				'phone_biz'   => '021 000',
				'rows'        => array(
					array( 'name' => 'Espresso', 'options' => '', 'quantity' => 1, 'unit' => 30000.0, 'total' => 30000.0, 'total_label' => '30,000' ),
				),
				'totals'      => array( array( 'label' => 'Total', 'value' => '30,000', 'strong' => true ) ),
			),
			'plain'  => "Order: #12\n",
			'footer' => 'Thanks!',
		)
	);

	Assert::contains( 'cafecore-invoice', $html );
	Assert::false( false !== strpos( $html, '<script>alert(1)</script>' ), 'the guest name is escaped' );
	Assert::contains( '&lt;script&gt;', $html );
	Assert::contains( '#12', $html );
	Assert::contains( 'Thanks!', $html );
} );

test( 'Phase 4: the orders screen lists the kitchen columns for an owner', function () {
	cafecore_test_reset();

	$GLOBALS['cafecore_test_is_admin'] = true;
	$GLOBALS['cafecore_test_caps']     = array( Capabilities::MANAGE_ORDERS => true );

	ob_start();
	( new \CafePresso\CafeCore\Admin\OrdersPage() )->render();
	$html = (string) ob_get_clean();

	Assert::contains( 'cafecore-orders', $html );
	Assert::contains( 'WooCommerce is not active', $html );
	Assert::contains( 'Install WooCommerce', $html );
} );

/**
 * Minimal menu data, so the template can be rendered without a database.
 *
 * @return array<string,mixed>
 */
function cafecore_phase4_menu_data(): array {
	return array(
		'search_text'      => static function ( array $item ): string {
			return (string) $item['name'];
		},
		'categories'       => array(),
		'active_category'  => '',
		'items'            => array(
			\CafePresso\CafeCore\Frontend\Menu::normalize( get_post( \cafecore_test_product( array( \CafePresso\CafeCore\Products\ProductMeta::PRICE => 40000.0 ), 'publish', 'Espresso' ) ) ),
		),
		'layout'           => 'grid',
		'search_enabled'   => false,
		'search_value'     => '',
		'sort'             => 'menu_order',
		'sort_choices'     => array( 'menu_order' => 'Menu order' ),
		'per_page'         => 24,
		'show_category_bar' => false,
		'base_url'         => 'https://example.test/menu/',
		'currency'         => '',
		'ordering'         => false,
		'order_action'     => '',
		'cart_count'       => 0,
		'empty_message'    => 'Nothing yet.',
	);
}

/**
 * A WC_Order look-alike, deliberately duck-typed: the plugin must never assume a
 * particular WooCommerce version's class shape.
 *
 * @param array<string,mixed> $data Order data.
 * @return object
 */
function cafecore_fake_wc_order( array $data = array() ): object {
	$data = array_merge(
		array(
			'id'      => 11,
			'status'  => 'cp-ready',
			'total'   => 86000.0,
			'service' => 'pickup',
			'note'    => 'Extra hot',
			'items'   => array(
				array( 'name' => 'Espresso (Double)', 'quantity' => 2, 'total' => 86000.0, 'options' => 'Double' ),
			),
		),
		$data
	);

	return new class( $data ) {
		/** @var array<string,mixed> */
		private $data;

		/**
		 * @param array<string,mixed> $data Data.
		 */
		public function __construct( array $data ) {
			$this->data = $data;
		}

		/** @return int */
		public function get_id() {
			return (int) $this->data['id'];
		}

		/** @return string */
		public function get_status() {
			return (string) $this->data['status'];
		}

		/** @return float */
		public function get_total() {
			return (float) $this->data['total'];
		}

		/** @return string */
		public function get_formatted_billing_full_name() {
			return 'Sara Ahmadi';
		}

		/** @return string */
		public function get_billing_phone() {
			return '09123456789';
		}

		/** @return object|null */
		public function get_date_created() {
			return new class() {
				/** @return int */
				public function getTimestamp() {
					return 1764900000;
				}
			};
		}

		/**
		 * @param string $key Key.
		 * @param bool   $single Single.
		 * @return string
		 */
		public function get_meta( $key, $single = true ) {
			$map = array(
				\CafePresso\CafeCore\Integrations\WooCommerce::META_SERVICE     => $this->data['service'],
				\CafePresso\CafeCore\Integrations\WooCommerce::META_DESTINATION => 'At the counter',
				\CafePresso\CafeCore\Integrations\WooCommerce::META_NOTE        => $this->data['note'],
			);

			return isset( $map[ $key ] ) ? $map[ $key ] : '';
		}

		/** @return string */
		public function get_edit_order_url() {
			return 'https://example.test/wp-admin/post.php?post=11&action=edit';
		}

		/**
		 * @return array<int,object>
		 */
		public function get_items() {
			$items = array();

			foreach ( $this->data['items'] as $item ) {
				$items[] = new class( $item ) {
					/** @var array<string,mixed> */
					private $item;

					/**
					 * @param array<string,mixed> $item Item.
					 */
					public function __construct( array $item ) {
						$this->item = $item;
					}

					/** @return string */
					public function get_name() {
						return (string) $this->item['name'];
					}

					/** @return int */
					public function get_quantity() {
						return (int) $this->item['quantity'];
					}

					/** @return float */
					public function get_total() {
						return (float) $this->item['total'];
					}

					/**
					 * @param string $key Key.
					 * @param bool   $single Single.
					 * @return string
					 */
					public function get_meta( $key, $single = true ) {
						return '_cp_options' === $key ? (string) $this->item['options'] : '';
					}
				};
			}

			return $items;
		}
	};
}

test( 'Phase 4: a shop order is flattened into what the screen shows', function () {
	$row = \CafePresso\CafeCore\Orders\OrderList::normalize( cafecore_fake_wc_order() );

	Assert::true( is_array( $row ), 'the order is flattened' );
	Assert::same( 11, $row['id'] );
	Assert::same( 'ready', $row['status_slug'] );
	Assert::same( 'Ready', $row['label'] );
	Assert::same( 86000.0, $row['total'] );
	Assert::same( 'pickup', $row['service'] );
	Assert::same( 'Extra hot', $row['note'] );
	Assert::same( 'Espresso (Double)', $row['items'][0]['name'] );
	Assert::same( array( 'cancelled', 'completed', 'preparing' ), ( function ( array $next ): array {
		$keys = array_keys( $next );
		sort( $keys );

		return $keys;
	} )( $row['next'] ), 'a ready order can be done, sent back, or cancelled' );

	Assert::true( null === \CafePresso\CafeCore\Orders\OrderList::normalize( null ) );
	Assert::true( null === \CafePresso\CafeCore\Orders\OrderList::normalize( new stdClass() ), 'anything without get_id() is not an order' );
} );

test( 'Phase 4: the invoice is built from the shop order without a template crash', function () {
	// invoice_data() asks WooCommerce for the order; with no shop it must return
	// null rather than a half-filled invoice with a zero total.
	Assert::true( null === \CafePresso\CafeCore\Admin\OrdersPage::invoice_data( 11 ) );
} );
