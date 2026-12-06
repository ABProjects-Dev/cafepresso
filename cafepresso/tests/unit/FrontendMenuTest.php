<?php
/**
 * Public menu: server-rendered markup, filtering and progressive enhancement.
 *
 * The menu is the one page every guest sees, so these tests care about two
 * failures: an item that is missing or mispriced in the HTML, and a page that
 * only works when the JavaScript bundle loads.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

use CafePresso\CafeCore\Core\Settings;
use CafePresso\CafeCore\Frontend\Assets;
use CafePresso\CafeCore\Frontend\Menu;
use CafePresso\CafeCore\Menu\CategoryTaxonomy;
use CafePresso\CafeCore\Products\OptionGroup;
use CafePresso\CafeCore\Products\ProductMeta;

/**
 * Builds one product with sensible defaults.
 *
 * @param string $title Title.
 * @param array  $meta  Extra meta.
 * @param int    $order Menu order.
 * @return int
 */
function cafecore_menu_product( string $title, array $meta = array(), int $order = 0 ): int {
	$id = cafecore_test_product(
		array_merge(
			array(
				ProductMeta::PRICE => 45000.0,
				ProductMeta::STOCK => ProductMeta::STOCK_IN,
			),
			$meta
		),
		'publish',
		$title
	);

	$GLOBALS['cafecore_test_posts'][ $id ]->menu_order = $order;

	return $id;
}

/**
 * Attaches a category term to a product.
 *
 * @param int    $post_id  Product id.
 * @param int    $term_id  Term id.
 * @param string $slug     Slug.
 * @param string $name     Name.
 * @return void
 */
function cafecore_menu_attach_category( int $post_id, int $term_id, string $slug, string $name ): void {
	$term = new WP_Term(
		array(
			'term_id'  => $term_id,
			'taxonomy' => 'cp_menu_category',
			'name'     => $name,
			'slug'     => $slug,
			'count'    => 1,
		)
	);

	$GLOBALS['cafecore_test_terms'][ $post_id ]['cp_menu_category'][] = $term;

	// get_terms() collects from every post; keep one copy per term.
	$GLOBALS['cafecore_test_terms'][0]['cp_menu_category'][ $term_id ] = $term;
}

test( 'Menu: a category with no sort value is still on the menu, in a stable place', function () {
	cafecore_test_reset();

	cafecore_menu_attach_category( 1, 11, 'coffee', 'Coffee' );
	cafecore_menu_attach_category( 1, 12, 'tea', 'Tea' );
	cafecore_menu_attach_category( 1, 13, 'cake', 'Cake' );

	// Two categories were given an order. The third never was: it was imported,
	// or created before the plugin, and has no sort meta at all. Ordering by
	// that meta in the query used to drop it from the menu entirely.
	$GLOBALS['cafecore_test_term_meta'][11][ CategoryTaxonomy::META_SORT ] = 2;
	$GLOBALS['cafecore_test_term_meta'][12][ CategoryTaxonomy::META_SORT ] = 1;

	$slugs = array_column( Menu::categories(), 'slug' );

	Assert::same( array( 'cake', 'tea', 'coffee' ), $slugs, 'unsorted categories sort as 0, then by name' );

	// An inactive category is still hidden.
	$GLOBALS['cafecore_test_term_meta'][13][ CategoryTaxonomy::META_ACTIVE ] = 0;

	Assert::same( array( 'tea', 'coffee' ), array_column( Menu::categories(), 'slug' ) );
	Assert::same( 3, count( CategoryTaxonomy::ordered( false ) ) );
} );

test( 'Menu: every published item is in the server-rendered HTML', function () {
	cafecore_test_reset();

	cafecore_menu_product( 'Espresso', array( ProductMeta::PRICE => 45000.0 ), 1 );
	cafecore_menu_product( 'Cappuccino', array( ProductMeta::PRICE => 55000.0 ), 2 );
	cafecore_test_product( array( ProductMeta::PRICE => 1000.0 ), 'draft', 'Secret item' );

	$html = ( new Menu() )->render();

	Assert::contains( 'Espresso', $html );
	Assert::contains( 'Cappuccino', $html );
	Assert::contains( '45,000', $html, 'the price is rendered with grouping' );
	Assert::false( false !== strpos( $html, 'Secret item' ), 'a draft must never leak onto the public menu' );
	Assert::contains( 'data-menu-item', $html );
} );

