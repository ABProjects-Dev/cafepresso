<?php
/**
 * Single post template.
 *
 * @package CafePress\Theme
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header();
?>
<main id="cp-content" class="cp-main">
	<div class="cp-container">
		<?php
		while ( have_posts() ) :
			the_post();
			?>
			<article id="post-<?php the_ID(); ?>" <?php post_class( 'cp-single' ); ?>>
				<header class="cp-single__header">
					<?php cafepress_breadcrumbs(); ?>
					<h1 class="cp-single__title"><?php the_title(); ?></h1>
					<?php cafepress_post_meta(); ?>
				</header>

				<?php cafepress_post_thumbnail( 'cafepress-wide' ); ?>

				<div class="cp-entry-content">
					<?php the_content(); ?>
					<?php
					wp_link_pages( array(
						'before' => '<nav class="cp-pagination">',
						'after'  => '</nav>',
					) );
					?>
				</div>

				<footer class="cp-single__footer">
					<?php the_tags( '<ul class="cp-tags"><li>', '</li><li>', '</li></ul>' ); ?>
				</footer>
			</article>

			<?php
			the_post_navigation( array(
				'prev_text' => '<span class="cp-nav-label">' . esc_html__( 'Previous', 'cafepress' ) . '</span> %title',
				'next_text' => '<span class="cp-nav-label">' . esc_html__( 'Next', 'cafepress' ) . '</span> %title',
			) );

			if ( comments_open() || get_comments_number() ) {
				comments_template();
			}
		endwhile;
		?>
	</div>
</main>
<?php
get_footer();
