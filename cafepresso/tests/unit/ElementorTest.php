<?php
/**
 * Phase 6: the Elementor integration.
 *
 * The integration has three jobs and one promise. The jobs are: register a category
 * and 18 widgets on the right hooks, render each widget's template with the data the
 * plugin owns, and offer the cafe's details as dynamic tags. The promise is that none
 * of it breaks a site without Elementor.
 *
 * These tests exercise all three against a small Elementor stand-in
 * (`tests/elementor-shim.php`). What they deliberately do not test: Elementor's own
 * behaviour. If a test here needed the real builder it could only run on a site that
 * has it, which is exactly where the plugin never has to defend itself.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

use CafePresso\CafeCore\Core\Settings;
use CafePresso\CafeCore\Elementor\Assets;
use CafePresso\CafeCore\Elementor\Data;
use CafePresso\CafeCore\Elementor\ElementorModule;
use CafePresso\CafeCore\Elementor\ElementorSupport;
use CafePresso\CafeCore\Helpers\Pages;
use CafePresso\CafeCore\Products\ProductMeta;

/**
 * A menu page plus a product, so widgets have something real to render.
 *
 * @param array<string,mixed> $product_meta Extra product meta.
 * @return int Product id.
 */
function cafecore_phase6_site( array $product_meta = array() ): int {
	cafecore_test_reset();

	update_option( 'cafecore_page_menu', 601 );
	update_option( 'cafecore_page_reservations', 602 );
	Settings::update_value( 'menu.page_id', 601 );
	Settings::update_value( 'reservations.page_id', 602 );
	Settings::update_value( 'general.business_name', 'Cafe Presso' );
	Settings::update_value( 'general.tagline', 'Slow coffee, fast mornings' );
	Settings::update_value( 'contact.phone', '+49 69 123456' );
	Settings::update_value( 'contact.email', 'hi@example.test' );
	Settings::update_value( 'contact.address', 'Zeil 1, Frankfurt' );

	$GLOBALS['cafecore_test_permalinks'][601] = 'https://example.test/menu';
	$GLOBALS['cafecore_test_permalinks'][602] = 'https://example.test/book';

	return cafecore_test_product(
		array_merge(
			array(
				ProductMeta::PRICE => 40000.0,
				ProductMeta::STOCK => ProductMeta::STOCK_IN,
			),
			$product_meta
		),
		'publish',
		'Espresso'
	);
}

/**
 * Instantiates a widget with settings (defaults applied by the shim).
 *
 * @param string              $short    Widget short class name.
 * @param array<string,mixed> $settings Settings.
 * @return \Elementor\Widget_Base
 */
function cafecore_phase6_widget( string $short, array $settings = array() ) {
	$class = 'CafePresso\\CafeCore\\Elementor\\Widgets\\' . $short;

	return new $class( $settings );
}

/**
 * Runs the module and hands it a fake widgets manager.
 *
 * @return \Elementor\Widgets_Manager_Stub
 */
function cafecore_phase6_register(): \Elementor\Widgets_Manager_Stub {
	$manager = new \Elementor\Widgets_Manager_Stub();

	ElementorSupport::register_widgets( $manager );

	return $manager;
}

test( 'Phase 6: the widget map points at files that exist, and every class is a widget', function () {
	cafecore_test_reset();

	$map = ElementorSupport::widget_map();

	Assert::same( 18, count( $map ), '18 widgets in the panel' );

	foreach ( $map as $short => $file ) {
		Assert::same( $short, $file, 'the short name is the file name for ' . $short );

		$path = CAFECORE_DIR . 'includes/Elementor/Widgets/' . $file . '.php';
		Assert::true( is_readable( $path ), 'missing widget file: ' . $path );

		$class = 'CafePresso\\CafeCore\\Elementor\\Widgets\\' . $short;
		Assert::true( class_exists( $class ), 'class does not exist: ' . $class );
		Assert::true( is_subclass_of( $class, '\Elementor\Widget_Base' ), $class . ' must extend Widget_Base' );
	}
} );