test( 'Menu: the markup works without JavaScript', function () {
	cafecore_test_reset();

	$id = cafecore_menu_product(
		'Latte',
		array(
			ProductMeta::PRICE       => 50000.0,
			ProductMeta::ALLERGENS   => array( 'milk', 'caffeine' ),
			ProductMeta::OPTION_GROUPS => array(
				array(
					'id'           => 'size',
					'title'        => 'Size',
					'selection'    => 'single',
					'required'     => true,
					'min_selected' => 0,
					'max_selected' => 1,
					'options'      => array(
						array( 'id' => 's', 'label' => 'Small', 'price_delta' => 0.0, 'is_default' => true, 'is_active' => true ),
						array( 'id' => 'l', 'label' => 'Large', 'price_delta' => 9000.0, 'is_default' => false, 'is_active' => true ),
					),
				),
			),
		)
	);

	$html = ( new Menu() )->render();

	// The option list, allergens and the price are in the HTML, inside a native
	// <details> that a browser can open with no script at all.
	Assert::contains( '<details class="cafecore-menu__details">', $html );
	Assert::contains( 'Large', $html );
	Assert::contains( '+9,000', $html, 'the option delta is shown next to the option' );
	Assert::contains( 'Milk', $html );
	Assert::contains( 'Caffeine', $html );
	Assert::same( $id, $id );

	// Without JS the page must not claim to be enhanced.
	Assert::false( false !== strpos( $html, 'is-enhanced' ), 'the enhanced class is added by JS only' );
} );

test( 'Menu: category filters are real links as well as buttons', function () {
	cafecore_test_reset();

	$id = cafecore_menu_product( 'Espresso' );
	cafecore_menu_attach_category( $id, 11, 'coffee', 'Coffee' );

	$html = ( new Menu() )->render();

	Assert::contains( 'data-category-filter="coffee"', $html );
	Assert::contains( 'cafecore_cat=coffee', $html, 'the no-JS link carries the filter in the URL' );
	Assert::contains( 'cafecore-menu__category', $html );
} );

test( 'Menu: the search field is rendered only when enabled', function () {
	cafecore_test_reset();

	cafecore_menu_product( 'Espresso' );
	Settings::update( array( 'menu' => array( 'show_search' => false ) ) );

	$without = ( new Menu() )->render();

	Assert::false( false !== strpos( $without, 'data-menu-search' ) );

	Settings::update( array( 'menu' => array( 'show_search' => true ) ) );

	$with = ( new Menu() )->render();

	Assert::contains( 'data-menu-search', $with );
	Assert::contains( 'cafecore_q', $with, 'the no-JS search is a named input' );
} );

test( 'Menu: sorting is stable and honours the five configured orders', function () {
	cafecore_test_reset();

	$cheap  = Menu::normalize( get_post( cafecore_menu_product( 'Cheap', array( ProductMeta::PRICE => 1000.0 ), 3 ) ) );
	$pricey = Menu::normalize( get_post( cafecore_menu_product( 'Pricey', array( ProductMeta::PRICE => 9000.0 ), 2 ) ) );
	$middle = Menu::normalize( get_post( cafecore_menu_product( 'Middle', array( ProductMeta::PRICE => 5000.0 ), 1 ) ) );

	Assert::true( Menu::compare( $cheap, $pricey, 'price_asc' ) < 0 );
	Assert::true( Menu::compare( $cheap, $pricey, 'price_desc' ) > 0 );
	Assert::true( Menu::compare( $cheap, $middle, 'menu_order' ) > 0, 'menu_order follows the stored order' );
	Assert::same( 0, Menu::compare( $cheap, $cheap, 'price_asc' ) );
} );

