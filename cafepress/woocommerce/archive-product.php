<?php
/**
 * Shop archive.
 *
 * WooCommerce override. The header, the breadcrumbs and the grid come from the
 * theme; the loop itself stays WooCommerce's, so extensions that hook
 * `woocommerce_before_shop_loop_item` keep working.
 *
 * `wc_get_template_part( 'content', 'product' )` is deliberately *not* wrapped in
 * our own card markup: a plugin that adds a badge or a quick-view button to the
 * product card expects to be inside WooCommerce's `<li>`.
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
 * Fires before the shop loop, after the theme's header.
 */
do_action( 'woocommerce_before_main_content' );
?>
<header class="cp-page-header">
	<div class="cp-container">
		<?php if ( apply_filters( 'woocommerce_show_page_title', true ) ) : ?>
			<h1 class="cp-page-title"><?php woocommerce_page_title(); ?></h1>
		<?php endif; ?>

		<?php
		/**
		 * Fires inside the shop page header. WooCommerce prints the archive
		 * description here.
		 */
		do_action( 'woocommerce_archive_description' );
		?>
	</div>
</header>

<div class="cp-shop__body">
	<?php if ( woocommerce_product_loop() ) : ?>
		<div class="cp-shop__toolbar">
			<?php
			/**
			 * Fires before the product loop: result count, sorting, layout toggles.
			 */
			do_action( 'woocommerce_before_shop_loop' );
			?>
		</div>

		<?php woocommerce_product_loop_start(); ?>

		<?php if ( wc_get_loop_prop( 'total' ) ) : ?>
			<?php
			while ( have_posts() ) :
				the_post();

				/**
				 * Fires for each product in the loop.
				 */
				do_action( 'woocommerce_shop_loop' );

				wc_get_template_part( 'content', 'product' );
			endwhile;
			?>
		<?php endif; ?>

		<?php woocommerce_product_loop_end(); ?>

		<?php
		/**
		 * Fires after the loop: pagination.
		 */
		do_action( 'woocommerce_after_shop_loop' );
		?>
	<?php else : ?>
		<div class="cp-empty-state">
			<?php
			/**
			 * Fires when no products matched.
			 */
			do_action( 'woocommerce_no_products_found' );
			?>
		</div>
	<?php endif; ?>
</div>
<?php
/**
 * Fires after the shop content.
 */
do_action( 'woocommerce_after_main_content' );

get_footer();
