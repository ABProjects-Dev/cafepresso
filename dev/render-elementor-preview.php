<?php
/**
 * Renders a static preview of every Elementor widget.
 *
 * Same idea as `dev/render-reservations-preview.php`: the real widget classes, the
 * real templates, sample data and the real stylesheets, so the markup and the look
 * can be reviewed — and inspected by jsdom — without WordPress or Elementor.
 *
 * The preview forces the editor flag on, so the "nothing to show" states are visible
 * too; each section is labelled with the widget name.
 *
 * Usage:  php dev/render-elementor-preview.php [output-dir]
 *         (default: dev/elementor-preview)
 *
 * @package CafePresso\DevTools
 */

declare(strict_types=1);

$root = dirname( __DIR__ );

// `require_once`: tools/check-accessibility.php renders the previews in-process.
require_once $root . '/cafepresso/tests/bootstrap.php';

use CafePresso\CafeCore\Core\Settings;
use CafePresso\CafeCore\Elementor\ElementorSupport;
use CafePresso\CafeCore\Options\SpecialHours;
use CafePresso\CafeCore\Products\ProductMeta;

$output = $argv[1] ?? $root . '/dev/elementor-preview';

if ( ! is_dir( $output ) && ! mkdir( $output, 0755, true ) && ! is_dir( $output ) ) {
	fwrite( STDERR, "Could not create {$output}\n" );
	exit( 1 );
}

cafecore_test_reset();
SpecialHours::flush_cache();

// ---------------------------------------------------------------- sample site --

$week = array();