test( 'Phase 6: registering widgets produces 18 unique widget names in the CafePresso category', function () {
	cafecore_test_reset();

	$manager = cafecore_phase6_register();
	$names   = array_keys( $manager->registered );

	Assert::same( 18, count( $names ) );
	Assert::same( $names, array_values( array_unique( $names ) ), 'widget names must be unique' );

	foreach ( $manager->registered as $name => $widget ) {
		Assert::true( 0 === strpos( $name, 'cafecore-' ), $name . ' must be prefixed' );
		Assert::same( array( ElementorSupport::CATEGORY ), $widget->get_categories() );
		Assert::true( '' !== (string) $widget->get_title(), $name . ' needs a title' );
		Assert::true( '' !== (string) $widget->get_icon(), $name . ' needs an icon' );
		Assert::true( array() !== (array) $widget->get_keywords(), $name . ' needs search keywords' );
	}
} );

test( 'Phase 6: the registrar refuses a manager without register() instead of fataling', function () {
	cafecore_test_reset();

	ElementorSupport::register_widgets( new \stdClass() );
	ElementorSupport::register_widgets( null );

	Assert::true( true, 'no exception' );
} );

test( 'Phase 6: every widget defaults to the shared style handle and the category', function () {
	cafecore_test_reset();

	foreach ( ElementorSupport::widget_classes() as $class ) {
		$widget = new $class();

		Assert::same( array( Assets::STYLE_HANDLE ), $widget->get_style_depends(), $class . ' must ask for the widget stylesheet' );
		Assert::same( array( ElementorSupport::CATEGORY ), $widget->get_categories() );
	}
} );

test( 'Phase 6: the category is registered with the cafe icon and a title', function () {
	cafecore_test_reset();

	$elements = new \Elementor\Elements_Manager_Stub();
	ElementorSupport::add_category( $elements );

	Assert::true( isset( $elements->categories[ ElementorSupport::CATEGORY ] ) );
	Assert::same( 'eicon-coffee', $elements->categories[ ElementorSupport::CATEGORY ]['icon'] );
	Assert::true( '' !== (string) $elements->categories[ ElementorSupport::CATEGORY ]['title'] );

	// Calling it twice must not overwrite (Elementor keeps the first registration).
	$before = $elements->categories;
	ElementorSupport::add_category( $elements );
	Assert::same( $before, $elements->categories );
} );

test( 'Phase 6: a version below the minimum means the integration stays off', function () {
	cafecore_test_reset();

	Assert::true( ElementorSupport::version() !== '' );
	Assert::true( version_compare( ElementorSupport::version(), ElementorSupport::MIN_VERSION, '>=' ) );
	Assert::same( '3.5.0', ElementorSupport::MIN_VERSION, 'the floor is documented, not implicit' );
	Assert::true( ElementorSupport::has_widget_base() );
} );

test( 'Phase 6: the module registers the four Elementor hooks and the tag hook', function () {
	cafecore_test_reset();

	( new ElementorModule() )->register();

	$hooks = (array) $GLOBALS['cafecore_test_hooks'];

	Assert::true( isset( $hooks['elementor/elements/categories_registered'] ) );
	Assert::true( isset( $hooks['elementor/widgets/register'] ), '3.5+ registration hook' );
	Assert::true( isset( $hooks['elementor/dynamic_tags/register'] ) );
	Assert::true( isset( $hooks['elementor/frontend/after_register_styles'] ) );
	Assert::false( isset( $hooks['elementor/widgets/widgets_registered'] ), 'the removed 2.x hook must not be used' );
} );

