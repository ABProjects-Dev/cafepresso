<?php
/**
 * Demo content presets.
 *
 * @package CafePress\CafeCore
 */

declare(strict_types=1);

namespace CafePress\CafeCore\Demo;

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
			'label'       => __( 'Coffee shop', 'cafe-core' ),
			'description' => __( 'Espresso bar with a pastry case and a handful of tables. The safest starting point.', 'cafe-core' ),
			'icon'        => 'coffee',
			'settings'    => array(
				'general'      => array(
					'business_name' => __( 'Roast & Co.', 'cafe-core' ),
					'tagline'       => __( 'Slow coffee, fast mornings', 'cafe-core' ),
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
				array( 'name' => __( 'Espresso', 'cafe-core' ), 'description' => __( 'Short, strong, the point of the place.', 'cafe-core' ), 'icon' => 'coffee' ),
				array( 'name' => __( 'Filter', 'cafe-core' ), 'description' => __( 'Single origin, brewed to order.', 'cafe-core' ), 'icon' => 'coffee' ),
				array( 'name' => __( 'Cold', 'cafe-core' ), 'description' => __( 'Iced and shaken.', 'cafe-core' ), 'icon' => 'cup' ),
				array( 'name' => __( 'Bakery', 'cafe-core' ), 'description' => __( 'Baked here, every morning.', 'cafe-core' ), 'icon' => 'bakery' ),
			),
			'products'    => array(
				array(
					'title'    => __( 'Espresso', 'cafe-core' ),
					'category' => __( 'Espresso', 'cafe-core' ),
					'price'    => 2.5,
					'excerpt'  => __( '25 ml. Dark chocolate and a little smoke.', 'cafe-core' ),
					'featured' => true,
				),
				array(
					'title'    => __( 'Flat white', 'cafe-core' ),
					'category' => __( 'Espresso', 'cafe-core' ),
					'price'    => 4.2,
					'excerpt'  => __( 'Two ristretti and silk.', 'cafe-core' ),
					'featured' => true,
				),
				array(
					'title'    => __( 'Cappuccino', 'cafe-core' ),
					'category' => __( 'Espresso', 'cafe-core' ),
					'price'    => 3.8,
					'excerpt'  => __( 'Half milk, half foam, no dusting unless asked.', 'cafe-core' ),
				),
				array(
					'title'    => __( 'Filter — Ethiopia', 'cafe-core' ),
					'category' => __( 'Filter', 'cafe-core' ),
					'price'    => 4.5,
					'excerpt'  => __( 'Bergamot, peach, black tea.', 'cafe-core' ),
					'badge'    => __( 'Single origin', 'cafe-core' ),
				),
				array(
					'title'    => __( 'Filter — Colombia', 'cafe-core' ),
					'category' => __( 'Filter', 'cafe-core' ),
					'price'    => 4.3,
					'excerpt'  => __( 'Cocoa, red apple, a long finish.', 'cafe-core' ),
				),
				array(
					'title'    => __( 'Cold brew', 'cafe-core' ),
					'category' => __( 'Cold', 'cafe-core' ),
					'price'    => 4.6,
					'excerpt'  => __( 'Eighteen hours in the fridge, no sugar.', 'cafe-core' ),
				),
				array(
					'title'    => __( 'Cardamom bun', 'cafe-core' ),
					'category' => __( 'Bakery', 'cafe-core' ),
					'price'    => 3.8,
					'excerpt'  => __( 'Baked at six, gone by eleven.', 'cafe-core' ),
					'featured' => true,
				),
				array(
					'title'    => __( 'Almond croissant', 'cafe-core' ),
					'category' => __( 'Bakery', 'cafe-core' ),
					'price'    => 4.1,
					'excerpt'  => __( 'Twice-baked with frangipane.', 'cafe-core' ),
				),
			),
			'option_groups' => array(
				array(
					'name'    => __( 'Milk', 'cafe-core' ),
					'type'    => 'radio',
					'options' => array(
						array( 'label' => __( 'Whole', 'cafe-core' ), 'delta' => 0.0 ),
						array( 'label' => __( 'Oat', 'cafe-core' ), 'delta' => 0.4 ),
						array( 'label' => __( 'Lactose-free', 'cafe-core' ), 'delta' => 0.3 ),
					),
				),
				array(
					'name'    => __( 'Extra', 'cafe-core' ),
					'type'    => 'checkbox',
					'options' => array(
						array( 'label' => __( 'Extra shot', 'cafe-core' ), 'delta' => 0.6 ),
						array( 'label' => __( 'Vanilla syrup', 'cafe-core' ), 'delta' => 0.5 ),
					),
				),
			),
			'tables'      => array(
				array( 'name' => __( 'Window 1', 'cafe-core' ), 'capacity' => 2, 'zone' => __( 'Window', 'cafe-core' ) ),
				array( 'name' => __( 'Window 2', 'cafe-core' ), 'capacity' => 2, 'zone' => __( 'Window', 'cafe-core' ) ),
				array( 'name' => __( 'Long table', 'cafe-core' ), 'capacity' => 6, 'zone' => __( 'Back room', 'cafe-core' ) ),
				array( 'name' => __( 'Bar', 'cafe-core' ), 'capacity' => 3, 'zone' => __( 'Bar', 'cafe-core' ) ),
			),
			'pages'       => array(
				array(
					'title'   => __( 'Our story', 'cafe-core' ),
					'slug'    => 'our-story',
					'content' => __( "We opened in 2019 with one grinder and a borrowed espresso machine.\n\nWhat has not changed: the coffee is roasted by people we can call, the milk comes from a farm two hours away, and the buns are baked here before we open.\n\nCome in, sit down, stay a while.", 'cafe-core' ),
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
			'label'       => __( 'Bakery', 'cafe-core' ),
			'description' => __( 'Sourdough, pastries and a small coffee bar. Early hours, no table bookings.', 'cafe-core' ),
			'icon'        => 'bakery',
			'settings'    => array(
				'general'      => array(
					'business_name' => __( 'Mehl & Butter', 'cafe-core' ),
					'tagline'       => __( 'Bread out of the oven at eight', 'cafe-core' ),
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
				array( 'name' => __( 'Bread', 'cafe-core' ), 'description' => __( 'Sourdough, dark and light.', 'cafe-core' ), 'icon' => 'bakery' ),
				array( 'name' => __( 'Pastry', 'cafe-core' ), 'description' => __( 'Laminated, folded by hand.', 'cafe-core' ), 'icon' => 'bakery' ),
				array( 'name' => __( 'Coffee', 'cafe-core' ), 'description' => __( 'To have or to take away.', 'cafe-core' ), 'icon' => 'coffee' ),
			),
			'products'    => array(
				array(
					'title'    => __( 'Country sourdough', 'cafe-core' ),
					'category' => __( 'Bread', 'cafe-core' ),
					'price'    => 5.5,
					'excerpt'  => __( '1 kg loaf, 24-hour ferment, dark crust.', 'cafe-core' ),
					'featured' => true,
				),
				array(
					'title'    => __( 'Rye and seeds', 'cafe-core' ),
					'category' => __( 'Bread', 'cafe-core' ),
					'price'    => 6.0,
					'excerpt'  => __( 'Dense, sour, keeps for a week.', 'cafe-core' ),
				),
				array(
					'title'    => __( 'Butter croissant', 'cafe-core' ),
					'category' => __( 'Pastry', 'cafe-core' ),
					'price'    => 2.9,
					'excerpt'  => __( 'Three days of folding, thirty seconds to eat.', 'cafe-core' ),
					'featured' => true,
				),
				array(
					'title'    => __( 'Cinnamon roll', 'cafe-core' ),
					'category' => __( 'Pastry', 'cafe-core' ),
					'price'    => 3.6,
					'excerpt'  => __( 'Cardamom in the dough, not on top.', 'cafe-core' ),
				),
				array(
					'title'    => __( 'Filter coffee', 'cafe-core' ),
					'category' => __( 'Coffee', 'cafe-core' ),
					'price'    => 3.0,
					'excerpt'  => __( 'Changes every week. Ask what is in the grinder.', 'cafe-core' ),
				),
			),
			'option_groups' => array(
				array(
					'name'    => __( 'Loaf size', 'cafe-core' ),
					'type'    => 'radio',
					'options' => array(
						array( 'label' => __( 'Half', 'cafe-core' ), 'delta' => -2.2 ),
						array( 'label' => __( 'Whole', 'cafe-core' ), 'delta' => 0.0 ),
					),
				),
			),
			'tables'      => array(),
			'pages'       => array(
				array(
					'title'   => __( 'Pre-order a loaf', 'cafe-core' ),
					'slug'    => 'pre-order',
					'content' => __( "Bread is baked to order for Saturday. Tell us on the phone by Thursday evening and it will have your name on it.\n\nWe only make as much as we can sell, which is why we sometimes sell out at eleven.", 'cafe-core' ),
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
			'label'       => __( 'Restaurant', 'cafe-core' ),
			'description' => __( 'A small kitchen with a lunch and a dinner menu, and table bookings by phone or form.', 'cafe-core' ),
			'icon'        => 'restaurant',
			'settings'    => array(
				'general'      => array(
					'business_name' => __( 'Küche Neun', 'cafe-core' ),
					'tagline'       => __( 'Nine tables, one menu, no hurry', 'cafe-core' ),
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
				array( 'name' => __( 'Starters', 'cafe-core' ), 'description' => __( 'Small plates to begin.', 'cafe-core' ), 'icon' => 'food' ),
				array( 'name' => __( 'Mains', 'cafe-core' ), 'description' => __( 'Cooked to order.', 'cafe-core' ), 'icon' => 'food' ),
				array( 'name' => __( 'Desserts', 'cafe-core' ), 'description' => __( 'Made here.', 'cafe-core' ), 'icon' => 'cake' ),
				array( 'name' => __( 'Drinks', 'cafe-core' ), 'description' => __( 'Wine, beer, and good water.', 'cafe-core' ), 'icon' => 'glass' ),
			),
			'products'    => array(
				array(
					'title'    => __( 'Carrot soup', 'cafe-core' ),
					'category' => __( 'Starters', 'cafe-core' ),
					'price'    => 7.5,
					'excerpt'  => __( 'Roasted with cumin, finished with brown butter.', 'cafe-core' ),
				),
				array(
					'title'    => __( 'Burrata', 'cafe-core' ),
					'category' => __( 'Starters', 'cafe-core' ),
					'price'    => 11.0,
					'excerpt'  => __( 'Tomatoes, basil oil, bread from the bakery next door.', 'cafe-core' ),
				),
				array(
					'title'    => __( 'Handmade gnocchi', 'cafe-core' ),
					'category' => __( 'Mains', 'cafe-core' ),
					'price'    => 18.5,
					'excerpt'  => __( 'Sage butter, parmesan. Vegetarian.', 'cafe-core' ),
					'featured' => true,
				),
				array(
					'title'    => __( 'Arctic char', 'cafe-core' ),
					'category' => __( 'Mains', 'cafe-core' ),
					'price'    => 24.0,
					'excerpt'  => __( 'Fennel, lemon, skin on.', 'cafe-core' ),
				),
				array(
					'title'    => __( 'Panna cotta', 'cafe-core' ),
					'category' => __( 'Desserts', 'cafe-core' ),
					'price'    => 8.0,
					'excerpt'  => __( 'Vanilla, berries, not too sweet.', 'cafe-core' ),
				),
				array(
					'title'    => __( 'Glass of wine', 'cafe-core' ),
					'category' => __( 'Drinks', 'cafe-core' ),
					'price'    => 6.5,
					'excerpt'  => __( 'Ask what is open tonight.', 'cafe-core' ),
				),
			),
			'option_groups' => array(),
			'tables'      => array(
				array( 'name' => __( 'Table 1', 'cafe-core' ), 'capacity' => 2, 'zone' => __( 'Window', 'cafe-core' ) ),
				array( 'name' => __( 'Table 2', 'cafe-core' ), 'capacity' => 2, 'zone' => __( 'Window', 'cafe-core' ) ),
				array( 'name' => __( 'Table 3', 'cafe-core' ), 'capacity' => 4, 'zone' => __( 'Main', 'cafe-core' ) ),
				array( 'name' => __( 'Table 4', 'cafe-core' ), 'capacity' => 4, 'zone' => __( 'Main', 'cafe-core' ) ),
				array( 'name' => __( 'Table 5', 'cafe-core' ), 'capacity' => 6, 'zone' => __( 'Main', 'cafe-core' ) ),
				array( 'name' => __( 'Table 6', 'cafe-core' ), 'capacity' => 8, 'zone' => __( 'Courtyard', 'cafe-core' ) ),
			),
			'pages'       => array(
				array(
					'title'   => __( 'Private dining', 'cafe-core' ),
					'slug'    => 'private-dining',
					'content' => __( "The courtyard table seats up to ten. A fixed menu, agreed when you book.\n\nWrite to us with a date and we will send back what we are cooking that week.", 'cafe-core' ),
				),
			),
		);
	}
}
