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
			<?php get_template_part( 'template-parts/header/site-branding' ); ?>
			<?php get_template_part( 'template-parts/header/navigation' ); ?>

			<?php get_template_part( 'template-parts/header/actions' ); ?>
		</div>
	</header>

	<div id="cp-main" class="cp-site-main">
