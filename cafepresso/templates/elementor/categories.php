<?php
/**
 * Category tiles.
 *
 * @package CafePresso\CafeCore
 *
 * @var array<int,array<string,mixed>> $categories Category rows.
 * @var array                          $heading    Heading data.
 * @var string                         $layout     grid|chips.
 * @var bool                           $show_count Show the item count.
 * @var string                         $link_base  URL to link each tile to, '' for none.
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="cafecore cafecore-widget cafecore-widget--categories cafecore-categories-widget cafecore-categories-widget--<?php echo esc_attr( (string) $layout ); ?>">
	<?php \CafePresso\CafeCore\Helpers\View::output( 'elementor/partials/heading.php', array( 'heading' => $heading ) ); ?>

	<?php if ( ! $categories ) : ?>
		<?php
		if ( isset( $widget ) && is_object( $widget ) && method_exists( $widget, 'render_empty' ) ) {
			$widget->render_empty( __( 'Create a menu category in CafePresso → Categories.', 'cafepresso' ) );
		}
		?>
	<?php else : ?>
		<ul class="cafecore-categories-widget__list" role="list">
			<?php foreach ( $categories as $cafecore_category ) : ?>
				<?php
				$cafecore_url = '' !== (string) $link_base
					? add_query_arg( 'cafecore_cat', (string) $cafecore_category['slug'], (string) $link_base )
					: '';
				$cafecore_tag = '' !== $cafecore_url ? 'a' : 'div';
				?>
				<li class="cafecore-categories-widget__item"
					<?php echo '' !== (string) $cafecore_category['color'] ? 'style="--cp-category: ' . esc_attr( (string) $cafecore_category['color'] ) . '"' : ''; ?>>
					<<?php echo esc_attr( $cafecore_tag ); ?>
						class="cafecore-categories-widget__link"
						<?php echo '' !== $cafecore_url ? 'href="' . esc_url( $cafecore_url ) . '"' : ''; ?>>
						<span class="cafecore-categories-widget__name"><?php echo esc_html( (string) $cafecore_category['name'] ); ?></span>
						<?php if ( $show_count ) : ?>
							<span class="cafecore-categories-widget__count"><?php echo esc_html( (string) $cafecore_category['count'] ); ?></span>
						<?php endif; ?>
						<?php if ( '' !== (string) $cafecore_category['description'] ) : ?>
							<span class="cafecore-categories-widget__description"><?php echo esc_html( (string) $cafecore_category['description'] ); ?></span>
						<?php endif; ?>
					</<?php echo esc_attr( $cafecore_tag ); ?>>
				</li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>
</div>