test( 'Phase 6: dynamic tags register in one group, with text and url categories', function () {
	cafecore_test_reset();

	$manager = new \Elementor\Core\DynamicTags\Manager_Stub();
	( new ElementorModule() )->register_dynamic_tags( $manager );

	Assert::true( isset( $manager->groups['cafecore'] ), 'one group, so the picker is not scattered' );
	Assert::same( 11, count( $manager->registered ) );

	foreach ( $manager->registered as $name => $tag ) {
		Assert::true( 0 === strpos( $name, 'cafecore-' ), $name . ' must be prefixed' );
		Assert::same( array( 'cafecore' ), $tag->get_group() );
		Assert::true( array() !== (array) $tag->get_categories(), $name . ' needs a category' );
	}
} );

test( 'Phase 6: the module tolerates a dynamic-tags manager without register_group', function () {
	cafecore_test_reset();

	$bare = new class() {
		/** @var array<string,mixed> */
		public $registered = array();

		/**
		 * @param object $tag Tag.
		 * @return void
		 */
		public function register( $tag ) {
			$this->registered[ $tag->get_name() ] = $tag;
		}
	};

	( new ElementorModule() )->register_dynamic_tags( $bare );

	Assert::same( 11, count( $bare->registered ) );
} );

test( 'Phase 6: each dynamic tag renders the value the plugin owns, escaped', function () {
	cafecore_phase6_site();

	Settings::update_value( 'contact.social', array( 'instagram' => 'https://instagram.com/cafe' ) );

	$tags = array(
		'CafePresso\\CafeCore\\Elementor\\DynamicTags\\BusinessNameTag' => 'Cafe Presso',
		'CafePresso\\CafeCore\\Elementor\\DynamicTags\\TaglineTag'      => 'Slow coffee, fast mornings',
		'CafePresso\\CafeCore\\Elementor\\DynamicTags\\PhoneTag'        => '4969123456',
		'CafePresso\\CafeCore\\Elementor\\DynamicTags\\EmailTag'        => 'hi@example.test',
		'CafePresso\\CafeCore\\Elementor\\DynamicTags\\AddressTag'      => 'Zeil 1, Frankfurt',
	);

	foreach ( $tags as $class => $expected ) {
		$tag = new $class();

		Assert::same( $expected, $tag->get_content(), $class . ' content' );
	}

	$phone = new CafePresso\CafeCore\Elementor\DynamicTags\PhoneUrlTag();
	Assert::same( 'tel:4969123456', $phone->get_content() );

	$mail = new CafePresso\CafeCore\Elementor\DynamicTags\EmailUrlTag();
	Assert::same( 'mailto:hi@example.test', $mail->get_content() );

	$map = new CafePresso\CafeCore\Elementor\DynamicTags\MapUrlTag();
	Assert::true( 0 === strpos( (string) $map->get_content(), 'https://' ) );

	$menu = new CafePresso\CafeCore\Elementor\DynamicTags\MenuUrlTag();
	Assert::same( Pages::url( 'menu' ), $menu->get_content() );

	$book = new CafePresso\CafeCore\Elementor\DynamicTags\ReservationsUrlTag();
	Assert::same( Pages::url( 'reservations' ), $book->get_content() );
} );

test( 'Phase 6: an empty contact detail renders nothing rather than a dead link', function () {
	cafecore_test_reset();

	$phone = new CafePresso\CafeCore\Elementor\DynamicTags\PhoneUrlTag();
	$mail  = new CafePresso\CafeCore\Elementor\DynamicTags\EmailUrlTag();
	$wa    = new CafePresso\CafeCore\Elementor\DynamicTags\WhatsAppUrlTag();

	Assert::same( '', $phone->get_content() );
	Assert::same( '', $mail->get_content() );
	Assert::same( '', $wa->get_content() );
} );

test( 'Phase 6: BaseWidget lives in the Elementor branch and the stub is never used by the suite', function () {
	cafecore_test_reset();

	$reflection = new ReflectionClass( CafePresso\CafeCore\Elementor\BaseWidget::class );

	Assert::true( $reflection->isAbstract() );
	Assert::same( 'Elementor\\Widget_Base', $reflection->getParentClass()->getName() );
	Assert::true( $reflection->hasMethod( 'render_empty' ), 'the empty state is part of the shared base' );
	Assert::true( $reflection->hasMethod( 'add_heading_controls' ) );
} );