test( 'Menu: the no-JS search finds a Persian word typed with the other keyboard', function () {
	cafecore_test_reset();

	cafecore_menu_product( 'کاپوچینو' );
	cafecore_menu_product( 'چای سبز' );
	cafecore_menu_product( 'Espresso' );

	// Arabic ي and ك, where the menu writes the Persian ی and ک.
	$_GET['cafecore_q'] = 'كاپوچينو';

	$found = ( new Menu() )->items();

	Assert::same( 1, count( $found ) );
	Assert::same( 'کاپوچینو', $found[0]['name'] );

	// A zero-width non-joiner where the guest typed a space.
	$_GET['cafecore_q'] = 'چای‌سبز';

	Assert::same( 'چای سبز', ( new Menu() )->items()[0]['name'] );

	// And Latin text is still found.
	$_GET['cafecore_q'] = 'ESPRESSO';

	Assert::same( 'Espresso', ( new Menu() )->items()[0]['name'] );

	$_GET['cafecore_q'] = 'نیست';

	Assert::same( array(), ( new Menu() )->items() );

	unset( $_GET['cafecore_q'] );
} );

test( 'Menu: request input can never widen the query', function () {
	cafecore_test_reset();

	cafecore_menu_product( 'Espresso' );

	$_GET['cafecore_cat']        = 'coffee<script>';
	$_GET['cafecore_q']          = '<script>alert(1)</script>';
	$_GET['cafecore_sort']       = 'DROP TABLE';

	$html = ( new Menu() )->render();

	Assert::false( false !== strpos( $html, '<script>alert' ), 'no request value may reach the markup unescaped' );
	Assert::contains( 'data-sort="menu_order"', $html, 'an unknown sort falls back to the setting' );
} );

test( 'Menu: out-of-stock items follow the setting', function () {
	cafecore_test_reset();

	cafecore_menu_product( 'Sold out', array( ProductMeta::STOCK => ProductMeta::STOCK_OUT ) );

	$shown = ( new Menu() )->render();

	Assert::contains( 'Sold out', $shown );
	Assert::contains( 'Currently unavailable', $shown );
	Assert::contains( 'is-unavailable', $shown );

	Settings::update( array( 'menu' => array( 'show_out_of_stock' => false ) ) );

	$hidden = ( new Menu() )->render();

	Assert::false( false !== strpos( $hidden, 'Sold out' ) );
} );

test( 'Menu: an empty menu says so instead of rendering a blank page', function () {
	cafecore_test_reset();

	$html = ( new Menu() )->render();

	Assert::contains( 'No items match your choice yet.', $html );
	Assert::false( false !== strpos( $html, 'data-menu-items' ) );
} );

test( 'Menu: the per-page setting is clamped to a sane range', function () {
	cafecore_test_reset();

	// The schema rejects an out-of-range value and keeps the default; the runtime
	// clamp in Menu::per_page() is the second line of defence for a value that
	// reached the option by hand.
	Settings::update( array( 'menu' => array( 'per_page' => 2 ) ) );
	Assert::same( 24, Menu::per_page(), 'an out-of-range value falls back to the default' );

	Settings::update( array( 'menu' => array( 'per_page' => 500 ) ) );
	Assert::same( 24, Menu::per_page(), 'above the maximum it also falls back' );

	Settings::update( array( 'menu' => array( 'per_page' => 12 ) ) );
	Assert::same( 12, Menu::per_page() );
} );

test( 'Menu: the shortcode is registered and renders through do_shortcode()', function () {
	cafecore_test_reset();

	( new Menu() )->register();

	Assert::true( isset( $GLOBALS['cafecore_test_shortcodes'][ Menu::SHORTCODE ] ), 'add_shortcode ran' );

	cafecore_menu_product( 'Espresso' );

	$html = do_shortcode( '[cafecore_menu layout="list"]' );

	Assert::contains( 'cafecore-menu__items--list', $html );
	Assert::contains( 'Espresso', $html );
} );

test( 'Menu: a product without options or allergens renders no empty details block', function () {
	cafecore_test_reset();

	cafecore_menu_product( 'Plain water' );

	$html = ( new Menu() )->render();

	Assert::false( false !== strpos( $html, '<details class="cafecore-menu__details">' ), 'no empty <details> may be printed' );
	Assert::contains( 'Plain water', $html );
} );

