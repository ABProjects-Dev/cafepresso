<?php
/**
 * Photo gallery.
 *
 * `<figure>`/`<figcaption>`, real `width`/`height` from the attachment where
 * available, lazy loading, and the lightbox is a progressive enhancement: without
 * script each image links to its full-size file, which is still a usable gallery.
 *
 * @package CafePresso\CafeCore
 *
 * @var array<int,array{url:string,alt:string,width:int,height:int,large?:string,caption?:string}> $images Images.
 * @var array   $heading Heading data.
 * @var int     $columns Columns (1–6).
 * @var bool    $lightbox Whether to add data attributes for the script.
 * @var string  $ratio    CSS aspect-ratio value.
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$cafecore_columns = max( 1, min( 6, (int) $columns ) );
?>
<div class="cafecore cafecore-widget cafecore-widget--gallery cafecore-gallery"
	style="--cp-gallery-columns: <?php echo esc_attr( (string) $cafecore_columns ); ?>; --cp-gallery-ratio: <?php echo esc_attr( (string) $ratio ); ?>;"
	<?php echo $lightbox ? 'data-cafecore-lightbox' : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed attribute name, not a value. ?>>
	<?php \CafePresso\CafeCore\Helpers\View::output( 'elementor/partials/heading.php', array( 'heading' => $heading ) ); ?>

	<?php if ( ! $images ) : ?>
		<?php
		if ( isset( $widget ) && is_object( $widget ) && method_exists( $widget, 'render_empty' ) ) {
			$widget->render_empty( __( 'Choose images in the widget settings.', 'cafepresso' ) );
		}
		?>
	<?php else : ?>
		<ul class="cafecore-gallery__list" role="list">
			<?php foreach ( $images as $cafecore_image ) : ?>
				<li class="cafecore-gallery__item">
					<figure class="cafecore-gallery__figure">
						<a class="cafecore-gallery__link"
							href="<?php echo esc_url( (string) ( isset( $cafecore_image['large'] ) ? $cafecore_image['large'] : $cafecore_image['url'] ) ); ?>"
							<?php echo $lightbox ? 'data-cafecore-lightbox-item' : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed attribute name, not a value. ?>>
							<img class="cafecore-gallery__image"
								src="<?php echo esc_url( (string) $cafecore_image['url'] ); ?>"
								alt="<?php echo esc_attr( (string) $cafecore_image['alt'] ); ?>"
								<?php echo (int) $cafecore_image['width'] > 0 ? 'width="' . esc_attr( (string) $cafecore_image['width'] ) . '"' : ''; ?>
								<?php echo (int) $cafecore_image['height'] > 0 ? 'height="' . esc_attr( (string) $cafecore_image['height'] ) . '"' : ''; ?>
								loading="lazy" decoding="async">
						</a>
						<?php if ( '' !== (string) ( isset( $cafecore_image['caption'] ) ? $cafecore_image['caption'] : '' ) ) : ?>
							<figcaption class="cafecore-gallery__caption"><?php echo esc_html( (string) $cafecore_image['caption'] ); ?></figcaption>
						<?php endif; ?>
					</figure>
				</li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>
</div>