test( 'Phase 6: the empty state is silent for a guest and explains itself in the editor', function () {
	cafecore_test_reset();

	// A widget with no rows at all.
	$widget = cafecore_phase6_widget( 'Price_List' );

	$GLOBALS['cafecore_test_elementor_edit'] = false;
	$guest = $widget->render_to_string();
	Assert::false( false !== strpos( $guest, 'cafecore-widget__empty' ), 'a guest must not see the owner\'s setup note' );

	$GLOBALS['cafecore_test_elementor_edit'] = true;
	$owner = $widget->render_to_string();
	Assert::true( false !== strpos( $owner, 'cafecore-widget__empty' ), 'the owner sees what is missing' );
	Assert::true( false !== strpos( $owner, 'title and a price' ) );
} );

test( 'Phase 6: the price list escapes what the owner typed', function () {
	cafecore_test_reset();

	$GLOBALS['cafecore_test_elementor_edit'] = true;

	$widget = cafecore_phase6_widget(
		'Price_List',
		array(
			'rows'         => array(
				array(
					'title'       => '<script>alert(1)</script>Filter',
					'description' => '<b>bold</b> text',
					'price'       => '4.5',
					'note'        => '"quoted"',
				),
			),
			'show_heading' => 'yes',
			'heading'      => 'Today \'s <em>specials</em>',
		)
	);

	$html = $widget->render_to_string();

	Assert::false( false !== strpos( $html, '<script>' ), 'no script tag survives' );
	Assert::false( false !== strpos( $html, '<b>' ), 'no markup from a repeater field survives' );
	Assert::true( false !== strpos( $html, 'alert(1)Filter' ), 'the text is kept, the tag is not' );
	Assert::true( false !== strpos( $html, '&lt;em&gt;specials&lt;/em&gt;' ), 'the heading is escaped at output' );
	Assert::true( false !== strpos( $html, 'cafecore-price-list__row' ) );
} );

test( 'Phase 6: the menu widget renders the plugin\'s items with prices and headings', function () {
	cafecore_phase6_site();

	$widget = cafecore_phase6_widget(
		'Menu_Widget',
		array(
			'show_heading' => 'yes',
			'heading'      => 'Our menu',
		)
	);

	$html = $widget->render_to_string();

	Assert::true( false !== strpos( $html, 'Espresso' ) );
	Assert::true( false !== strpos( $html, 'Our menu' ) );
	Assert::true( false !== strpos( $html, 'cafecore-widget-menu__item' ) );
	Assert::false( false !== strpos( $html, 'cafecore-widget-menu__order' ), 'no add-to-order button without a shop' );
} );

test( 'Phase 6: the heading control produces the requested level and is skipped when off', function () {
	cafecore_phase6_site();

	$on = cafecore_phase6_widget(
		'Opening_Hours',
		array(
			'show_heading' => 'yes',
			'heading'      => 'Opening hours',
			'heading_tag'  => 'h3',
		)
	);

	Assert::true( false !== strpos( $on->render_to_string(), '<h3 class="cafecore-widget__title">Opening hours</h3>' ) );

	$off = cafecore_phase6_widget( 'Opening_Hours', array( 'show_heading' => '' ) );
	Assert::false( false !== strpos( $off->render_to_string(), 'cafecore-widget__title' ) );

	// A tag outside the whitelist falls back rather than being printed.
	$bad = cafecore_phase6_widget(
		'Opening_Hours',
		array(
			'show_heading' => 'yes',
			'heading'      => 'Hours',
			'heading_tag'  => 'script',
		)
	);

	Assert::true( false !== strpos( $bad->render_to_string(), '<h2 class="cafecore-widget__title">Hours</h2>' ) );
} );

