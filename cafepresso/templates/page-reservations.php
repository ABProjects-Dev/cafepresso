<?php
/**
 * Template Name: Table reservation (CafePresso)
 * Template Post Type: page
 *
 * Full-page wrapper for the reservation screen.
 *
 * Deliberately a near-copy of page-menu.php rather than a shared include: a
 * template that WordPress resolves by name must exist as its own file, and keeping
 * it thin (theme header/footer, a container, the content) means a child theme can
 * override one without touching the other. All the behaviour is in
 * `[cafecore_reservation_form]`.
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
<main id="cafecore-reservations-page" class="cafecore cafecore-reservations-page<?php echo $cafecore_has_theme ? '' : ' cafecore-reservations-page--solo'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- literal class name. ?>">
	<div class="cafecore-reservations-page__inner">
		<?php
		while ( have_posts() ) :
			the_post();
			?>
			<article id="post-<?php the_ID(); ?>" <?php post_class( 'cafecore-reservations-page__entry' ); ?>>
				<?php if ( ! is_front_page() ) : ?>
					<header class="cafecore-reservations-page__header">
						<h1 class="cafecore-reservations-page__title"><?php the_title(); ?></h1>
					</header>
				<?php endif; ?>

				<div class="cafecore-reservations-page__content">
					<?php
					the_content();

					// Rendered here as well as through the shortcode: the shortcode
					// covers an owner who deletes the page content, this covers a page
					// created before the shortcode existed.
					if ( false === strpos( (string) get_post()->post_content, '[cafecore_reservation_form' ) ) {
						echo \CafePresso\CafeCore\Helpers\View::render( 'reservations.php', ( new \CafePresso\CafeCore\Frontend\Reservations() )->template_data() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- template escapes its own values.
					}
					?>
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
