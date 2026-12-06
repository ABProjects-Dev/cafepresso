<?php
/**
 * One or two call-to-action buttons.
 *
 * Shared by the booking button, the order button and the generic call-to-action
 * widget: the only difference between them is where the link comes from and what it
 * says, and duplicating the markup three times is how three buttons end up with
 * three different accessibility stories.
 *
 * @package CafePresso\CafeCore
 *
 * @var array<int,array{label:string,url:string,style:string,external:bool}> $buttons Buttons to render.
 * @var array    $heading  Heading data.
 * @var string   $align    start|center|end.
 * @var string   $note     Small line under the buttons.
 * @var string   $empty    Optional: what is missing, when that is not the label or the link.
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="cafecore cafecore-widget cafecore-widget--buttons cafecore-cta cafecore-cta--<?php echo esc_attr( (string) $align ); ?>">
	<?php \CafePresso\CafeCore\Helpers\View::output( 'elementor/partials/heading.php', array( 'heading' => $heading ) ); ?>

	<?php if ( ! $buttons ) : ?>
		<?php
		if ( isset( $widget ) && is_object( $widget ) && method_exists( $widget, 'render_empty' ) ) {
			$widget->render_empty( isset( $empty ) && '' !== (string) $empty ? (string) $empty : __( 'Set a label and a link in the widget settings.', 'cafepresso' ) );
		}
		?>
	<?php else : ?>
		<p class="cafecore-cta__buttons">
			<?php foreach ( $buttons as $cafecore_button ) : ?>
				<a class="cafecore-button<?php echo 'primary' === (string) $cafecore_button['style'] ? '' : ' cafecore-button--ghost'; ?>"
					href="<?php echo esc_url( (string) $cafecore_button['url'] ); ?>"
					<?php echo ! empty( $cafecore_button['external'] ) ? 'rel="noopener nofollow" target="_blank"' : ''; ?>>
					<?php echo esc_html( (string) $cafecore_button['label'] ); ?>
				</a>
			<?php endforeach; ?>
		</p>
		<?php if ( '' !== (string) $note ) : ?>
			<p class="cafecore-cta__note"><?php echo esc_html( (string) $note ); ?></p>
		<?php endif; ?>
	<?php endif; ?>
</div>