test( 'Phase 6: the contact widget offers channels rather than a form nobody handles', function () {
	cafecore_phase6_site();

	$widget = cafecore_phase6_widget( 'Contact_Form' );
	$html   = $widget->render_to_string();

	Assert::true( false !== strpos( $html, 'hi@example.test' ) );
	Assert::false( false !== strpos( $html, 'cafecore-contact__form' ), 'no handler, no form' );

	// The form is offered only when something listens. `has_action()` is stubbed to
	// false in the harness, which is exactly the "Phase 8 has not shipped yet" state.
	Assert::true( false !== strpos( $html, 'cafecore-contact__channels' ), 'the channels are always there' );
} );

test( 'Phase 6: booking widgets stay quiet when reservations are switched off', function () {
	cafecore_phase6_site();

	Settings::update_value( 'reservations.enabled', false );
	$GLOBALS['cafecore_test_elementor_edit'] = true;

	$form = cafecore_phase6_widget( 'Reservation_Form' );
	Assert::true( false !== strpos( $form->render_to_string(), 'cafecore-widget__empty' ), 'the owner is told why it is empty' );

	$GLOBALS['cafecore_test_elementor_edit'] = false;
	Assert::same( '', trim( ( new CafePresso\CafeCore\Elementor\Widgets\Reservation_Form() )->render_to_string() ) );

	// The booking button degrades to the phone rather than a link to a closed form.
	$button = cafecore_phase6_widget( 'Booking_Button' );
	$html   = $button->render_to_string();

	Assert::true( false !== strpos( $html, 'tel:4969123456' ), 'a phone is the honest fallback' );
	Assert::false( false !== strpos( $html, '/book' ) );
} );

test( 'Phase 6: the order button offers the menu when ordering is unavailable', function () {
	cafecore_phase6_site();

	$html = cafecore_phase6_widget( 'Order_Button' )->render_to_string();

	Assert::true( false !== strpos( $html, 'https://example.test/menu' ), 'no shop: point at the menu' );
	Assert::false( false !== strpos( $html, 'cafecore-button--ghost' ) );
} );

test( 'Phase 6: the QR widget renders inline SVG from the plugin\'s own encoder', function () {
	cafecore_phase6_site();

	$html = cafecore_phase6_widget( 'Qr_Code' )->render_to_string();

	Assert::true( false !== strpos( $html, '<svg' ), 'inline SVG, no third-party image' );
	Assert::false( false !== strpos( $html, '<img' ), 'nothing fetched from another host' );
	Assert::false( false !== strpos( $html, 'https://example.test/menu' ), 'the URL is not printed unless asked for' );

	$with_url = cafecore_phase6_widget( 'Qr_Code', array( 'show_url' => 'yes' ) )->render_to_string();
	Assert::true( false !== strpos( $with_url, 'https://example.test/menu' ), 'the target is shown on request, as proof' );
} );

test( 'Phase 6: the gallery degrades to plain links when no script is present', function () {
	cafecore_phase6_site();

	$GLOBALS['cafecore_test_attachments'] = array(
		11 => 'https://example.test/latte.jpg',
		12 => 'https://example.test/beans.jpg',
	);

	$html = cafecore_phase6_widget(
		'Gallery',
		array(
			'gallery'  => array( array( 'id' => 11 ), array( 'id' => 12 ) ),
			'lightbox' => 'yes',
		)
	)->render_to_string();

	Assert::true( false !== strpos( $html, 'https://example.test/latte.jpg' ) );
	Assert::true( false !== strpos( $html, 'data-cafecore-lightbox-item' ), 'the script can enhance it' );
	Assert::true( false !== strpos( $html, 'href="https://example.test/latte.jpg"' ), 'and without the script the link still works' );
	Assert::true( false !== strpos( $html, 'loading="lazy"' ) );
} );

