<?php
/**
 * Renders a static preview of the public menu.
 *
 * Why: the unit tests assert on the markup, but a menu is a *look*. This script
 * renders the real template with real sample data and copies the real CSS/JS next
 * to it, so the page can be opened in a browser (or served by
 * `python3 -m http.server`) with no WordPress, no database and no build step.
 *
 * Usage:  php dev/render-menu-preview.php [output-dir]
 *         (default: dev/menu-preview)
 *
 * The output is a development artifact and must not be shipped in the ZIP.
 *
 * @package CafePresso\DevTools
 */

declare(strict_types=1);

$root = dirname( __DIR__ );

// `require_once`: tools/check-accessibility.php renders this same preview in-process.
require_once $root . '/cafepresso/tests/bootstrap.php';

use CafePresso\CafeCore\Core\Settings;
use CafePresso\CafeCore\Frontend\Menu;
use CafePresso\CafeCore\Products\ProductMeta;

$output = $argv[1] ?? $root . '/dev/menu-preview';

if ( ! is_dir( $output ) && ! mkdir( $output, 0755, true ) && ! is_dir( $output ) ) {
	fwrite( STDERR, "Could not create {$output}\n" );
	exit( 1 );
}

cafecore_test_reset();

/* -------------------------------------------------------------------------
 * Sample data: a small cafe menu, chosen to exercise every branch of the
 * template (image, sale, out of stock, options, allergens, badge, prep time).
 * ---------------------------------------------------------------------- */

$categories = array(
	11 => array( 'coffee', 'Coffee' ),
	12 => array( 'tea', 'Tea & herbal' ),
	13 => array( 'cake', 'Cakes' ),
);

foreach ( $categories as $term_id => $term ) {
	$GLOBALS['cafecore_test_terms'][0]['cp_menu_category'][ $term_id ] = new WP_Term(
		array(
			'term_id'  => $term_id,
			'taxonomy' => 'cp_menu_category',
			'name'     => $term[1],
			'slug'     => $term[0],
			'count'    => 4,
		)
	);
}

$GLOBALS['cafecore_test_term_meta'][11]['_cp_color'] = '#a3592b';

/**
 * @param string $title   Title.
 * @param int    $price   Price.
 * @param string $excerpt Excerpt.
 * @param int    $term_id Category term id.
 * @param array  $meta    Extra meta.
 * @param int    $order   Menu order.
 * @return void
 */
function preview_item( string $title, float $price, string $excerpt, int $term_id, array $meta = array(), int $order = 0 ): void {
	$id = cafecore_test_product(
		array_merge(
			array(
				ProductMeta::PRICE => $price,
				ProductMeta::STOCK => ProductMeta::STOCK_IN,
			),
			$meta
		),
		'publish',
		$title
	);

	$GLOBALS['cafecore_test_posts'][ $id ]->post_excerpt = $excerpt;
	$GLOBALS['cafecore_test_posts'][ $id ]->menu_order   = $order;
	$GLOBALS['cafecore_test_terms'][ $id ]['cp_menu_category'][] = $GLOBALS['cafecore_test_terms'][0]['cp_menu_category'][ $term_id ];
}

$size_group = array(
	'id'           => 'size',
	'title'        => 'Size',
	'selection'    => 'single',
	'required'     => true,
	'min_selected' => 0,
	'max_selected' => 1,
	'options'      => array(
		array( 'id' => 's', 'label' => 'Small', 'price_delta' => 0.0, 'is_default' => true, 'is_active' => true ),
		array( 'id' => 'm', 'label' => 'Medium', 'price_delta' => 8000.0, 'is_default' => false, 'is_active' => true ),
		array( 'id' => 'l', 'label' => 'Large', 'price_delta' => 14000.0, 'is_default' => false, 'is_active' => true ),
	),
);

$milk_group = array(
	'id'           => 'milk',
	'title'        => 'Milk',
	'selection'    => 'single',
	'required'     => true,
	'min_selected' => 0,
	'max_selected' => 1,
	'options'      => array(
		array( 'id' => 'whole', 'label' => 'Whole milk', 'price_delta' => 0.0, 'is_default' => true, 'is_active' => true ),
		array( 'id' => 'oat', 'label' => 'Oat milk', 'price_delta' => 10000.0, 'is_default' => false, 'is_active' => true ),
		array( 'id' => 'soy', 'label' => 'Soy milk', 'price_delta' => 10000.0, 'is_default' => false, 'is_active' => true ),
	),
);

preview_item(
	'Espresso',
	35000.0,
	'A double shot of our house blend — chocolate, dried fig, a long finish.',
	11,
	array(
		ProductMeta::OPTION_GROUPS => array( $size_group ),
		ProductMeta::ALLERGENS     => array( 'caffeine' ),
		ProductMeta::BADGE         => 'House favourite',
		ProductMeta::PREP_TIME     => 2,
	),
	1
);