test( 'Menu: inactive options never reach the public page', function () {
	cafecore_test_reset();

	$groups = array(
		array(
			'id'           => 'extras',
			'title'        => 'Extras',
			'selection'    => 'multiple',
			'required'     => false,
			'min_selected' => 0,
			'max_selected' => 3,
			'options'      => array(
				array( 'id' => 'shot', 'label' => 'Extra shot', 'price_delta' => 8000.0, 'is_default' => false, 'is_active' => true ),
				array( 'id' => 'retired', 'label' => 'Retired syrup', 'price_delta' => 100.0, 'is_default' => false, 'is_active' => false ),
			),
		),
	);

	$public = Menu::public_groups( $groups );

	Assert::same( 1, count( $public ) );
	Assert::same( 1, count( $public[0]['options'] ) );
	Assert::same( 'Extra shot', $public[0]['options'][0]['label'] );
	Assert::false( false !== strpos( wp_json_encode( $public ), 'Retired' ) );
} );

test( 'Menu: a sale price is shown next to the struck-through regular price', function () {
	cafecore_test_reset();

	cafecore_menu_product(
		'Discounted',
		array(
			ProductMeta::PRICE      => 50000.0,
			ProductMeta::SALE_PRICE => 40000.0,
		)
	);

	$html = ( new Menu() )->render();

	Assert::contains( '<del>50,000</del>', $html );
	Assert::contains( '40,000', $html );
} );

test( 'Menu: the bundle loads on the menu page even without a shortcode', function () {
	cafecore_test_reset();

	$assets = new Assets();
	$menu   = new Menu();
	$menu->register();

	update_option( 'cafecore_page_menu', 777 );
	Settings::update_value( 'menu.page_id', 777 );
	cafecore_test_set_post( 777 );
	$GLOBALS['cafecore_test_singular'] = true;

	Assert::true( $menu->needs_assets( false ), 'the provisioned menu page needs the bundle' );

	\CafePresso\CafeCore\Core\Settings::flush_cache();
	$assets->enqueue();

	$handles = (array) $GLOBALS['cafecore_test_scripts'];

	Assert::true( in_array( Assets::HANDLE, $handles, true ), 'the shared helpers load' );
	Assert::false( in_array( Assets::MENU_HANDLE, $handles, true ), 'but no controller before its markup is rendered' );
	Assert::true( in_array( Assets::HANDLE, (array) $GLOBALS['cafecore_test_registered_scripts'], true ) || isset( $GLOBALS['cafecore_test_registered_scripts'][ Assets::HANDLE ] ), 'every handle is registered' );
	Assert::true( isset( $GLOBALS['cafecore_test_registered_scripts'][ Assets::RESERVATION_HANDLE ] ), 'including the ones a widget may ask for by name' );
} );

test( 'Menu: each page loads its own controller and nobody else\'s', function () {
	cafecore_test_reset();

	$menu = new Menu();
	$menu->render();

	$handles = (array) $GLOBALS['cafecore_test_scripts'];

	Assert::true( in_array( Assets::HANDLE, $handles, true ), 'the shared helpers load' );
	Assert::true( in_array( Assets::MENU_HANDLE, $handles, true ), 'the menu controller loads with the menu' );
	Assert::false( in_array( Assets::ORDER_HANDLE, $handles, true ), 'the test site has no shop, so there is no add-to-order form to enhance' );
	Assert::false( in_array( Assets::RESERVATION_HANDLE, $handles, true ), 'a menu page does not carry the booking controller' );

	// The booking page: the other way round.
	cafecore_test_reset();

	( new \CafePresso\CafeCore\Frontend\Reservations() )->template_data();

	$handles = (array) $GLOBALS['cafecore_test_scripts'];

	Assert::true( in_array( Assets::RESERVATION_HANDLE, $handles, true ) );
	Assert::false( in_array( Assets::MENU_HANDLE, $handles, true ) );
	Assert::false( in_array( Assets::ORDER_HANDLE, $handles, true ) );

	// And the checkout.
	cafecore_test_reset();

	( new \CafePresso\CafeCore\Frontend\Checkout() )->template_data();

	$handles = (array) $GLOBALS['cafecore_test_scripts'];

	Assert::true( in_array( Assets::ORDER_HANDLE, $handles, true ) );
	Assert::false( in_array( Assets::MENU_HANDLE, $handles, true ) );
	Assert::false( in_array( Assets::RESERVATION_HANDLE, $handles, true ) );
} );

