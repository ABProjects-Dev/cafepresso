<?php
/**
 * Fallback template.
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
				<h1><?php esc_html_e( 'Nothing found', 'cafepress' ); ?></h1>
				<p><?php esc_html_e( 'Try a different search or head back to the homepage.', 'cafepress' ); ?></p>
				<?php get_search_form(); ?>
			</div>
		<?php endif; ?>
	</div>
</main>
<?php
get_footer();
