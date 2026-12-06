<?php
/**
 * Demo content presets.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\Demo;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The three canned cafes the owner can load from the wizard or "Tools".
 *
 * A preset is pure data: names, prices, categories, hours, tables, option groups
 * and the handful of settings that make a shop *look* like a shop (numeral
 * system, currency display, ordering on/off). Nothing here writes to the
 * database — `Installer` does that, and it is the only place that does.
 *
 * Why data and not fixtures in SQL: a preset has to survive a rewrite of the
 * product meta keys, and it has to be readable by a human deciding whether they
 * want it. Two arrays are easier to audit than a `.sql` file.
 *
 * Every string is translatable and already in the user's language at install
 * time; there is no "demo" badge on the content a guest sees, because the owner
 * is meant to keep it and edit it, not delete it later.
 */
final class Presets {

	/** The preset the wizard offers by default. */
	const DEFAULT_PRESET = 'coffee-shop';

	/**
	 * Preset slugs.
	 *
	 * @return string[]
	 */
	public static function keys(): array {
		return array_keys( self::all() );
	}

	/**
	 * Every preset.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public static function all(): array {
		return array(
			'coffee-shop'  => self::coffee_shop(),
			'bakery'       => self::bakery(),
			'restaurant'   => self::restaurant(),
		);
	}

	/**
	 * One preset, or null.
	 *
	 * @param string $key Preset slug.
	 * @return array<string,mixed>|null
	 */
	public static function get( string $key ): ?array {
		$all = self::all();

		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	/**
	 * Choices for a select control.
	 *
	 * @return array<string,string>
	 */
	public static function choices(): array {
		$out = array();

		foreach ( self::all() as $key => $preset ) {
			$out[ $key ] = (string) $preset['label'];
		}

		return $out;
	}

	/**
	 * A European coffee bar: espresso, filter coffee, a pastry case, four tables.
	 *
	 * @return array<string,mixed>
	 */
	private static function coffee_shop(): array {
		return array(
			'key'         => 'coffee-shop',
			'label'       => __( 'Coffee shop', 'cafepresso' ),
			'description' => __( 'Espresso bar with a pastry case and a handful of tables. The safest starting point.', 'cafepresso' ),
			'icon'        => 'coffee',
			'settings'    => array(
				'general'      => array(
					'business_name' => __( 'Roast & Co.', 'cafepresso' ),
					'tagline'       => __( 'Slow coffee, fast mornings', 'cafepresso' ),
					'currency_mode' => 'none',
				),
				'contact'      => array(
					'phone'   => '+49 69 1234567',
					'email'   => 'hello@example.test',
					'address' => 'Zeil 1, 60313 Frankfurt',
				),
				'menu'         => array(
					'enable_ordering'    => false,
					'show_search'        => true,
					'show_category_bar'  => true,
				),
				'reservations' => array(
					'enabled'          => true,
					'max_party_size'   => 8,
					'require_approval' => false,
				),
			),
			'hours'       => array(
				'weekday' => array( 'open' => '07:30', 'close' => '18:00' ),
				'saturday' => array( 'open' => '09:00', 'close' => '18:00' ),
				'sunday'  => array( 'closed' => true ),
			),
			'categories'  => array(
				array( 'name' => __( 'Espresso', 'cafepresso' ), 'description' => __( 'Short, strong, the point of the place.', 'cafepresso' ), 'icon' => 'coffee' ),
				array( 'name' => __( 'Filter', 'cafepresso' ), 'description' => __( 'Single origin, brewed to order.', 'cafepresso' ), 'icon' => 'coffee' ),
				array( 'name' => __( 'Cold', 'cafepresso' ), 'description' => __( 'Iced and shaken.', 'cafepresso' ), 'icon' => 'cup' ),
				array( 'name' => __( 'Bakery', 'cafepresso' ), 'description' => __( 'Baked here, every morning.', 'cafepresso' ), 'icon' => 'bakery' ),
			),
			'products'    => array(
				array(
					'title'    => __( 'Espresso', 'cafepresso' ),
					'category' => __( 'Espresso', 'cafepresso' ),
					'price'    => 2.5,
					'excerpt'  => __( '25 ml. Dark chocolate and a little smoke.', 'cafepresso' ),
					'featured' => true,
				),
				array(
					'title'    => __( 'Flat white', 'cafepresso' ),
					'category' => __( 'Espresso', 'cafepresso' ),
					'price'    => 4.2,
					'excerpt'  => __( 'Two ristretti and silk.', 'cafepresso' ),
					'featured' => true,
				),
				array(
					'title'    => __( 'Cappuccino', 'cafepresso' ),
					'category' => __( 'Espresso', 'cafepresso' ),
					'price'    => 3.8,
					'excerpt'  => __( 'Half milk, half foam, no dusting unless asked.', 'cafepresso' ),
				),
				array(
					'title'    => __( 'Filter — Ethiopia', 'cafepresso' ),
					'category' => __( 'Filter', 'cafepresso' ),
					'price'    => 4.5,
					'excerpt'  => __( 'Bergamot, peach, black tea.', 'cafepresso' ),
					'badge'    => __( 'Single origin', 'cafepresso' ),
				),
				array(
					'title'    => __( 'Filter — Colombia', 'cafepresso' ),
					'category' => __( 'Filter', 'cafepresso' ),
					'price'    => 4.3,
					'excerpt'  => __( 'Cocoa, red apple, a long finish.', 'cafepresso' ),
				),
				array(
					'title'    => __( 'Cold brew', 'cafepresso' ),
					'category' => __( 'Cold', 'cafepresso' ),
					'price'    => 4.6,
					'excerpt'  => __( 'Eighteen hours in the fridge, no sugar.', 'cafepresso' ),
				),
				array(
					'title'    => __( 'Cardamom bun', 'cafepresso' ),
					'category' => __( 'Bakery', 'cafepresso' ),
					'price'    => 3.8,
					'excerpt'  => __( 'Baked at six, gone by eleven.', 'cafepresso' ),
					'featured' => true,
				),
				array(
					'title'    => __( 'Almond croissant', 'cafepresso' ),
					'category' => __( 'Bakery', 'cafepresso' ),
					'price'    => 4.1,
					'excerpt'  => __( 'Twice-baked with frangipane.', 'cafepresso' ),
				),
			),
			'option_groups' => array(
				array(
					'name'    => __( 'Milk', 'cafepresso' ),
					'type'    => 'radio',
					'options' => array(
						array( 'label' => __( 'Whole', 'cafepresso' ), 'delta' => 0.0 ),
						array( 'label' => __( 'Oat', 'cafepresso' ), 'delta' => 0.4 ),
						array( 'label' => __( 'Lactose-free', 'cafepresso' ), 'delta' => 0.3 ),
					),
				),
				array(
					'name'    => __( 'Extra', 'cafepresso' ),
					'type'    => 'checkbox',
					'options' => array(
						array( 'label' => __( 'Extra shot', 'cafepresso' ), 'delta' => 0.6 ),
						array( 'label' => __( 'Vanilla syrup', 'cafepresso' ), 'delta' => 0.5 ),
					),
				),
			),
			'tables'      => array(
				array( 'name' => __( 'Window 1', 'cafepresso' ), 'capacity' => 2, 'zone' => __( 'Window', 'cafepresso' ) ),
				array( 'name' => __( 'Window 2', 'cafepresso' ), 'capacity' => 2, 'zone' => __( 'Window', 'cafepresso' ) ),
				array( 'name' => __( 'Long table', 'cafepresso' ), 'capacity' => 6, 'zone' => __( 'Back room', 'cafepresso' ) ),
				array( 'name' => __( 'Bar', 'cafepresso' ), 'capacity' => 3, 'zone' => __( 'Bar', 'cafepresso' ) ),
			),
			'pages'       => array(
				array(
					'title'   => __( 'Our story', 'cafepresso' ),
					'slug'    => 'our-story',
					'content' => __( "We opened in 2019 with one grinder and a borrowed espresso machine.\n\nWhat has not changed: the coffee is roasted by people we can call, the milk comes from a farm two hours away, and the buns are baked here before we open.\n\nCome in, sit down, stay a while.", 'cafepresso' ),
				),
			),
		);
	}

	/**
	 * A bakery: fewer drinks, more bread, earlier hours, no reservations.
	 *
	 * @return array<string,mixed>
	 */
	private static function bakery(): array {
		return array(
			'key'         => 'bakery',
			'label'       => __( 'Bakery', 'cafepresso' ),
			'description' => __( 'Sourdough, pastries and a small coffee bar. Early hours, no table bookings.', 'cafepresso' ),
			'icon'        => 'bakery',
			'settings'    => array(
				'general'      => array(
					'business_name' => __( 'Mehl & Butter', 'cafepresso' ),
					'tagline'       => __( 'Bread out of the oven at eight', 'cafepresso' ),
					'currency_mode' => 'none',
				),
				'contact'      => array(
					'phone'   => '+49 69 7654321',
					'email'   => 'orders@example.test',
					'address' => 'Berger Straße 21, 60316 Frankfurt',
				),
				'menu'         => array(
					'enable_ordering'   => false,
					'show_search'       => false,
					'show_category_bar' => true,
				),
				'reservations' => array(
					'enabled'        => false,
					'max_party_size' => 4,
				),
			),
			'hours'       => array(
				'weekday'  => array( 'open' => '06:30', 'close' => '14:00' ),
				'saturday' => array( 'open' => '07:00', 'close' => '13:00' ),
				'sunday'   => array( 'closed' => true ),
			),
			'categories'  => array(
				array( 'name' => __( 'Bread', 'cafepresso' ), 'description' => __( 'Sourdough, dark and light.', 'cafepresso' ), 'icon' => 'bakery' ),
				array( 'name' => __( 'Pastry', 'cafepresso' ), 'description' => __( 'Laminated, folded by hand.', 'cafepresso' ), 'icon' => 'bakery' ),
				array( 'name' => __( 'Coffee', 'cafepresso' ), 'description' => __( 'To have or to take away.', 'cafepresso' ), 'icon' => 'coffee' ),
			),
			'products'    => array(
				array(
					'title'    => __( 'Country sourdough', 'cafepresso' ),
					'category' => __( 'Bread', 'cafepresso' ),
					'price'    => 5.5,
					'excerpt'  => __( '1 kg loaf, 24-hour ferment, dark crust.', 'cafepresso' ),
					'featured' => true,
				),
				array(
					'title'    => __( 'Rye and seeds', 'cafepresso' ),
					'category' => __( 'Bread', 'cafepresso' ),
					'price'    => 6.0,
					'excerpt'  => __( 'Dense, sour, keeps for a week.', 'cafepresso' ),
				),
				array(
					'title'    => __( 'Butter croissant', 'cafepresso' ),
					'category' => __( 'Pastry', 'cafepresso' ),
					'price'    => 2.9,
					'excerpt'  => __( 'Three days of folding, thirty seconds to eat.', 'cafepresso' ),
					'featured' => true,
				),
				array(
					'title'    => __( 'Cinnamon roll', 'cafepresso' ),
					'category' => __( 'Pastry', 'cafepresso' ),
					'price'    => 3.6,
					'excerpt'  => __( 'Cardamom in the dough, not on top.', 'cafepresso' ),
				),
				array(
					'title'    => __( 'Filter coffee', 'cafepresso' ),
					'category' => __( 'Coffee', 'cafepresso' ),
					'price'    => 3.0,
					'excerpt'  => __( 'Changes every week. Ask what is in the grinder.', 'cafepresso' ),
				),
			),
			'option_groups' => array(
				array(
					'name'    => __( 'Loaf size', 'cafepresso' ),
					'type'    => 'radio',
					'options' => array(
						array( 'label' => __( 'Half', 'cafepresso' ), 'delta' => -2.2 ),
						array( 'label' => __( 'Whole', 'cafepresso' ), 'delta' => 0.0 ),
					),
				),
			),
			'tables'      => array(),
			'pages'       => array(
				array(
					'title'   => __( 'Pre-order a loaf', 'cafepresso' ),
					'slug'    => 'pre-order',
					'content' => __( "Bread is baked to order for Saturday. Tell us on the phone by Thursday evening and it will have your name on it.\n\nWe only make as much as we can sell, which is why we sometimes sell out at eleven.", 'cafepresso' ),
				),
			),
		);
	}

	/**
	 * A restaurant: lunch and dinner menus, tables of four and six, phone bookings.
	 *
	 * @return array<string,mixed>
	 */
	private static function restaurant(): array {
		return array(
			'key'         => 'restaurant',
			'label'       => __( 'Restaurant', 'cafepresso' ),
			'description' => __( 'A small kitchen with a lunch and a dinner menu, and table bookings by phone or form.', 'cafepresso' ),
			'icon'        => 'restaurant',
			'settings'    => array(
				'general'      => array(
					'business_name' => __( 'Küche Neun', 'cafepresso' ),
					'tagline'       => __( 'Nine tables, one menu, no hurry', 'cafepresso' ),
					'currency_mode' => 'none',
				),
				'contact'      => array(
					'phone'   => '+49 69 9988776',
					'email'   => 'reservations@example.test',
					'address' => 'Schweizer Straße 9, 60594 Frankfurt',
				),
				'menu'         => array(
					'enable_ordering'   => false,
					'show_search'       => true,
					'show_category_bar' => true,
				),
				'reservations' => array(
					'enabled'            => true,
					'max_party_size'     => 10,
					'require_approval'   => true,
					'min_notice_minutes' => 120,
				),
			),
			'hours'       => array(
				'weekday'  => array( 'open' => '12:00', 'close' => '23:00' ),
				'saturday' => array( 'open' => '12:00', 'close' => '23:30' ),
				'sunday'   => array( 'open' => '12:00', 'close' => '21:00' ),
			),
			'categories'  => array(
				array( 'name' => __( 'Starters', 'cafepresso' ), 'description' => __( 'Small plates to begin.', 'cafepresso' ), 'icon' => 'food' ),
				array( 'name' => __( 'Mains', 'cafepresso' ), 'description' => __( 'Cooked to order.', 'cafepresso' ), 'icon' => 'food' ),
				array( 'name' => __( 'Desserts', 'cafepresso' ), 'description' => __( 'Made here.', 'cafepresso' ), 'icon' => 'cake' ),
				array( 'name' => __( 'Drinks', 'cafepresso' ), 'description' => __( 'Wine, beer, and good water.', 'cafepresso' ), 'icon' => 'glass' ),
			),
			'products'    => array(
				array(
					'title'    => __( 'Carrot soup', 'cafepresso' ),
					'category' => __( 'Starters', 'cafepresso' ),
					'price'    => 7.5,
					'excerpt'  => __( 'Roasted with cumin, finished with brown butter.', 'cafepresso' ),
				),
				array(
					'title'    => __( 'Burrata', 'cafepresso' ),
					'category' => __( 'Starters', 'cafepresso' ),
					'price'    => 11.0,
					'excerpt'  => __( 'Tomatoes, basil oil, bread from the bakery next door.', 'cafepresso' ),
				),
				array(
					'title'    => __( 'Handmade gnocchi', 'cafepresso' ),
					'category' => __( 'Mains', 'cafepresso' ),
					'price'    => 18.5,
					'excerpt'  => __( 'Sage butter, parmesan. Vegetarian.', 'cafepresso' ),
					'featured' => true,
				),
				array(
					'title'    => __( 'Arctic char', 'cafepresso' ),
					'category' => __( 'Mains', 'cafepresso' ),
					'price'    => 24.0,
					'excerpt'  => __( 'Fennel, lemon, skin on.', 'cafepresso' ),
				),
				array(
					'title'    => __( 'Panna cotta', 'cafepresso' ),
					'category' => __( 'Desserts', 'cafepresso' ),
					'price'    => 8.0,
					'excerpt'  => __( 'Vanilla, berries, not too sweet.', 'cafepresso' ),
				),
				array(
					'title'    => __( 'Glass of wine', 'cafepresso' ),
					'category' => __( 'Drinks', 'cafepresso' ),
					'price'    => 6.5,
					'excerpt'  => __( 'Ask what is open tonight.', 'cafepresso' ),
				),
			),
			'option_groups' => array(),
			'tables'      => array(
				array( 'name' => __( 'Table 1', 'cafepresso' ), 'capacity' => 2, 'zone' => __( 'Window', 'cafepresso' ) ),
				array( 'name' => __( 'Table 2', 'cafepresso' ), 'capacity' => 2, 'zone' => __( 'Window', 'cafepresso' ) ),
				array( 'name' => __( 'Table 3', 'cafepresso' ), 'capacity' => 4, 'zone' => __( 'Main', 'cafepresso' ) ),
				array( 'name' => __( 'Table 4', 'cafepresso' ), 'capacity' => 4, 'zone' => __( 'Main', 'cafepresso' ) ),
				array( 'name' => __( 'Table 5', 'cafepresso' ), 'capacity' => 6, 'zone' => __( 'Main', 'cafepresso' ) ),
				array( 'name' => __( 'Table 6', 'cafepresso' ), 'capacity' => 8, 'zone' => __( 'Courtyard', 'cafepresso' ) ),
			),
			'pages'       => array(
				array(
					'title'   => __( 'Private dining', 'cafepresso' ),
					'slug'    => 'private-dining',
					'content' => __( "The courtyard table seats up to ten. A fixed menu, agreed when you book.\n\nWrite to us with a date and we will send back what we are cooking that week.", 'cafepresso' ),
				),
			),
		);
	}
}