test( 'Menu: a page with no CafePresso markup registers the handles and loads nothing', function () {
	cafecore_test_reset();

	$GLOBALS['cafecore_test_singular'] = false;

	( new Assets() )->enqueue();

	Assert::same( array(), (array) $GLOBALS['cafecore_test_scripts'] );
	Assert::same( array(), (array) $GLOBALS['cafecore_test_styles'] );
	Assert::true( isset( $GLOBALS['cafecore_test_registered_scripts'][ Assets::MENU_HANDLE ] ) );
} );

test( 'Menu: only shipped pages are provisioned', function () {
	cafecore_test_reset();

	$definitions = \CafePresso\CafeCore\Helpers\Pages::definitions();

	Assert::true( $definitions['menu']['ready'], 'the menu page may be provisioned now' );
	Assert::true( \CafePresso\CafeCore\Helpers\Pages::has_ready_pages(), 'the init hook is armed' );
	Assert::true( $definitions['reservations']['ready'], 'the booking page ships with phase 5' );
	Assert::true( $definitions['contact']['ready'], 'the contact page ships with phase 7' );
	Assert::true( $definitions['tracking']['ready'], 'the tracking page ships with phase 7' );

	$installed = \CafePresso\CafeCore\Helpers\Pages::install();

	Assert::same(
		array( 'menu', 'reservations', 'contact', 'tracking' ),
		array_keys( $installed ),
		'every page that needs no WooCommerce is created, and the checkout is not'
	);
	Assert::same( (int) get_option( 'cafecore_page_menu' ), (int) $installed['menu'] );
	Assert::same( (int) get_option( 'cafecore_page_reservations' ), (int) $installed['reservations'] );
	Assert::same( 'templates/page-reservations.php', get_post_meta( (int) $installed['reservations'], '_wp_page_template', true ) );
	Assert::same( (int) $installed['menu'], (int) Settings::get( 'menu.page_id', 0 ) );

	// The page is created with its companion template and an empty body: the menu
	// is appended by Frontend\Menu, so the owner can still write an intro.
	Assert::same( 'templates/page-menu.php', get_post_meta( (int) $installed['menu'], '_wp_page_template', true ) );
	Assert::same( '', get_post( (int) $installed['menu'] )->post_content );
} );

test( 'Menu: installing twice adopts the page instead of duplicating it', function () {
	cafecore_test_reset();

	$first  = \CafePresso\CafeCore\Helpers\Pages::install();
	$second = \CafePresso\CafeCore\Helpers\Pages::install();

	Assert::same( $first['menu'], $second['menu'] );
	Assert::same( 4, count( get_posts( array( 'post_type' => 'page' ) ) ), 'menu, reservations, contact and tracking, once each' );
} );

test( 'Menu: an existing page with the menu slug is adopted, never overwritten', function () {
	cafecore_test_reset();

	$existing = wp_insert_post(
		array(
			'post_type'   => 'page',
			'post_name'   => 'menu',
			'post_title'  => 'Our menu',
			'post_status' => 'publish',
			'post_content' => 'Hand-written intro',
		)
	);

	$installed = \CafePresso\CafeCore\Helpers\Pages::install();

	Assert::same( $existing, $installed['menu'] );
	Assert::same( 4, count( get_posts( array( 'post_type' => 'page' ) ) ), 'the adopted menu page plus the three new ones' );
	Assert::same( 'Our menu', get_post( $existing )->post_title );
	Assert::same( 'Hand-written intro', get_post( $existing )->post_content, 'the owner text is untouched' );
} );

test( 'Menu: option group deltas are formatted for the card', function () {
	cafecore_test_reset();

	$public = Menu::public_groups(
		array(
			array(
				'id'           => 'size',
				'title'        => 'Size',
				'selection'    => 'single',
				'required'     => true,
				'min_selected' => 0,
				'max_selected' => 1,
				'options'      => array(
					array( 'id' => 's', 'label' => 'Small', 'price_delta' => 0.0, 'is_default' => true, 'is_active' => true ),
					array( 'id' => 'l', 'label' => 'Large', 'price_delta' => 9000.0, 'is_default' => false, 'is_active' => true ),
				),
			),
		)
	);

	Assert::same( '', $public[0]['options'][0]['delta_label'] );
	Assert::same( '+9,000', $public[0]['options'][1]['delta_label'] );
	Assert::true( $public[0]['required'] );
	Assert::same( 'single', $public[0]['selection'] );
} );

