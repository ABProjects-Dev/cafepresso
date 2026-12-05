<?php
/**
 * Cafe Core integration.
 *
 * The theme never reads Cafe Core internals directly; it goes through the small
 * API below so a refactor inside the plugin cannot break the theme.
 *
 * @package CafePress\Theme
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One entry point for theme code.
 *
 * @return array<string,mixed>
 */
function cafepress_core(): array {
	return array(
		'available'    => cafepress_has_core(),
		'business'     => cafepress_business(),
		'menu_url'     => cafepress_core_page_url( 'menu' ),
		'reservations' => cafepress_core_page_url( 'reservations' ),
		'gallery'      => cafepress_core_page_url( 'gallery' ),
		'contact'      => cafepress_core_page_url( 'contact' ),
		'ordering'     => cafepress_has_core()
			&& class_exists( 'CafePress\\CafeCore\\Core\\Settings' )
			&& class_exists( 'WooCommerce' )
			&& (bool) \CafePress\CafeCore\Core\Settings::get( 'menu.enable_ordering', false ),
	);
}

/**
 * URL of a page provisioned by Cafe Core, or '' when missing.
 *
 * @param string $key Page key.
 * @return string
 */
function cafepress_core_page_url( string $key ): string {
	if ( ! cafepress_has_core() || ! class_exists( 'CafePress\\CafeCore\\Helpers\\Pages' ) ) {
		return '';
	}

	return \CafePress\CafeCore\Helpers\Pages::url( $key );
}

/**
 * Tells Cafe Core that the theme is active, so the plugin can enable the
 * integration-aware defaults (menu template, RTL admin, etc).
 *
 * @return void
 */
function cafepress_notify_core(): void {
	update_option( 'cafecore_theme', 'cafepress' );
}
add_action( 'after_switch_theme', 'cafepress_notify_core' );

/**
 * After switching away from CafePress, the plugin should stop assuming our
 * template files exist.
 *
 * @return void
 */
function cafepress_notify_core_leave(): void {
	update_option( 'cafecore_theme', '' );
}
add_action( 'switch_theme', 'cafepress_notify_core_leave' );

/**
 * Registers the widget areas used by Cafe Core widgets when present.
 *
 * @param string[] $areas Existing areas.
 * @return string[]
 */
function cafepress_core_widget_areas( array $areas ): array {
	if ( cafepress_has_core() ) {
		$areas[] = 'cafecore-menu-sidebar';
	}

	return $areas;
}
add_filter( 'cafepress/widget_areas', 'cafepress_core_widget_areas' );
