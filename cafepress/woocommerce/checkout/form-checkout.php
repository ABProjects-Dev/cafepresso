<?php
/**
 * Checkout form.
 *
 * Overrides `checkout/form-checkout.php`. Two columns on a wide screen, one on a
 * phone, and the coupon/notice block above the form where a guest expects it. All
 * the actual fields stay WooCommerce's: address formats differ per country and
 * are the shop's business, not the theme's.
 *
 * @package CafePress\Theme
 * @version 3.5.0
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! $checkout instanceof WC_Checkout ) {
	return;
}

/**
 * Fires before the checkout form.
 */
do_action( 'woocommerce_before_checkout_form', $checkout );

// A guest who is not allowed to check out already saw a notice from WooCommerce.
if ( ! $checkout->is_registration_enabled() && $checkout->is_registration_required() && ! is_user_logged_in() ) {
	echo esc_html( apply_filters( 'woocommerce_checkout_must_be_logged_in_message', __( 'You must be logged in to checkout.', 'cafepress' ) ) );
	return;
}
?>
<form name="checkout" method="post" class="checkout woocommerce-checkout cp-checkout" action="<?php echo esc_url( wc_get_checkout_url() ); ?>" enctype="multipart/form-data" aria-label="<?php esc_attr_e( 'Checkout', 'cafepress' ); ?>">
	<div class="cp-checkout__grid">
		<div class="cp-checkout__main">
			<?php if ( $checkout->get_checkout_fields() ) : ?>
				<?php
				/**
				 * Fires before the customer details block.
				 */
				do_action( 'woocommerce_checkout_before_customer_details' );
				?>
				<div id="customer_details" class="cp-checkout__details">
					<div class="col-1"><?php do_action( 'woocommerce_checkout_billing' ); ?></div>
					<div class="col-2"><?php do_action( 'woocommerce_checkout_shipping' ); ?></div>
				</div>
				<?php
				/**
				 * Fires after the customer details block.
				 */
				do_action( 'woocommerce_checkout_after_customer_details' );
				?>
			<?php endif; ?>

			<?php do_action( 'woocommerce_checkout_before_order_review_heading' ); ?>

			<h2 id="order_review_heading" class="cp-checkout__heading"><?php esc_html_e( 'Your order', 'cafepress' ); ?></h2>

			<?php do_action( 'woocommerce_checkout_before_order_review' ); ?>
		</div>

		<aside class="cp-checkout__review" aria-labelledby="order_review_heading">
			<div id="order_review" class="woocommerce-checkout-review-order">
				<?php do_action( 'woocommerce_checkout_order_review' ); ?>
			</div>
		</aside>
	</div>
</form>

<?php
/**
 * Fires after the checkout form.
 */
do_action( 'woocommerce_after_checkout_form', $checkout );