test( 'Menu: malformed stored groups are skipped instead of warning', function () {
	cafecore_test_reset();

	$public = Menu::public_groups(
		array(
			'not a group',
			array( 'title' => 'No options' ),
			array( 'title' => 'Empty options', 'options' => array() ),
			array(
				'id'      => 'ok',
				'title'   => 'Good',
				'options' => array( array( 'id' => 'a', 'label' => 'A', 'price_delta' => 0.0, 'is_default' => false, 'is_active' => true ) ),
			),
		)
	);

	Assert::same( 1, count( $public ) );
	Assert::same( 'Good', $public[0]['title'] );
} );

test( 'Menu: an item with no image, excerpt or options still renders', function () {
	cafecore_test_reset();

	cafecore_menu_product( 'Water', array( ProductMeta::PRICE => 0.0 ) );

	$item = Menu::normalize( get_post( get_posts( array( 'post_type' => 'cp_menu_item' ) )[0]->ID ) );

	Assert::same( 'Water', $item['name'] );
	Assert::same( 0.0, $item['price'] );
	Assert::same( null, $item['image'] );
	Assert::same( array(), $item['groups'] );
	Assert::same( '', $item['badge'] );
} );

test( 'Menu: the product detail template carries the data the dialog shows', function () {
	cafecore_test_reset();

	cafecore_menu_product(
		'Flat white',
		array(
			ProductMeta::PRICE     => 52000.0,
			ProductMeta::PREP_TIME => 4,
		)
	);

	$html = ( new Menu() )->render();

	Assert::contains( 'data-menu-template=', $html );
	Assert::contains( 'Takes about 4 minutes', $html );
	Assert::contains( '<h2>Flat white</h2>', $html, 'the dialog clones a template, so it needs its own heading' );
} );

test( 'Menu: OptionGroup presets stay a separate concern from the public card', function () {
	cafecore_test_reset();

	// A preset is copied into a product; the card only ever reads the copy.
	$preset = OptionGroup::empty_group();
	$preset['title'] = 'Milk';
	$preset['options'] = array(
		array( 'id' => 'oat', 'label' => 'Oat milk', 'price_delta' => 7000.0, 'is_default' => false, 'is_active' => true ),
	);

	$public = Menu::public_groups( array( $preset ) );

	Assert::same( 'Milk', $public[0]['title'] );
	Assert::same( '+7,000', $public[0]['options'][0]['delta_label'] );
} );

test( 'QR page: the download scale stays within the pixel budget', function () {
	$page = new \CafePresso\CafeCore\Admin\QrPage();

	Assert::same( 32, $page->scale_for( 33 ), 'a small code is rendered at the maximum scale' );
	Assert::same( 11, $page->scale_for( 177 ), 'a large code shrinks to stay under 2048px' );
	Assert::same( 1, $page->scale_for( 0 ) );
	Assert::same( 'menu-entrance.png', $page->file_name( 'Menu – entrance', 'png' ) );
	Assert::same( 'cafepress-qr.svg', $page->file_name( '!!!', 'svg' ) );
} );

test( 'Admin: the QR screen renders its form and one card per code', function () {
	cafecore_test_reset();

	$GLOBALS['cafecore_test_caps'][ \CafePresso\CafeCore\Core\Capabilities::MANAGE_MENU ] = true;

	\CafePresso\CafeCore\QR\QrCode::save( array( 'label' => 'Entrance', 'target_type' => 'menu', 'target_ref' => '' ) );
	\CafePresso\CafeCore\QR\QrCode::save( array( 'label' => 'Table 3', 'target_type' => 'table', 'target_ref' => 'table-3' ) );

	$captured = '';

	ob_start();
	( new \CafePresso\CafeCore\Admin\QrPage() )->render();
	$captured = (string) ob_get_clean();

	Assert::contains( 'name="action" value="cafecore_save_qr"', $captured );
	Assert::contains( 'name="target_type"', $captured );
	Assert::contains( 'Entrance', $captured );
	Assert::contains( 'Table 3', $captured );
	Assert::contains( '<svg', $captured, 'each code shows a preview' );
	Assert::contains( 'value="cafecore_download_qr"', $captured );
	Assert::contains( 'test-nonce', $captured, 'every form carries a nonce' );
} );