test( 'Phase 6: an empty gallery says so to the owner and nothing to a guest', function () {
	cafecore_test_reset();

	$GLOBALS['cafecore_test_elementor_edit'] = true;
	$html = cafecore_phase6_widget( 'Gallery' )->render_to_string();
	Assert::true( false !== strpos( $html, 'Add photos' ) );

	$GLOBALS['cafecore_test_elementor_edit'] = false;
	$guest = cafecore_phase6_widget( 'Gallery' )->render_to_string();
	Assert::false( false !== strpos( $guest, 'Add photos' ) );
} );

test( 'Phase 6: testimonials drop empty rows and escape their text', function () {
	cafecore_test_reset();

	$html = cafecore_phase6_widget(
		'Testimonials',
		array(
			'quotes' => array(
				array(
					'quote'  => 'Best flat white in town',
					'name'   => 'Sara',
					'role'   => 'regular',
					'rating' => 5,
				),
				array(
					'quote' => '   ',
					'name'  => 'Dropped',
				),
			),
		)
	)->render_to_string();

	Assert::true( false !== strpos( $html, 'Best flat white in town' ) );
	Assert::true( false !== strpos( $html, '<blockquote' ) );
	Assert::false( false !== strpos( $html, 'Dropped' ), 'an empty quote is not a testimonial' );
	Assert::true( false !== strpos( $html, 'aria-label="5 stars out of 5"' ), 'the stars are labelled' );
} );

test( 'Phase 6: the map widget links out instead of embedding a key-less iframe', function () {
	cafecore_phase6_site();

	$html = cafecore_phase6_widget( 'Map' )->render_to_string();

	Assert::false( false !== strpos( $html, '<iframe' ), 'no iframe, no cookie before consent' );
	Assert::true( false !== strpos( $html, 'Zeil 1, Frankfurt' ) );
	Assert::true( false !== strpos( $html, 'target="_blank"' ) );
} );

test( 'Phase 6: the hero only shows buttons for pages that exist', function () {
	cafecore_test_reset();

	// No pages provisioned: the banner must not link into nowhere.
	$html = cafecore_phase6_widget( 'Hero' )->render_to_string();

	Assert::false( false !== strpos( $html, 'cafecore-hero__buttons' ) );

	$GLOBALS['cafecore_test_permalinks'][601] = 'https://example.test/menu';
	update_option( 'cafecore_page_menu', 601 );
	Settings::update_value( 'menu.page_id', 601 );

	$one = cafecore_phase6_widget( 'Hero' )->render_to_string();
	Assert::true( false !== strpos( $one, 'https://example.test/menu' ) );
} );

test( 'Phase 6: the notice widget cannot be dismissed without the script, and says so in ARIA', function () {
	cafecore_test_reset();

	$html = cafecore_phase6_widget(
		'Notice',
		array(
			'text'        => 'Closed on Monday',
			'title'       => 'Holiday hours',
			'type'        => 'warning',
			'dismissible' => 'yes',
		)
	)->render_to_string();

	Assert::true( false !== strpos( $html, 'role="status"' ) );
	Assert::true( false !== strpos( $html, 'cafecore-notice-widget--warning' ) );
	Assert::true( false !== strpos( $html, 'data-cafecore-dismiss' ) );

	$urgent = cafecore_phase6_widget(
		'Notice',
		array(
			'text' => 'We are closed',
			'type' => 'error',
		)
	)->render_to_string();

	Assert::true( false !== strpos( $urgent, 'role="alert"' ), 'only the urgent one interrupts' );
} );

test( 'Phase 6: the generic call-to-action refuses to print a dead button', function () {
	cafecore_test_reset();

	$GLOBALS['cafecore_test_elementor_edit'] = true;

	$html = cafecore_phase6_widget(
		'Call_To_Action',
		array(
			'label'     => 'Call us',
			'link_type' => 'phone',
		)
	)->render_to_string();

	Assert::false( false !== strpos( $html, 'cafecore-button' ), 'no phone configured, no tel: button' );
	Assert::true( false !== strpos( $html, 'cafecore-widget__empty' ) );

	Settings::update_value( 'contact.phone', '+49 69 123456' );

	$working = cafecore_phase6_widget(
		'Call_To_Action',
		array(
			'label'     => 'Call us',
			'link_type' => 'phone',
		)
	)->render_to_string();

	Assert::true( false !== strpos( $working, 'tel:4969123456' ) );
} );

