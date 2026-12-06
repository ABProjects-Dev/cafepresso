<?php
/**
 * Header: open-status, menu button, cart and the nav toggle.
 *
 * Every part is conditional on the data actually existing, so a site that has not
 * filled in its hours or has no WooCommerce still gets a clean header instead of
 * empty buttons.
 *
 * @package CafePress\Theme
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$cafepress_data = cafepress_core();
?>
<div class="cp-header__actions">
	<?php
	if ( get_theme_mod( 'cafepress_show_open_status', true ) ) {
		cafepress_open_status();
	}

	if ( '' !== $cafepress_data['menu_url'] ) :
		?>
		<a class="cp-button cp-button--primary cp-header__cta" href="<?php echo esc_url( (string) $cafepress_data['menu_url'] ); ?>">
			<?php esc_html_e( 'View menu', 'cafepress' ); ?>
		</a>
		<?php
	endif;

	if ( function_exists( 'cafepress_cart_link' ) ) {
		cafepress_cart_link();
	}

	cafepress_nav_toggle();
	?>
</div>
