<?php
/**
 * Single product.
 *
 * The product page of a cafe is a menu item with a picture: the theme keeps
 * WooCommerce's own template parts (`content-single-product.php`, the summary
 * hooks, the tabs) and only supplies the surrounding page.
 *
 * @package CafePress\Theme
 * @version 8.6.0
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header();

/**
 * Fires before the single product content.
 */
do_action( 'woocommerce_before_main_content' );

while ( have_posts() ) :
	the_post();

	wc_get_template_part( 'content', 'single-product' );
endwhile;

/**
 * Fires after the single product content.
 */
do_action( 'woocommerce_after_main_content' );

/**
 * Sidebar. Kept because a shop plugin may register widgets the owner expects to
 * see; empty by default.
 */
do_action( 'woocommerce_sidebar' );

get_footer();
