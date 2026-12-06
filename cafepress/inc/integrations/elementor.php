<?php
/**
 * Elementor integration.
 *
 * Phase 1 only registers the theme's Elementor locations and a widget category.
 * The 18 widgets ship in Phase 6; the guards below mean the theme is perfectly
 * happy when Elementor is absent or older than 3.5.
 *
 * @package CafePress\Theme
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! did_action( 'elementor/loaded' ) ) {
	return;
}

/**
 * Registers theme locations for Elementor Pro (header/footer/single/archive).
 *
 * @param object $manager Elementor locations manager.
 * @return void
 */
function cafepress_elementor_locations( $manager ): void {
	if ( ! is_object( $manager ) || ! method_exists( $manager, 'register_all_core_location' ) ) {
		return;
	}

	$manager->register_all_core_location();
}
add_action( 'elementor/theme/register_locations', 'cafepress_elementor_locations' );

/**
 * Adds a CafePress widget category to the Elementor panel.
 *
 * @param object $elements_manager Elements manager.
 * @return void
 */
function cafepress_elementor_category( $elements_manager ): void {
	if ( ! is_object( $elements_manager ) || ! method_exists( $elements_manager, 'add_category' ) ) {
		return;
	}

	$elements_manager->add_category(
		'cafepress',
		array(
			'title' => __( 'CafePress', 'cafepress' ),
			'icon'  => 'eicon-coffee',
		)
	);
}
add_action( 'elementor/elements/categories_registered', 'cafepress_elementor_category' );

/**
 * Tells Cafe Core the Elementor version so widgets can adapt their markup.
 *
 * @return void
 */
function cafepress_elementor_version_notice(): void {
	if ( defined( 'ELEMENTOR_VERSION' ) && version_compare( ELEMENTOR_VERSION, '3.5', '<' ) && current_user_can( 'update_plugins' ) ) {
		printf(
			'<div class="notice notice-warning"><p>%s</p></div>',
			esc_html__( 'CafePress widgets need Elementor 3.5 or newer. Please update Elementor.', 'cafepress' )
		);
	}
}
add_action( 'admin_notices', 'cafepress_elementor_version_notice' );