preview_item(
	'Cappuccino',
	45000.0,
	'Equal parts espresso, steamed milk and foam.',
	11,
	array(
		ProductMeta::OPTION_GROUPS => array( $size_group, $milk_group ),
		ProductMeta::ALLERGENS     => array( 'milk', 'caffeine' ),
		ProductMeta::PREP_TIME     => 4,
	),
	2
);

preview_item(
	'Flat white',
	48000.0,
	'Ristretto base, thin microfoam, no dry foam.',
	11,
	array(
		ProductMeta::OPTION_GROUPS => array( $milk_group ),
		ProductMeta::ALLERGENS     => array( 'milk', 'caffeine' ),
		ProductMeta::IS_POPULAR    => true,
	),
	3
);

preview_item(
	'Iced latte',
	52000.0,
	'Served over ice with cold milk; oat milk works well here.',
	11,
	array(
		ProductMeta::SALE_PRICE    => 44000.0,
		ProductMeta::OPTION_GROUPS => array( $milk_group ),
		ProductMeta::ALLERGENS     => array( 'milk', 'caffeine' ),
	),
	4
);

// A Persian dish, so the live search can be checked with the Arabic spelling of
// the same word (the behaviour suite types "كاپوچينو" and expects this one).
preview_item(
	'کاپوچینو',
	45000.0,
	'قهوه اسپرسو با شیر بخارداده و کف شیر.',
	11,
	array(
		ProductMeta::OPTION_GROUPS => array( $size_group ),
		ProductMeta::ALLERGENS     => array( 'milk', 'caffeine' ),
	),
	8
);

preview_item(
	'Saffron & rose tea',
	30000.0,
	'Loose leaf, brewed to order in a small pot.',
	12,
	array( ProductMeta::PREP_TIME => 6 ),
	5
);

preview_item(
	'Mint tea',
	26000.0,
	'Fresh mint, honey on the side.',
	12,
	array( ProductMeta::STOCK => ProductMeta::STOCK_OUT ),
	6
);

preview_item(
	'Cardamom bun',
	32000.0,
	'Baked every morning; best warm.',
	13,
	array(
		ProductMeta::ALLERGENS => array( 'gluten', 'milk', 'eggs' ),
		ProductMeta::BADGE     => 'Baked today',
	),
	7
);

preview_item(
	'Pistachio cake',
	38000.0,
	'Ground pistachio, orange blossom, thick yoghurt.',
	13,
	array( ProductMeta::ALLERGENS => array( 'gluten', 'milk', 'eggs', 'nuts' ) ),
	8
);

/* -------------------------------------------------------------------------
 * Settings used by the template.
 * ---------------------------------------------------------------------- */

Settings::update(
	array(
		'menu'    => array(
			'layout'       => 'grid',
			'per_page'     => 6,
			'show_search'  => true,
			'default_sort' => 'menu_order',
		),
	)
);

$menu = new Menu();
$html = $menu->render();

/* -------------------------------------------------------------------------
 * Write the standalone page.
 * ---------------------------------------------------------------------- */

$css = (string) file_get_contents( $root . '/cafepresso/assets/css/frontend.css' );
$js  = (string) file_get_contents( $root . '/cafepresso/assets/js/frontend.js' );
$app = (string) file_get_contents( $root . '/cafepresso/assets/js/menu.js' );

file_put_contents( $output . '/frontend.css', $css );
file_put_contents( $output . '/frontend.js', $js );
file_put_contents( $output . '/menu.js', $app );

$page = "<!doctype html>\n"
	. "<html lang=\"en\" dir=\"ltr\">\n<head>\n<meta charset=\"utf-8\">\n"
	. "<meta name=\"viewport\" content=\"width=device-width, initial-scale=1\">\n"
	. "<title>Menu preview — CafePresso</title>\n"
	. "<link rel=\"stylesheet\" href=\"frontend.css\">\n"
	. "<style>body{margin:0;padding:24px;font:16px/1.5 system-ui,sans-serif;background:#faf7f2;color:#2b211b}"
	. ".cp-shell{max-width:1100px;margin:0 auto}.cp-note{max-width:1100px;margin:0 auto 16px;padding:12px 16px;"
	. "border:1px dashed #a3592b;border-radius:12px;background:#fff;font-size:14px}</style>\n"
	. "</head>\n<body>\n"
	. "<p class=\"cp-note\"><strong>Static preview.</strong> The real template, rendered by "
	. "<code>dev/render-menu-preview.php</code> with sample data. Search, sorting, category tabs, "
	. "pagination and the product dialog are live.</p>\n"
	. "<div class=\"cp-shell\">\n"
	. $html
	. "\n</div>\n<script>window.cafecoreData = { restUrl: '', nonce: '', homeUrl: '/', i18n: {"
	. "close: 'Close', noResults: 'No items found.', previous: 'Previous page', next: 'Next page', items: 'items'"
	. "} };</script>\n<script src=\"frontend.js\"></script>\n<script src=\"menu.js\"></script>\n"
	. "</body>\n</html>\n";

file_put_contents( $output . '/index.html', $page );

printf( "Wrote %s/index.html (%d bytes), plus frontend.css, frontend.js and menu.js\n", $output, strlen( $page ) );
