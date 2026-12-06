<?php
/**
 * Template Name: Full width
 * Template Post Type: page
 *
 * @package CafePress\Theme
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header();
?>
<main id="cp-content" class="cp-main cp-main--flush">
	<?php
	while ( have_posts() ) :
		the_post();
		?>
		<article id="post-<?php the_ID(); ?>" <?php post_class( 'cp-entry cp-entry--wide' ); ?>>
			<div class="cp-entry-content cp-entry-content--wide">
				<?php the_content(); ?>
			</div>
		</article>
		<?php
	endwhile;
	?>
</main>
<?php
get_footer();
