<?php
/**
 * Price list.
 *
 * A printable two-column list (title … price) with an optional description, for a
 * cafe whose prices are not products in the menu, or for a "today's specials" card.
 * A definition list, because that is what a name and its price are.
 *
 * @package CafePresso\CafeCore
 *
 * @var array<int,array{title:string,description:string,price:float,price_label:string,note:string}> $rows Rows.
 * @var array  $heading Heading data.
 * @var bool   $show_description Show the description.
 * @var bool   $show_note Show the note.
 * @var string $currency Currency suffix.
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="cafecore cafecore-widget cafecore-widget--price-list cafecore-price-list">
	<?php \CafePresso\CafeCore\Helpers\View::output( 'elementor/partials/heading.php', array( 'heading' => $heading ) ); ?>

	<?php if ( ! $rows ) : ?>
		<?php
		if ( isset( $widget ) && is_object( $widget ) && method_exists( $widget, 'render_empty' ) ) {
			$widget->render_empty( __( 'Add a row with a title and a price.', 'cafepresso' ) );
		}
		?>
	<?php else : ?>
		<dl class="cafecore-price-list__list">
			<?php foreach ( $rows as $cafecore_row ) : ?>
				<div class="cafecore-price-list__row">
					<dt class="cafecore-price-list__title">
						<?php echo esc_html( (string) $cafecore_row['title'] ); ?>
						<?php if ( $show_note && '' !== (string) $cafecore_row['note'] ) : ?>
							<span class="cafecore-price-list__note"><?php echo esc_html( (string) $cafecore_row['note'] ); ?></span>
						<?php endif; ?>
					</dt>
					<dd class="cafecore-price-list__price">
						<?php if ( '' === (string) $cafecore_row['price_label'] ) : ?>
							<span class="cafecore-price-list__free"><?php esc_html_e( 'Ask', 'cafepresso' ); ?></span>
						<?php else : ?>
							<span class="cafecore-price-list__amount"><?php echo esc_html( (string) $cafecore_row['price_label'] ); ?></span>
							<?php if ( '' !== (string) $currency ) : ?>
								<span class="cafecore-price-list__currency"><?php echo esc_html( (string) $currency ); ?></span>
							<?php endif; ?>
						<?php endif; ?>
					</dd>
					<?php if ( $show_description && '' !== (string) $cafecore_row['description'] ) : ?>
						<dd class="cafecore-price-list__description"><?php echo esc_html( (string) $cafecore_row['description'] ); ?></dd>
					<?php endif; ?>
				</div>
			<?php endforeach; ?>
		</dl>
	<?php endif; ?>
</div>
