<?php
/**
 * Search results.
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
	<?php
	cafepress_page_header(
		sprintf(
			/* translators: %s: search query. */
			__( 'Results for “%s”', 'cafepress' ),
			(string) get_search_query()
		)
	);
	?>
	<div class="cp-container">
		<?php if ( have_posts() ) : ?>
			<div class="cp-post-list">
				<?php
				while ( have_posts() ) :
					the_post();
					get_template_part( 'template-parts/loop/card' );
				endwhile;
				?>
			</div>
			<?php cafepress_pagination(); ?>
		<?php else : ?>
			<div class="cp-empty-state">
				<h2><?php esc_html_e( 'No results', 'cafepress' ); ?></h2>
				<p><?php esc_html_e( 'Try a different word — or browse the menu.', 'cafepress' ); ?></p>
				<?php get_search_form(); ?>
			</div>
		<?php endif; ?>
	</div>
</main>
<?php
get_footer();
