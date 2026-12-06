<?php
/**
 * Public gallery page.
 *
 * A grid of `<figure>`s with real dimensions and lazy loading. Each image is a
 * link to the full-size file, so the page is usable with scripting off; the
 * lightbox in `assets/js/elementor.js` upgrades the click when it is available.
 *
 * @package CafePresso\CafeCore
 *
 * @var array<int,array{id:int,url:string,large:string,alt:string,caption:string,width:int,height:int}> $images Images.
 * @var int    $columns Grid columns (1–4).
 * @var string $heading Optional page heading, '' for none.
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$cafecore_columns = max( 1, min( 4, (int) $columns ) );
?>
<section class="cafecore cafecore-gallery-page">
	<?php if ( '' !== (string) $heading ) : ?>
		<h2 class="cafecore-gallery-page__title"><?php echo esc_html( (string) $heading ); ?></h2>
	<?php endif; ?>

	<?php if ( ! $images ) : ?>
		<p class="cafecore-gallery-page__empty">
			<?php esc_html_e( 'No photos yet. Add them in CafePresso → Business info → Gallery.', 'cafepresso' ); ?>
		</p>
	<?php else : ?>
		<div class="cafecore-gallery"
			data-cafecore-lightbox
			style="--cp-gallery-columns: <?php echo esc_attr( (string) $cafecore_columns ); ?>; --cp-gallery-ratio: 1 / 1;">
			<ul class="cafecore-gallery__list" role="list">
				<?php foreach ( $images as $cafecore_image ) : ?>
					<li class="cafecore-gallery__item">
						<figure class="cafecore-gallery__figure">
							<a class="cafecore-gallery__link"
								href="<?php echo esc_url( (string) $cafecore_image['large'] ); ?>"
								data-cafecore-lightbox-item>
								<img class="cafecore-gallery__image"
									src="<?php echo esc_url( (string) $cafecore_image['url'] ); ?>"
									alt="<?php echo esc_attr( (string) $cafecore_image['alt'] ); ?>"
									<?php echo (int) $cafecore_image['width'] > 0 ? 'width="' . esc_attr( (string) $cafecore_image['width'] ) . '"' : ''; ?>
									<?php echo (int) $cafecore_image['height'] > 0 ? 'height="' . esc_attr( (string) $cafecore_image['height'] ) . '"' : ''; ?>
									loading="lazy" decoding="async">
							</a>
							<?php if ( '' !== (string) $cafecore_image['caption'] ) : ?>
								<figcaption class="cafecore-gallery__caption"><?php echo esc_html( (string) $cafecore_image['caption'] ); ?></figcaption>
							<?php endif; ?>
						</figure>
					</li>
				<?php endforeach; ?>
			</ul>
		</div>
	<?php endif; ?>
</section>