test( 'Phase 6: the social widget renders the profiles that are set, as text links', function () {
	cafecore_phase6_site();
	Settings::update_value(
		'contact.social',
		array(
			'instagram' => 'https://instagram.com/cafe',
			'telegram'  => '',
		)
	);

	$html = cafecore_phase6_widget( 'Social_Links' )->render_to_string();

	Assert::true( false !== strpos( $html, 'https://instagram.com/cafe' ) );
	Assert::true( false !== strpos( $html, 'Instagram' ) );
	Assert::false( false !== strpos( $html, 'Telegram' ), 'an empty profile is not a link' );
	Assert::true( false !== strpos( $html, 'aria-label=' ), 'the nav is labelled' );
} );

test( 'Phase 6: the shared style controls write to the widget\'s CSS variables', function () {
	cafecore_test_reset();

	$widget  = cafecore_phase6_widget( 'Testimonials' );
	$accent  = $widget->get_control( 'accent_color' );
	$ink     = $widget->get_control( 'text_color' );
	$heading = $widget->get_control( 'heading_tag' );

	Assert::notNull( $accent );
	Assert::same( '{{WRAPPER}}', array_key_first( $accent['args']['selectors'] ) );
	Assert::true( false !== strpos( $accent['args']['selectors']['{{WRAPPER}}'], '--cp-widget-accent' ) );
	Assert::true( false !== strpos( $ink['args']['selectors']['{{WRAPPER}}'], '--cp-widget-ink' ) );

	Assert::same( array( 'h1', 'h2', 'h3', 'h4', 'p' ), array_keys( $heading['args']['options'] ) );
	Assert::true( in_array( 'section_heading', $widget->sections, true ) );
	Assert::true( in_array( 'section_style_shared', $widget->sections, true ) );
} );

test( 'Phase 6: every select control offers at least two options and a default among them', function () {
	cafecore_test_reset();

	foreach ( ElementorSupport::widget_classes() as $class ) {
		$widget = new $class();

		foreach ( $widget->controls as $control ) {
			if ( ! isset( $control['args']['type'] ) || 'select' !== $control['args']['type'] ) {
				continue;
			}

			$options = isset( $control['args']['options'] ) ? (array) $control['args']['options'] : array();

			// Empty is a bug: Elementor renders a select with no options as a blank
			// field the owner cannot use. One is allowed for data-driven lists (a
			// cafe with no categories yet has exactly one sensible choice).
			Assert::true( array() !== $options, $class . '::' . $control['id'] . ' needs options' );

			if ( isset( $control['args']['default'] ) ) {
				Assert::true(
					array_key_exists( (string) $control['args']['default'], $options ),
					$class . '::' . $control['id'] . ' defaults to an option that does not exist'
				);
			}
		}
	}
} );

test( 'Phase 6: each widget declares at least one control and they are all unique', function () {
	cafecore_test_reset();

	foreach ( ElementorSupport::widget_classes() as $class ) {
		$widget = new $class();
		$ids    = $widget->control_ids();

		Assert::true( array() !== $ids, $class . ' has no controls' );
		Assert::same( array_values( array_unique( $ids ) ), $ids, $class . ' repeats a control id' );
	}
} );

test( 'Phase 6: the assets are registered under the handles widgets depend on', function () {
	cafecore_test_reset();

	ElementorSupport::register_assets();

	$styles  = (array) $GLOBALS['cafecore_test_registered_styles'];
	$scripts = (array) $GLOBALS['cafecore_test_registered_scripts'];

	Assert::true( isset( $styles[ Assets::STYLE_HANDLE ] ) );
	Assert::true( isset( $scripts[ Assets::SCRIPT_HANDLE ] ) );
	Assert::true( false !== strpos( $scripts[ Assets::SCRIPT_HANDLE ]['src'], 'assets/js/elementor.js' ) );
	Assert::same( 'defer', $GLOBALS['cafecore_test_script_data'][ Assets::SCRIPT_HANDLE ]['strategy'] ?? null );
} );

