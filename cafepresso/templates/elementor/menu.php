<?php
/**
 * Menu widget.
 *
 * Deliberately *not* `templates/menu.php` with a flag: the page menu owns the
 * search box, the sort select, the category bar and pagination, because on a menu
 * page those are the point. A widget dropped into a home page wants a short,
 * quiet list. Sharing the template would mean either a home page with a search
 * field that filters nothing visible, or a menu page that lost its toolbar.
 *
 * @package CafePresso\CafeCore
 *
 * @var array<int,array<string,mixed>>  $items       Menu items.
 * @var array{show:bool,title:string,subheading:string,tag:string} $heading Heading.
 * @var string                          $layout      grid|list.
 * @var int                             $columns     Grid columns (1–4).
 * @var bool                            $show_price  Show the price.
 * @var bool                            $show_image  Show the image.
 * @var bool                            $show_excerpt Show the description.
 * @var bool                            $show_badges Show badges and allergens.
 * @var bool                            $ordering    "Add to order" available.
 * @var string                          $order_action admin-post.php URL.
 * @var string                          $order_label  Button label.
 * @var string                          $currency     Currency suffix.
 * @var string                          $empty_text   What the owner is told.
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$cafecore_columns = max( 1, min( 4, (int) $columns ) );
?>
<div class="cafecore cafecore-widget cafecore-widget--menu cafecore-widget-menu cafecore-widget-menu--<?php echo esc_attr( (string) $layout ); ?>"
	style="--cp-widget-columns: <?php echo esc_attr( (string) $cafecore_columns ); ?>;">

	<?php
	\CafePresso\CafeCore\Helpers\View::output( 'elementor/partials/heading.php', array( 'heading' => $heading ) );
	?>

	<?php if ( ! $items ) : ?>
		<?php
		// With no items the widget prints nothing for a guest and an explanation for
		// the owner; the base class decides which.
		if ( isset( $widget ) && is_object( $widget ) && method_exists( $widget, 'render_empty' ) ) {
			$widget->render_empty( (string) $empty_text );
		}
		?>
	<?php else : ?>
		<ul class="cafecore-widget-menu__items" role="list">
			<?php foreach ( $items as $cafecore_item ) : ?>
				<li class="cafecore-widget-menu__item<?php echo empty( $cafecore_item['available'] ) ? ' is-unavailable' : ''; ?>">
					<?php if ( $show_image && ! empty( $cafecore_item['image']['url'] ) ) : ?>
						<img class="cafecore-widget-menu__image"
							src="<?php echo esc_url( (string) $cafecore_item['image']['url'] ); ?>"
							alt="<?php echo esc_attr( (string) $cafecore_item['image']['alt'] ); ?>"
							loading="lazy" decoding="async" width="480" height="360">
					<?php endif; ?>

					<div class="cafecore-widget-menu__body">
						<div class="cafecore-widget-menu__heading">
							<h3 class="cafecore-widget-menu__name"><?php echo esc_html( (string) $cafecore_item['name'] ); ?></h3>

							<?php if ( $show_badges && '' !== (string) $cafecore_item['badge'] ) : ?>
								<span class="cafecore-pill cafecore-pill--badge"><?php echo esc_html( (string) $cafecore_item['badge'] ); ?></span>
							<?php endif; ?>

							<?php if ( $show_price ) : ?>
								<p class="cafecore-widget-menu__price">
									<?php if ( ! empty( $cafecore_item['on_sale'] ) && '' !== (string) $cafecore_item['regular_label'] ) : ?>
										<del><?php echo esc_html( (string) $cafecore_item['regular_label'] ); ?></del>
									<?php endif; ?>
									<span><?php echo esc_html( (string) $cafecore_item['price_label'] ); ?></span>
									<?php if ( '' !== (string) $currency ) : ?>
										<span class="cafecore-widget-menu__currency"><?php echo esc_html( (string) $currency ); ?></span>
									<?php endif; ?>
								</p>
							<?php endif; ?>
						</div>

						<?php if ( $show_excerpt && '' !== (string) $cafecore_item['excerpt'] ) : ?>
							<p class="cafecore-widget-menu__excerpt"><?php echo esc_html( (string) $cafecore_item['excerpt'] ); ?></p>
						<?php endif; ?>

						<?php if ( $show_badges && ! empty( $cafecore_item['allergens'] ) ) : ?>
							<p class="cafecore-widget-menu__allergens">
								<span class="cafecore-label"><?php esc_html_e( 'Allergens', 'cafepresso' ); ?></span>
								<?php echo esc_html( implode( ' · ', (array) $cafecore_item['allergens'] ) ); ?>
							</p>
						<?php endif; ?>

						<?php if ( empty( $cafecore_item['available'] ) ) : ?>
							<p class="cafecore-widget-menu__unavailable"><?php esc_html_e( 'Currently unavailable', 'cafepresso' ); ?></p>
						<?php endif; ?>

						<?php if ( $ordering && ! empty( $cafecore_item['available'] ) ) : ?>
							<?php
							// A real form, like the menu page: with JavaScript blocked the
							// guest still orders by posting the item id.
							$cafecore_groups = isset( $cafecore_item['groups'] ) ? (array) $cafecore_item['groups'] : array();
							?>
							<form class="cafecore-widget-menu__order" method="post" action="<?php echo esc_url( (string) $order_action ); ?>">
								<?php wp_nonce_field( 'cafecore_place_order' ); ?>
								<input type="hidden" name="action" value="cafecore_add_to_order">
								<input type="hidden" name="cafecore_add_product" value="<?php echo esc_attr( (string) $cafecore_item['id'] ); ?>">
								<input type="hidden" name="cafecore_quantity" value="1">

								<?php foreach ( $cafecore_groups as $cafecore_group ) : ?>
									<?php if ( empty( $cafecore_group['options'] ) ) : ?>
										<?php continue; ?>
									<?php endif; ?>
									<label class="cafecore-field cafecore-widget-menu__option">
										<span><?php echo esc_html( (string) $cafecore_group['title'] ); ?></span>
										<select name="cafecore_options[]" <?php echo ! empty( $cafecore_group['required'] ) ? 'required' : ''; ?>>
											<?php if ( empty( $cafecore_group['required'] ) ) : ?>
												<option value=""><?php esc_html_e( 'No choice', 'cafepresso' ); ?></option>
											<?php endif; ?>
											<?php foreach ( (array) $cafecore_group['options'] as $cafecore_option ) : ?>
												<option value="<?php echo esc_attr( (string) $cafecore_option['id'] ); ?>" <?php selected( ! empty( $cafecore_option['default'] ), true ); ?>>
													<?php echo esc_html( (string) $cafecore_option['label'] ); ?>
												</option>
											<?php endforeach; ?>
										</select>
									</label>
								<?php endforeach; ?>

								<button type="submit" class="cafecore-button cafecore-button--small">
									<?php echo esc_html( (string) $order_label ); ?>
								</button>
							</form>
						<?php endif; ?>
					</div>
				</li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>
</div>
