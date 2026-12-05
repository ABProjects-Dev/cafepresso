<?php
/**
 * Front-page section data.
 *
 * The theme's own homepage is built from three server-rendered sections:
 * featured items, hours and a reservation call to action. Each reads through the
 * plugin's public classes when Cafe Core is active and disappears when it is not,
 * so the theme stands alone on a plain WordPress site.
 *
 * Nothing here echoes markup: the templates in `template-parts/sections/` do that,
 * and they are the files a child theme overrides.
 *
 * @package CafePress\Theme
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether the sections have anything to say at all.
 *
 * Used once, before the wrapper `<div class="cp-front-sections">` is printed, so an
 * install with no menu and no hours does not get an empty band of background.
 *
 * @return bool
 */
function cafepress_has_sections(): bool {
	return (bool) apply_filters(
		'cafepress/has_front_sections',
		(bool) ( cafepress_featured_items() || cafepress_hours() )
	);
}

/**
 * Featured menu items, best first.
 *
 * Uses the plugin's own normaliser so the card markup gets the same price label,
 * badge and availability flag the menu page uses — one source of truth for what a
 * "featured item" looks like.
 *
 * @param int $limit Maximum items.
 * @return array<int,array<string,mixed>>
 */
function cafepress_featured_items( int $limit = 3 ): array {
	if ( ! cafepress_has_core() || ! class_exists( 'CafePress\\CafeCore\\Frontend\\Menu' ) ) {
		return array();
	}

	$filter = static function ( array $items ): array {
		$out = array();

		foreach ( $items as $item ) {
			if ( ! empty( $item['featured'] ) || ! empty( $item['popular'] ) ) {
				$out[] = $item;
			}
		}

		return $out ? $out : $items;
	};

	// A filter is the least invasive way to ask for "the featured ones": the menu
	// normaliser itself is untouched, so its own contract keeps holding.
	add_filter( 'cafecore/frontend/menu/items', $filter );

	$menu  = new \CafePress\CafeCore\Frontend\Menu();
	$items = $menu->items();

	remove_filter( 'cafecore/frontend/menu/items', $filter );

	$items = array_slice( $items, 0, max( 1, $limit ) );

	/**
	 * Filters the items shown on the front page.
	 *
	 * @param array<int,array<string,mixed>> $items Items.
	 */
	return (array) apply_filters( 'cafepress/front_featured_items', $items );
}

/**
 * Opening hours: the week, or an empty array when the plugin is silent.
 *
 * @return array<int,array<string,mixed>>
 */
function cafepress_hours(): array {
	if ( ! cafepress_has_core() || ! class_exists( 'CafePress\\CafeCore\\Options\\OpeningHours' ) ) {
		return array();
	}

	$hours = \CafePress\CafeCore\Options\OpeningHours::summary();

	// A cafe that has not set its hours yet gets the real (all closed) week, which
	// would read as "closed forever". Treat "no open day at all" as no data.
	foreach ( $hours as $day ) {
		if ( empty( $day['closed'] ) ) {
			return $hours;
		}
	}

	return array();
}

/**
 * The reservation call to action, or empty when reservations are off.
 *
 * @return array{url:string,phone:string,whatsapp:string,enabled:bool}
 */
function cafepress_reservation_cta(): array {
	$data = cafepress_core();
	$on   = cafepress_has_core()
		&& class_exists( 'CafePress\\CafeCore\\Core\\Settings' )
		&& (bool) \CafePress\CafeCore\Core\Settings::get( 'reservations.enabled', false );

	$business = cafepress_business();

	return array(
		'url'      => (string) $data['reservations'],
		'phone'    => (string) $business['phone'],
		'whatsapp' => (string) $business['whatsapp'],
		'enabled'  => $on && '' !== $data['reservations'],
	);
}