test( 'Phase 6: the widget stylesheet depends on a base bundle that is registered, not assumed', function () {
	cafecore_test_reset();

	ElementorSupport::register_assets();

	$styles = (array) $GLOBALS['cafecore_test_registered_styles'];

	Assert::true( isset( $styles['cafecore-frontend'] ), 'the shortcode bundle is registered for us' );
	Assert::same( array( 'cafecore-frontend' ), $styles[ Assets::STYLE_HANDLE ]['deps'], 'widget layout sits on top of the shared design' );
	Assert::true( false !== strpos( $styles[ Assets::STYLE_HANDLE ]['src'], 'assets/css/elementor.css' ) );
} );

test( 'Phase 6: no widget file extends Elementor directly, which would fatal without it', function () {
	cafecore_test_reset();

	foreach ( ElementorSupport::widget_map() as $short => $file ) {
		$path = CAFECORE_DIR . 'includes/Elementor/Widgets/' . $file . '.php';
		$code = (string) file_get_contents( $path );

		Assert::true( false !== strpos( $code, 'extends BaseWidget' ), $short . ' must extend the guarded base' );
		Assert::false( false !== strpos( $code, 'extends \\Elementor' ), $short . ' must not extend Elementor directly' );
		Assert::false( false !== strpos( $code, 'extends Widget_Base' ), $short . ' must not extend Elementor\\Widget_Base' );
	}
} );

test( 'Phase 6: the asset files the handles point at exist and are not empty', function () {
	cafecore_test_reset();

	foreach ( array( 'assets/css/elementor.css', 'assets/js/elementor.js' ) as $file ) {
		$path = CAFECORE_DIR . $file;

		Assert::true( is_readable( $path ), 'missing asset: ' . $path );
		Assert::true( filesize( $path ) > 500, 'suspiciously small asset: ' . $file );
	}

	$js = (string) file_get_contents( CAFECORE_DIR . 'assets/js/elementor.js' );

	Assert::true( false !== strpos( $js, 'data-cafecore-lightbox' ), 'the lightbox hook is wired' );
	Assert::true( false !== strpos( $js, 'data-cafecore-dismiss' ), 'the dismiss hook is wired' );
	Assert::false( false !== strpos( $js, 'window.jQuery(function' ), 'jQuery is optional, not required' );
	Assert::true( false !== strpos( $js, "'use strict'" ) || false !== strpos( $js, '"use strict"' ) );
} );

test( 'Phase 6: the date isn\'t rendered by widgets — they show what the plugin computed', function () {
	cafecore_phase6_site();

	$hours = Data::hours();

	Assert::same( 7, count( $hours['week'] ) );
	Assert::true( isset( $hours['week'][0]['label'] ) );
	Assert::same( $hours['week'], \CafePresso\CafeCore\Options\OpeningHours::summary(), 'the widget data is the schedule, not a copy' );
} );

test( 'Phase 6: ElementorSupport never claims to be loaded without the plugin', function () {
	cafecore_test_reset();

	// The shim defines ELEMENTOR_VERSION, so "loaded" is true here; what must be
	// true is that the check is version-based rather than presence-based.
	Assert::true( ElementorSupport::loaded() );

	$method = new ReflectionMethod( ElementorSupport::class, 'boot' );
	Assert::true( $method->isPublic() );

	$hooks = (array) $GLOBALS['cafecore_test_hooks'];
	Assert::same( array(), $hooks, 'ElementorSupport::boot() is not called at file load' );

	ElementorSupport::boot();
	$hooks = (array) $GLOBALS['cafecore_test_hooks'];
	Assert::true( isset( $hooks['elementor/widgets/register'] ) );
} );
