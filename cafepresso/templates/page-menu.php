<?php
/**
 * Template Name: Menu (CafePresso)
 * Template Post Type: page
 *
 * Full-page wrapper for the public menu.
 *
 * Why the menu page does not simply use the theme's page.php: the menu is a wide,
 * interactive layout that must look the same on any theme — the menu is business
 * data, not a theme detail. The wrapper stays deliberately thin: the theme's
 * header and footer when the theme provides them, a container, and the content
 * (which renders `[cafecore_menu]`, added automatically by Frontend\Menu when the
 * page is empty). Every control lives in the shortcode output, not here.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$cafecore_has_theme = function_exists( 'get_header' ) && function_exists( 'get_footer' );

if ( $cafecore_has_theme ) {
	get_header();
}
?>
<main id="cafecore-menu-page" class="cafecore cafecore-menu-page<?php echo $cafecore_has_theme ? '' : ' cafecore-menu-page--solo'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- literal class name. ?>">
	<div class="cafecore-menu-page__inner">
		<?php
		while ( have_posts() ) :
			the_post();
			?>
			<article id="post-<?php the_ID(); ?>" <?php post_class( 'cafecore-menu-page__entry' ); ?>>
				<?php if ( ! is_front_page() ) : ?>
					<header class="cafecore-menu-page__header">
						<h1 class="cafecore-menu-page__title"><?php the_title(); ?></h1>
					</header>
				<?php endif; ?>

				<div class="cafecore-menu-page__content">
					<?php the_content(); ?>
				</div>
			</article>
			<?php
		endwhile;
		?>
	</div>
</main>
<?php
if ( $cafecore_has_theme ) {
	get_footer();
}
