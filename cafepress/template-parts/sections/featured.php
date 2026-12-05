<?php
/**
 * Front page: three featured items.
 *
 * A card per item with the photo, name, one-line description and price. Links to
 * the menu page rather than to a product page: on a cafe site the menu is the
 * destination, and a single item page is a dead end for someone deciding what to
 * drink.
 *
 * @package CafePress\Theme
 *
 * @var array<int,array<string,mixed>> $items Featured items.
 * @var string                         $menu_url Menu page URL, '' for none.
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$items = isset( $items ) && is_array( $items ) ? $items : array();

if ( ! $items ) {
	return;
}
?>
<section class="cp-section cp-featured" aria-labelledby="cp-featured-title">
	<div class="cp-container">
		<div class="cp-section__head">
			<h2 class="cp-section__title" id="cp-featured-title"><?php esc_html_e( 'What people order', 'cafepress' ); ?></h2>
			<?php if ( '' !== (string) ( $menu_url ?? '' ) ) : ?>
				<a class="cp-section__link" href="<?php echo esc_url( (string) $menu_url ); ?>">
					<?php esc_html_e( 'Full menu', 'cafepress' ); ?>
				</a>
			<?php endif; ?>
		</div>

		<ul class="cp-card-grid" role="list">
			<?php foreach ( $items as $cafepress_item ) : ?>
				<?php
				$cafepress_image = isset( $cafepress_item['image'] ) ? (array) $cafepress_item['image'] : array();
				$cafepress_badge = (string) ( $cafepress_item['badge'] ?? '' );
				?>
				<li class="cp-card cp-card--item<?php echo empty( $cafepress_item['available'] ) ? ' is-unavailable' : ''; ?>">
					<?php if ( ! empty( $cafepress_image['url'] ) ) : ?>
						<div class="cp-card__media">
							<img src="<?php echo esc_url( (string) $cafepress_image['url'] ); ?>"
								alt="<?php echo esc_attr( (string) ( $cafepress_image['alt'] ?? '' ) ); ?>"
								<?php echo ! empty( $cafepress_image['width'] ) ? 'width="' . esc_attr( (string) $cafepress_image['width'] ) . '"' : ''; ?>
								<?php echo ! empty( $cafepress_image['height'] ) ? 'height="' . esc_attr( (string) $cafepress_image['height'] ) . '"' : ''; ?>
								loading="lazy" decoding="async">
						</div>
					<?php endif; ?>

					<div class="cp-card__body">
						<?php if ( '' !== $cafepress_badge ) : ?>
							<span class="cp-badge"><?php echo esc_html( $cafepress_badge ); ?></span>
						<?php endif; ?>

						<h3 class="cp-card__title"><?php echo esc_html( (string) ( $cafepress_item['name'] ?? '' ) ); ?></h3>

						<?php if ( '' !== (string) ( $cafepress_item['excerpt'] ?? '' ) ) : ?>
							<p class="cp-card__excerpt"><?php echo esc_html( (string) $cafepress_item['excerpt'] ); ?></p>
						<?php endif; ?>

						<p class="cp-card__price">
							<?php if ( ! empty( $cafepress_item['on_sale'] ) && '' !== (string) ( $cafepress_item['regular_label'] ?? '' ) ) : ?>
								<s><?php echo esc_html( (string) $cafepress_item['regular_label'] ); ?></s>
							<?php endif; ?>
							<span dir="ltr"><?php echo esc_html( (string) ( $cafepress_item['price_label'] ?? '' ) ); ?></span>
						</p>
					</div>
				</li>
			<?php endforeach; ?>
		</ul>
	</div>
</section>
