<?php
/**
 * Post card.
 *
 * @package CafePress\Theme
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<article id="post-<?php the_ID(); ?>" <?php post_class( 'cp-card cp-card--post' ); ?>>
	<?php if ( has_post_thumbnail() ) : ?>
		<a class="cp-card__media" href="<?php the_permalink(); ?>" tabindex="-1" aria-hidden="true">
			<?php the_post_thumbnail( 'cafepress-card', array( 'loading' => 'lazy', 'decoding' => 'async', 'alt' => '' ) ); ?>
		</a>
	<?php endif; ?>

	<div class="cp-card__body">
		<h2 class="cp-card__title">
			<a href="<?php the_permalink(); ?>"><?php the_title(); ?></a>
		</h2>

		<?php cafepress_post_meta(); ?>

		<div class="cp-card__excerpt">
			<?php the_excerpt(); ?>
		</div>
	</div>
</article>
