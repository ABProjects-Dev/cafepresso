<?php
/**
 * Archive template.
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
	<?php cafepress_page_header( wp_strip_all_tags( (string) get_the_archive_description() ) ); ?>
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
				<h2><?php esc_html_e( 'Nothing here yet', 'cafepress' ); ?></h2>
				<p><?php esc_html_e( 'Try another category or the search box.', 'cafepress' ); ?></p>
				<?php get_search_form(); ?>
			</div>
		<?php endif; ?>
	</div>
</main>
<?php
get_footer();
