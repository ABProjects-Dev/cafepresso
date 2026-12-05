<?php
/**
 * My account.
 *
 * Overrides `myaccount/my-account.php`: the theme supplies the two-column shell
 * and WooCommerce keeps ownership of both pieces of content. The navigation stays
 * behind `woocommerce_account_navigation` (its own `navigation.php` template)
 * instead of being rebuilt here, so an endpoint added by another plugin — and any
 * filter on the menu items — keeps working.
 *
 * @package CafePress\Theme
 * @version 3.5.0
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Fires before the account area.
 */
do_action( 'woocommerce_before_account_navigation' );

if ( ! is_user_logged_in() ) {
	// A guest sees the login form and nothing else: a navigation column of links
	// that all redirect back to the login form is noise.
	echo '<div class="cp-account cp-account--guest woocommerce-MyAccount-content">';

	woocommerce_output_all_notices();

	/**
	 * Fires the account content, which for a guest is the login/registration form.
	 */
	do_action( 'woocommerce_account_content' );

	echo '</div>';

	do_action( 'woocommerce_after_account_navigation' );

	return;
}
?>
<div class="cp-account">
	<div class="cp-account__nav">
		<?php
		/**
		 * Fires the account navigation (WooCommerce's `navigation.php`).
		 */
		do_action( 'woocommerce_account_navigation' );
		?>
	</div>

	<div class="cp-account__content woocommerce-MyAccount-content">
		<?php
		woocommerce_output_all_notices();

		/**
		 * Fires the endpoint content: orders, addresses, downloads, edit account.
		 */
		do_action( 'woocommerce_account_content' );
		?>
	</div>
</div>
<?php
/**
 * Fires after the account area.
 */
do_action( 'woocommerce_after_account_navigation' );
