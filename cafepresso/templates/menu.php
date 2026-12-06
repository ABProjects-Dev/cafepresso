<?php
/**
 * Public menu template.
 *
 * Server-rendered on purpose (docs/architecture.md §11.1): every item, price and
 * category is in the HTML before any script runs. JavaScript only filters and
 * paginates what is already here, so a guest without it still gets the whole menu
 * *and* a working `<details>` per item for option details.
 *
 * Variables come from Frontend\Menu::render() via Helpers\View.
 *
 * @package CafePresso\CafeCore
 *
 * @var array<int,array<string,mixed>> $categories       Categories.
 * @var string                         $active_category  Selected category slug.
 * @var array<int,array<string,mixed>> $items            Items.
 * @var string                         $layout           grid|list.
 * @var bool                           $search_enabled   Show the search field.
 * @var string                         $search_value     Current search.
 * @var string                         $sort             Active sort key.
 * @var array<string,string>           $sort_choices     Sort labels.
 * @var int                            $per_page         Items per page.
 * @var bool                           $show_category_bar Show the category bar.
 * @var string                         $base_url         Menu page URL.
 * @var string                         $currency         Currency code or ''.
 * @var bool                           $ordering         Ordering available.
 * @var string                         $order_action     admin-post.php URL, '' when ordering is off.
 * @var int                            $cart_count       Items currently in the order.
 * @var string                         $checkout_url     Checkout URL, carrying the scanned table when there is one.
 * @var string                         $empty_message    Empty state text.
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$cafecore_has_items = ! empty( $items );
$order_action       = isset( $order_action ) ? (string) $order_action : '';
$cart_count         = isset( $cart_count ) ? (int) $cart_count : 0;
?>
<div class="cafecore cafecore-menu"
	data-cafecore-menu
	data-layout="<?php echo esc_attr( $layout ); ?>"
	data-per-page="<?php echo esc_attr( (string) $per_page ); ?>"
	data-category="<?php echo esc_attr( $active_category ); ?>"
	data-sort="<?php echo esc_attr( $sort ); ?>"
	data-base-url="<?php echo esc_url( $base_url ); ?>"
	data-ordering="<?php echo $ordering ? '1' : '0'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- literal digit. ?>"
	data-order-action="<?php echo esc_url( $order_action ); ?>">

	<div class="cafecore-menu__toolbar">
		<?php if ( $show_category_bar && $categories ) : ?>
			<nav class="cafecore-menu__categories" aria-label="<?php esc_attr_e( 'Menu categories', 'cafepresso' ); ?>">
				<ul class="cafecore-menu__category-list" role="list">
					<li>
						<a class="cafecore-menu__category<?php echo '' === $active_category ? ' is-active' : ''; ?>"
							href="<?php echo esc_url( '' === $active_category ? $base_url : add_query_arg( 'cafecore_cat', '', $base_url ) ); ?>"
							data-category-filter=""
							<?php echo '' === $active_category ? 'aria-current="page"' : ''; ?>>
							<?php esc_html_e( 'Everything', 'cafepresso' ); ?>
						</a>
					</li>
					<?php foreach ( $categories as $cafecore_category ) : ?>
						<li>
							<a class="cafecore-menu__category<?php echo $cafecore_category['slug'] === $active_category ? ' is-active' : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- literal class name. ?>"
								href="<?php echo esc_url( add_query_arg( 'cafecore_cat', $cafecore_category['slug'], $base_url ) ); ?>"
								data-category-filter="<?php echo esc_attr( $cafecore_category['slug'] ); ?>"
								<?php echo $cafecore_category['slug'] === $active_category ? 'aria-current="page"' : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- literal attribute. ?>
								<?php echo '' !== $cafecore_category['color'] ? 'style="--cp-category: ' . esc_attr( $cafecore_category['color'] ) . '"' : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- attribute value escaped. ?>>
								<?php echo esc_html( $cafecore_category['name'] ); ?>
								<span class="cafecore-menu__count" aria-hidden="true"><?php echo esc_html( (string) $cafecore_category['count'] ); ?></span>
							</a>
						</li>
					<?php endforeach; ?>
				</ul>
			</nav>
		<?php endif; ?>

		<?php if ( $ordering ) : ?>
			<?php
			/*
			 * Always in the markup, hidden while the order is empty: the script
			 * counts what was added without a page load, and an element that is
			 * not rendered cannot be updated. `hidden` keeps an empty order from
			 * taking up a line until something is actually in it.
			 */
			?>
			<p class="cafecore-menu__cart" data-cafecore-cart-count="<?php echo esc_attr( (string) (int) $cart_count ); ?>"<?php echo $cart_count > 0 ? '' : ' hidden'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- literal attribute. ?>>
				<a class="cafecore-button" href="<?php echo esc_url( isset( $checkout_url ) && '' !== $checkout_url ? $checkout_url : \CafePresso\CafeCore\Frontend\Checkout::page_url() ); ?>">
					<?php
					printf(
						/* translators: %d: number of items. */
						esc_html__( 'Your order (%d)', 'cafepresso' ),
						(int) $cart_count
					);
					?>
				</a>
			</p>
		<?php endif; ?>

		<div class="cafecore-menu__controls">
			<?php if ( $search_enabled ) : ?>
				<div class="cafecore-field cafecore-menu__search">
					<label class="cafecore-sr-only" for="cafecore-menu-search"><?php esc_html_e( 'Search the menu', 'cafepresso' ); ?></label>
					<input type="search"
						id="cafecore-menu-search"
						name="cafecore_q"
						value="<?php echo esc_attr( $search_value ); ?>"
						placeholder="<?php esc_attr_e( 'Search…', 'cafepresso' ); ?>"
						autocomplete="off"
						data-menu-search>
				</div>
			<?php endif; ?>

			<?php if ( count( $sort_choices ) > 1 ) : ?>
				<div class="cafecore-field cafecore-menu__sort">
					<label for="cafecore-menu-sort"><?php esc_html_e( 'Sort by', 'cafepresso' ); ?></label>
					<select id="cafecore-menu-sort" data-menu-sort>
						<?php foreach ( $sort_choices as $cafecore_key => $cafecore_label ) : ?>
							<option value="<?php echo esc_attr( $cafecore_key ); ?>" <?php selected( $sort, $cafecore_key ); ?>>
								<?php echo esc_html( $cafecore_label ); ?>
							</option>
						<?php endforeach; ?>
					</select>
				</div>
			<?php endif; ?>
		</div>
	</div>

	<p class="cafecore-menu__status" data-menu-status role="status" aria-live="polite"></p>

	<?php if ( ! $cafecore_has_items ) : ?>
		<p class="cafecore-notice" data-menu-empty><?php echo esc_html( $empty_message ); ?></p>
	<?php else : ?>
		<ul class="cafecore-menu__items cafecore-menu__items--<?php echo esc_attr( $layout ); ?>" role="list" data-menu-items>
			<?php foreach ( $items as $cafecore_index => $cafecore_item ) : ?>
				<?php
				$cafecore_hidden = $cafecore_index >= $per_page ? ' hidden' : '';
				?>
				<li class="cafecore-menu__item<?php echo $cafecore_item['available'] ? '' : ' is-unavailable'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- literal class name. ?>"
					data-menu-item
					data-index="<?php echo esc_attr( (string) $cafecore_index ); ?>"
					data-id="<?php echo esc_attr( (string) $cafecore_item['id'] ); ?>"
					data-name="<?php echo esc_attr( $cafecore_item['name'] ); ?>"
					data-categories="<?php echo esc_attr( implode( ' ', $cafecore_item['category_slugs'] ) ); ?>"
					data-price="<?php echo esc_attr( (string) $cafecore_item['price'] ); ?>"
					data-search="<?php echo esc_attr( $search_text( $cafecore_item ) ); ?>"
					<?php echo $cafecore_hidden; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- literal attribute. ?>>
					<article class="cafecore-card cafecore-menu__card">
						<?php if ( ! empty( $cafecore_item['image']['url'] ) ) : ?>
							<div class="cafecore-card__media">
								<img src="<?php echo esc_url( $cafecore_item['image']['url'] ); ?>"
									alt="<?php echo esc_attr( $cafecore_item['image']['alt'] ); ?>"
									width="640" height="480" loading="lazy" decoding="async">
							</div>
						<?php endif; ?>

						<div class="cafecore-card__body">
							<div class="cafecore-card__heading">
								<h3 class="cafecore-card__title">
									<?php echo esc_html( $cafecore_item['name'] ); ?>
								</h3>
								<?php if ( '' !== $cafecore_item['badge'] ) : ?>
									<span class="cafecore-pill cafecore-pill--badge"><?php echo esc_html( $cafecore_item['badge'] ); ?></span>
								<?php endif; ?>
							</div>

							<p class="cafecore-card__price">
								<?php if ( $cafecore_item['on_sale'] && '' !== $cafecore_item['regular_label'] ) : ?>
									<del><?php echo esc_html( $cafecore_item['regular_label'] ); ?></del>
								<?php endif; ?>
								<span><?php echo esc_html( $cafecore_item['price_label'] ); ?></span>
								<?php if ( '' !== $currency ) : ?>
									<span class="cafecore-card__currency"><?php echo esc_html( $currency ); ?></span>
								<?php endif; ?>
							</p>

							<?php if ( '' !== $cafecore_item['excerpt'] ) : ?>
								<p class="cafecore-card__excerpt"><?php echo esc_html( $cafecore_item['excerpt'] ); ?></p>
							<?php endif; ?>

							<?php if ( ! $cafecore_item['available'] ) : ?>
								<p class="cafecore-card__unavailable"><?php esc_html_e( 'Currently unavailable', 'cafepresso' ); ?></p>
							<?php endif; ?>

							<?php if ( $cafecore_item['allergens'] || $cafecore_item['groups'] || '' !== $cafecore_item['ingredients'] ) : ?>
								<details class="cafecore-menu__details">
									<summary><?php esc_html_e( 'Details', 'cafepresso' ); ?></summary>

									<?php if ( $cafecore_item['allergens'] ) : ?>
										<p class="cafecore-card__allergens">
											<span class="cafecore-label"><?php esc_html_e( 'Allergens', 'cafepresso' ); ?></span>
											<?php echo esc_html( implode( ' · ', $cafecore_item['allergens'] ) ); ?>
										</p>
									<?php endif; ?>

									<?php if ( '' !== $cafecore_item['ingredients'] ) : ?>
										<div class="cafecore-card__ingredients">
											<span class="cafecore-label"><?php esc_html_e( 'Ingredients', 'cafepresso' ); ?></span>
											<?php echo wp_kses_post( $cafecore_item['ingredients'] ); ?>
										</div>
									<?php endif; ?>

									<?php foreach ( $cafecore_item['groups'] as $cafecore_group ) : ?>
										<div class="cafecore-card__group">
											<span class="cafecore-label">
												<?php echo esc_html( $cafecore_group['title'] ); ?>
												<?php echo $cafecore_group['required'] ? '<span class="cafecore-pill">' . esc_html__( 'Required', 'cafepresso' ) . '</span>' : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed markup with escaped text. ?>
											</span>
											<ul class="cafecore-card__options" role="list">
												<?php foreach ( $cafecore_group['options'] as $cafecore_option ) : ?>
													<li>
														<?php echo esc_html( $cafecore_option['label'] ); ?>
														<?php if ( '' !== $cafecore_option['delta_label'] ) : ?>
															<span class="cafecore-card__delta"><?php echo esc_html( $cafecore_option['delta_label'] ); ?></span>
														<?php endif; ?>
													</li>
												<?php endforeach; ?>
											</ul>
										</div>
									<?php endforeach; ?>
								</details>
							<?php endif; ?>

							<div class="cafecore-menu__actions">
								<button type="button"
									class="cafecore-button cafecore-button--ghost"
									data-menu-details="<?php echo esc_attr( (string) $cafecore_item['id'] ); ?>"
									aria-haspopup="dialog">
									<?php esc_html_e( 'View', 'cafepresso' ); ?>
									<span class="cafecore-sr-only"><?php echo esc_html( $cafecore_item['name'] ); ?></span>
								</button>

								<?php if ( $ordering && $cafecore_item['available'] ) : ?>
									<?php
									// A real form, not a JS-only button: with the bundle blocked, the
									// guest still orders by posting the id, options and quantity.
									$cafecore_groups = (array) $cafecore_item['groups'];
									?>
									<form class="cafecore-menu__order"
										method="post"
										action="<?php echo esc_url( $order_action ); ?>"
										data-order-form>
										<?php wp_nonce_field( 'cafecore_place_order' ); ?>
										<input type="hidden" name="action" value="cafecore_add_to_order">
										<input type="hidden" name="cafecore_add_product" value="<?php echo esc_attr( (string) $cafecore_item['id'] ); ?>">
										<input type="hidden" name="cafecore_quantity" value="1">

										<?php if ( $cafecore_groups ) : ?>
											<details class="cafecore-menu__order-options">
												<summary><?php esc_html_e( 'Choose options', 'cafepresso' ); ?></summary>
												<?php foreach ( $cafecore_groups as $cafecore_group ) : ?>
													<?php if ( empty( $cafecore_group['options'] ) ) : ?>
														<?php continue; ?>
													<?php endif; ?>
													<label class="cafecore-field cafecore-menu__order-option">
														<span><?php echo esc_html( (string) $cafecore_group['title'] ); ?></span>
														<select name="cafecore_options[]" <?php echo ! empty( $cafecore_group['required'] ) ? 'required' : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- literal attribute. ?>>
															<?php if ( empty( $cafecore_group['required'] ) ) : ?>
																<option value=""><?php esc_html_e( 'No choice', 'cafepresso' ); ?></option>
															<?php endif; ?>
															<?php foreach ( $cafecore_group['options'] as $cafecore_option ) : ?>
																<option value="<?php echo esc_attr( (string) $cafecore_option['id'] ); ?>" <?php selected( ! empty( $cafecore_option['default'] ), true ); ?>>
																	<?php
																	echo esc_html( (string) $cafecore_option['label'] );
																	if ( '' !== (string) $cafecore_option['delta_label'] ) {
																		echo ' ' . esc_html( (string) $cafecore_option['delta_label'] );
																	}
																	?>
																</option>
															<?php endforeach; ?>
														</select>
													</label>
												<?php endforeach; ?>
											</details>
										<?php endif; ?>

										<button type="submit" class="cafecore-button" data-order-add>
											<?php esc_html_e( 'Add to order', 'cafepresso' ); ?>
										</button>
									</form>
								<?php endif; ?>

															</div>
						</div>
					</article>

					<template class="cafecore-menu__template" data-menu-template="<?php echo esc_attr( (string) $cafecore_item['id'] ); ?>">
						<h2><?php echo esc_html( $cafecore_item['name'] ); ?></h2>
						<p class="cafecore-card__price">
							<span><?php echo esc_html( $cafecore_item['price_label'] ); ?></span>
						</p>
						<?php if ( '' !== $cafecore_item['excerpt'] ) : ?>
							<p><?php echo esc_html( $cafecore_item['excerpt'] ); ?></p>
						<?php endif; ?>
						<?php if ( $cafecore_item['prep_time'] > 0 ) : ?>
							<p class="cafecore-card__prep">
								<?php
								printf(
									/* translators: %d: preparation time in minutes. */
									esc_html__( 'Takes about %d minutes', 'cafepresso' ),
									(int) $cafecore_item['prep_time']
								);
								?>
							</p>
						<?php endif; ?>
						<?php if ( $cafecore_item['allergens'] ) : ?>
							<p class="cafecore-card__allergens"><?php echo esc_html( implode( ' · ', $cafecore_item['allergens'] ) ); ?></p>
						<?php endif; ?>
					</template>
				</li>
			<?php endforeach; ?>
		</ul>

		<p class="cafecore-notice" data-menu-no-results hidden><?php esc_html_e( 'No items found.', 'cafepresso' ); ?></p>

		<nav class="cafecore-menu__pagination" data-menu-pagination aria-label="<?php esc_attr_e( 'Menu pages', 'cafepresso' ); ?>" hidden></nav>
	<?php endif; ?>
</div>