foreach ( array( 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday' ) as $day ) {
	$week[ $day ] = array(
		'closed' => 'friday' === $day,
		'open'   => '09:00',
		'close'  => '23:00',
	);
}

update_option( 'cafecore_page_menu', 601 );
update_option( 'cafecore_page_reservations', 602 );
update_option( 'cafecore_page_checkout', 603 );
$GLOBALS['cafecore_test_permalinks'][601] = 'https://example.test/menu';
$GLOBALS['cafecore_test_permalinks'][602] = 'https://example.test/book';
$GLOBALS['cafecore_test_permalinks'][603] = 'https://example.test/order';

Settings::update(
	array(
		'general'      => array(
			'business_name'  => 'Kafe Neshiman',
			'tagline'        => 'Slow coffee, fast mornings',
			'numeral_system' => 'latin',
			'currency_mode'  => 'none',
		),
		'contact'      => array(
			'phone'    => '+49 69 123456',
			'whatsapp' => '+49 176 1234567',
			'email'    => 'hi@example.test',
			'address'  => 'Zeil 1, 60313 Frankfurt',
			'social'   => array(
				'instagram' => 'https://instagram.com/neshiman',
				'telegram'  => 'https://t.me/neshiman',
			),
		),
		'hours'        => array(
			'weekly'           => $week,
			'slot_resolution'  => 30,
			'last_reservation' => 30,
		),
		'menu'         => array(
			'page_id'         => 601,
			'enable_ordering' => false,
		),
		'reservations' => array(
			'page_id'      => 602,
			'enabled'      => true,
			'max_party_size' => 8,
		),
	)
);

$products = array(
	array( 'Espresso', 25000.0, 'Ristretto, 25 ml. The whole point.' ),
	array( 'Flat white', 42000.0, 'Two ristretti and silk.' ),
	array( 'Filter — Ethiopia', 45000.0, 'Bergamot, peach, black tea.' ),
	array( 'Filter — Colombia', 43000.0, 'Cocoa, red apple.' ),
	array( 'Cardamom bun', 38000.0, 'Baked at 6, gone by 11.' ),
	array( 'Cheesecake', 46000.0, 'Basque, burnt on purpose.' ),
);

foreach ( $products as $index => $product ) {
	$id = cafecore_test_product(
		array(
			ProductMeta::PRICE => $product[1],
			ProductMeta::STOCK => ProductMeta::STOCK_IN,
		),
		'publish',
		$product[0]
	);

	$GLOBALS['cafecore_test_posts'][ $id ]->post_excerpt = $product[2];
	$GLOBALS['cafecore_test_posts'][ $id ]->menu_order   = $index;
}

// Two categories, so the category grid is not the empty state in the preview.
foreach ( array( array( 71, 'coffee', 'Coffee' ), array( 72, 'bakery', 'Bakery' ) ) as $term_spec ) {
	$GLOBALS['cafecore_test_terms'][0]['cp_menu_category'][ $term_spec[0] ] = new WP_Term(
		array(
			'term_id'  => $term_spec[0],
			'taxonomy' => 'cp_menu_category',
			'name'     => $term_spec[2],
			'slug'     => $term_spec[1],
			'count'    => 3,
			'parent'   => 0,
		)
	);
}

$GLOBALS['cafecore_test_attachments'] = array(
	11 => 'https://example.test/latte.jpg',
	12 => 'https://example.test/beans.jpg',
	13 => 'https://example.test/room.jpg',
);

// ------------------------------------------------------------------- rendering --

$GLOBALS['cafecore_test_elementor_edit'] = true;

/**
 * Settings per widget, as an owner would set them.
 *
 * @return array<string,array<string,mixed>>
 */
$settings = array(
	'Menu_Widget'      => array(
		'show_heading' => 'yes',
		'heading'      => 'Our menu',
		'limit'        => 4,
	),
	'Featured_Items'   => array(
		'show_heading' => 'yes',
		'heading'      => 'Today',
	),
	'Categories'       => array( 'show_heading' => 'yes', 'heading' => 'Browse' ),
	'Opening_Hours'    => array( 'show_heading' => 'yes', 'heading' => 'Opening hours' ),
	'Business_Card'    => array(),
	'Contact_Form'     => array( 'show_heading' => 'yes', 'heading' => 'Find us' ),
	'Map'              => array( 'show_heading' => 'yes', 'heading' => 'Where' ),
	'Reservation_Form' => array(),
	'Booking_Button'   => array( 'note' => 'Tables of up to 8, booked online.' ),
	'Order_Button'     => array( 'note' => 'Ordering opens with the shop.' ),
	'Qr_Code'          => array( 'show_url' => 'yes' ),
	'Gallery'          => array(
		'show_heading' => 'yes',
		'heading'      => 'The room',
		'gallery'      => array( array( 'id' => 11 ), array( 'id' => 12 ), array( 'id' => 13 ) ),
	),
	'Testimonials'     => array(
		'show_heading' => 'yes',
		'heading'      => 'What guests say',
		'quotes'       => array(
			array(
				'quote'  => 'The flat white is the best in the city, and I have done the research.',
				'name'   => 'Sara M.',
				'role'   => 'regular since 2019',
				'rating' => 5,
			),
			array(
				'quote'  => 'They remember my order. That is the whole business, really.',
				'name'   => 'Daniel K.',
				'rating' => 4,
			),
		),
	),
	'Price_List'       => array(
		'show_heading' => 'yes',
		'heading'      => 'Coffee to take home',
		'rows'         => array(
			array(
				'title'       => 'Ethiopia, 250 g',
				'description' => 'Washed, light roast.',
				'price'       => 12.5,
				'note'        => 'whole bean',
			),
			array(
				'title'       => 'House blend, 1 kg',
				'description' => 'For the office.',
				'price'       => 38.0,
			),
		),
	),
	'Hero'             => array(
		'show_heading'    => 'yes',
		'heading'         => 'Kafe Neshiman',
		'heading_tag'     => 'h1',
		'text'            => 'A small room, a long counter, and coffee we can explain.',
		'image'           => array( 'url' => 'https://example.test/hero.jpg', 'id' => 0 ),
		'secondary_label' => 'See the menu',
	),
	'Call_To_Action'   => array(
		'text'      => 'Tables of up to eight, booked in under a minute.',
		'label'     => 'Book a table',
		'link_type' => 'reservations',
	),
	'Notice'           => array(
		'text'  => 'We are closed on Friday for a delivery. Back on Saturday at 9.',
		'title' => 'Holiday hours',
		'type'  => 'warning',
	),
	'Social_Links'     => array( 'show_heading' => 'yes', 'heading' => 'Follow along' ),
);

$sections = array();

foreach ( ElementorSupport::widget_classes() as $class ) {
	$short  = substr( $class, strrpos( $class, '\\' ) + 1 );
	$widget = new $class( $settings[ $short ] ?? array() );

	$sections[] = '<section class="preview-widget">'
		. '<h2 class="preview-label">' . htmlspecialchars( $short, ENT_QUOTES ) . '</h2>'
		. $widget->render_to_string()
		. '</section>';
}

$body = '<div class="preview-page">' . implode( "\n", $sections ) . '</div>';

$css = (string) file_get_contents( $root . '/cafepresso/assets/css/frontend.css' )
	. "\n"
	. (string) file_get_contents( $root . '/cafepresso/assets/css/elementor.css' )
	. <<<'CSS'

body { margin: 0; background: #f7f3ee; color: #2b211b; font-family: system-ui, -apple-system, "Segoe UI", sans-serif; }
.preview-page { max-width: 900px; margin: 0 auto; padding: 32px 20px 64px; }
.preview-widget { margin: 0 0 40px; padding: 24px; border-radius: 16px; background: #fff; box-shadow: 0 1px 2px rgb(0 0 0 / 6%); }
.preview-label { margin: 0 0 16px; font: 600 12px/1 ui-monospace, monospace; letter-spacing: .08em; text-transform: uppercase; color: #8a7565; }
CSS;

$html = '<!doctype html><html lang="en"><head><meta charset="utf-8">'
	. '<meta name="viewport" content="width=device-width, initial-scale=1">'
	. '<title>CafePresso widgets</title>'
	. '<style>' . $css . '</style></head><body>' . $body . '</body></html>';

file_put_contents( $output . '/widgets.html', $html );
file_put_contents( $output . '/frontend.css', (string) file_get_contents( $root . '/cafepresso/assets/css/frontend.css' ) );
file_put_contents( $output . '/elementor.css', (string) file_get_contents( $root . '/cafepresso/assets/css/elementor.css' ) );

printf( "Wrote %s/widgets.html (%d widgets, %d bytes)\n", $output, count( $sections ), strlen( $html ) );
