<?php
/**
 * Site header.
 *
 * @package CafePress\Theme
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<link rel="profile" href="https://gmpg.org/xfn/11">
	<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>

<a class="cp-skip-link screen-reader-text" href="#cp-main"><?php esc_html_e( 'Skip to content', 'cafepress' ); ?></a>

<div id="cp-page" class="cp-page">
	<header id="cp-header" class="cp-header" role="banner">
		<div class="cp-container cp-header__inner">
			<?php cafepress_site_branding(); ?>

			<nav class="cp-header__nav" aria-label="<?php esc_attr_e( 'Primary', 'cafepress' ); ?>">
				<?php cafepress_primary_nav(); ?>
			</nav>

			<div class="cp-header__actions">
				<?php cafepress_open_status(); ?>

				<?php
				$cafepress_data = cafepress_core();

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
				?>

				<?php cafepress_nav_toggle(); ?>
			</div>
		</div>
	</header>

	<div id="cp-main" class="cp-site-main">
