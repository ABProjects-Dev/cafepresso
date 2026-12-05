<?php
/**
 * WooCommerce integration.
 *
 * All hooks are registered inside a class_exists() guard, so the theme is fully
 * functional on a site without WooCommerce.
 *
 * @package CafePress\Theme
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WooCommerce' ) ) {
	return;
}

/**
 * Removes the default WooCommerce wrapper so our layout controls the page.
 *
 * @return void
 */
function cafepress_woocommerce_setup(): void {
	remove_action( 'woocommerce_before_main_content', 'woocommerce_output_content_wrapper', 10 );
	remove_action( 'woocommerce_after_main_content', 'woocommerce_output_content_wrapper_end', 10 );
	remove_action( 'woocommerce_sidebar', 'woocommerce_get_sidebar', 10 );

	add_action( 'woocommerce_before_main_content', 'cafepress_woocommerce_wrapper_start', 10 );
	add_action( 'woocommerce_after_main_content', 'cafepress_woocommerce_wrapper_end', 10 );
}
add_action( 'after_setup_theme', 'cafepress_woocommerce_setup' );

/**
 * @return void
 */
function cafepress_woocommerce_wrapper_start(): void {
	echo '<main id="cp-main" class="cp-main cp-shop"><div class="cp-container">';
	cafepress_breadcrumbs();
}

/**
 * @return void
 */
function cafepress_woocommerce_wrapper_end(): void {
	echo '</div></main>';
}

/**
 * Products per row / per page tuned for the cafe grid.
 *
 * @return int
 */
function cafepress_products_per_row(): int {
	return 3;
}
add_filter( 'loop_shop_columns', 'cafepress_products_per_row' );

/**
 * @return int
 */
function cafepress_products_per_page(): int {
	return 12;
}
add_filter( 'loop_shop_per_page', 'cafepress_products_per_page', 20 );

/**
 * Cart fragment refresh so the header counter updates with AJAX.
 *
 * @param array $fragments Existing fragments.
 * @return array
 */
function cafepress_cart_fragments( array $fragments ): array {
	ob_start();
	cafepress_cart_link();
	$fragments['a.cp-cart-link'] = ob_get_clean();

	return $fragments;
}
add_filter( 'woocommerce_add_to_cart_fragments', 'cafepress_cart_fragments' );

/**
 * Header cart link with a live count.
 *
 * @return void
 */
function cafepress_cart_link(): void {
	if ( ! function_exists( 'wc_get_cart_url' ) ) {
		return;
	}

	$count = function_exists( 'WC' ) && WC()->cart ? (int) WC()->cart->get_cart_contents_count() : 0;

	printf(
		'<a class="cp-cart-link" href="%1$s"><span class="cp-cart-link__label">%2$s</span><span class="cp-cart-link__count">%3$s</span></a>',
		esc_url( wc_get_cart_url() ),
		esc_html__( 'Cart', 'cafepress' ),
		esc_html( (string) $count )
	);
}

/**
 * Gallery thumbnails use the theme's square crop.
 *
 * @return array<string,int>
 */
function cafepress_woocommerce_gallery_size(): array {
	return array(
		'width'  => 640,
		'height' => 640,
		'crop'   => true,
	);
}
add_filter( 'woocommerce_get_image_size_gallery_thumbnail', 'cafepress_woocommerce_gallery_size' );
