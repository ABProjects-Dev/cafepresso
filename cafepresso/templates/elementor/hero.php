<?php
/**
 * Hero banner: image, title, text, up to two buttons.
 *
 * The headline is a real heading element chosen by the editor, and the background is
 * an <img> with alt text rather than a CSS background: a background image is
 * invisible to a screen reader and to anyone with images off.
 *
 * @package CafePresso\CafeCore
 *
 * @var array<string,mixed> $heading   Heading data.
 * @var string              $text      Paragraph.
 * @var array{url:string,alt:string,width:int,height:int} $image Image.
 * @var array<int,array{label:string,url:string,style:string,external:bool}> $buttons Buttons.
 * @var string              $align     start|center.
 * @var string              $overlay   none|dark|light.
 * @var string              $min_height CSS min-height.
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<section class="cafecore cafecore-widget cafecore-widget--hero cafecore-hero cafecore-hero--<?php echo esc_attr( (string) $align ); ?> cafecore-hero--overlay-<?php echo esc_attr( (string) $overlay ); ?>"
	style="--cp-hero-min-height: <?php echo esc_attr( (string) max( 0, min( 900, (int) $min_height ) ) ); ?>px;">
	<?php if ( '' !== (string) $image['url'] ) : ?>
		<img class="cafecore-hero__image"
			src="<?php echo esc_url( (string) $image['url'] ); ?>"
			alt="<?php echo esc_attr( (string) $image['alt'] ); ?>"
			<?php echo (int) $image['width'] > 0 ? 'width="' . esc_attr( (string) $image['width'] ) . '"' : ''; ?>
			<?php echo (int) $image['height'] > 0 ? 'height="' . esc_attr( (string) $image['height'] ) . '"' : ''; ?>
			decoding="async" fetchpriority="high">
	<?php endif; ?>

	<div class="cafecore-hero__content">
		<?php \CafePresso\CafeCore\Helpers\View::output( 'elementor/partials/heading.php', array( 'heading' => $heading ) ); ?>

		<?php if ( '' !== (string) $text ) : ?>
			<p class="cafecore-hero__text"><?php echo esc_html( (string) $text ); ?></p>
		<?php endif; ?>

		<?php if ( $buttons ) : ?>
			<p class="cafecore-hero__buttons">
				<?php foreach ( $buttons as $cafecore_button ) : ?>
					<a class="cafecore-button<?php echo 'primary' === (string) $cafecore_button['style'] ? '' : ' cafecore-button--ghost'; ?>"
						href="<?php echo esc_url( (string) $cafecore_button['url'] ); ?>"
						<?php echo ! empty( $cafecore_button['external'] ) ? 'rel="noopener nofollow" target="_blank"' : ''; ?>>
						<?php echo esc_html( (string) $cafecore_button['label'] ); ?>
					</a>
				<?php endforeach; ?>
			</p>
		<?php endif; ?>
	</div>
</section>
