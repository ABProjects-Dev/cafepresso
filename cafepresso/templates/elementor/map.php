<?php
/**
 * Map block.
 *
 * No embedded map, on purpose (docs/architecture.md §8): a key-less Google or
 * OSM iframe is either a grey rectangle or a cookie placed on the guest before
 * they asked for one. This block shows a styled, still-clickable address card and
 * lets the guest's own maps app open — which is what most people do on a phone.
 *
 * @package CafePresso\CafeCore
 *
 * @var array<string,mixed> $business Data::business().
 * @var array               $heading  Heading data.
 * @var int                 $height   Minimum height in px.
 * @var string              $label    Link label.
 * @var bool                $show_address Show the address as text.
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="cafecore cafecore-widget cafecore-widget--map">
	<?php \CafePresso\CafeCore\Helpers\View::output( 'elementor/partials/heading.php', array( 'heading' => $heading ) ); ?>

	<?php if ( '' === (string) $business['map_url'] ) : ?>
		<?php
		if ( isset( $widget ) && is_object( $widget ) && method_exists( $widget, 'render_empty' ) ) {
			$widget->render_empty( __( 'Add your address or coordinates in CafePresso → Business info.', 'cafepresso' ) );
		}
		?>
	<?php else : ?>
	<div class="cafecore-map" style="--cp-map-height: <?php echo esc_attr( (string) max( 120, min( 720, (int) $height ) ) ); ?>px;">
		<p class="cafecore-map__body">
			<a class="cafecore-map__card" href="<?php echo esc_url( (string) $business['map_url'] ); ?>" rel="noopener nofollow" target="_blank">
				<span class="cafecore-map__pin" aria-hidden="true">&#9679;</span>
				<?php if ( $show_address && '' !== (string) $business['address'] ) : ?>
					<span class="cafecore-map__address"><?php echo esc_html( (string) $business['address'] ); ?></span>
				<?php endif; ?>
				<span class="cafecore-map__label"><?php echo esc_html( (string) $label ); ?></span>
			</a>
		</p>
	</div>
	<?php endif; ?>
</div>
