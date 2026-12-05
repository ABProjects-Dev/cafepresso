<?php
/**
 * Order tracking page.
 *
 * A form, and — when a real order was found — a four-step timeline. The lookup
 * needs the order number *and* the phone on the receipt, so the page never shows
 * one guest another guest's order.
 *
 * @package CafePress\CafeCore
 *
 * @var string                             $heading Optional heading.
 * @var string                             $action  Form action (this page).
 * @var string                             $order   Typed order number.
 * @var string                             $phone   Typed phone.
 * @var array<string,mixed>|null           $found   Normalised order, null when not found.
 * @var string                             $error   '', fields, notfound, unavailable.
 * @var array<int,array<string,string>>    $steps   Timeline steps.
 * @var bool                               $shop    Whether WooCommerce is active.
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$cafecore_messages = array(
	'fields'      => __( 'Please enter both the order number and the phone you used.', 'cafe-core' ),
	'notfound'    => __( 'We could not find an order with those details. Check the number on your receipt, or call us.', 'cafe-core' ),
	'unavailable' => __( 'Order tracking is not available on this site right now.', 'cafe-core' ),
);
?>
<section class="cafecore cafecore-tracking">
	<?php if ( '' !== (string) $heading ) : ?>
		<h2 class="cafecore-tracking__title"><?php echo esc_html( (string) $heading ); ?></h2>
	<?php endif; ?>

	<?php if ( '' !== (string) $error && isset( $cafecore_messages[ $error ] ) ) : ?>
		<div class="cafecore-alert cafecore-alert--error" role="alert">
			<?php echo esc_html( (string) $cafecore_messages[ $error ] ); ?>
		</div>
	<?php endif; ?>

	<form class="cafecore-form cafecore-tracking__form" method="get" action="<?php echo esc_url( (string) $action ); ?>">
		<p class="cafecore-field">
			<label for="cafecore-order"><?php esc_html_e( 'Order number', 'cafe-core' ); ?></label>
			<input type="text" id="cafecore-order" name="<?php echo esc_attr( \CafePress\CafeCore\Frontend\Tracking::ARG_ORDER ); ?>"
				inputmode="numeric" dir="ltr" class="dir-ltr" autocomplete="off" value="<?php echo esc_attr( (string) $order ); ?>" />
		</p>

		<p class="cafecore-field">
			<label for="cafecore-phone"><?php esc_html_e( 'Phone number you ordered with', 'cafe-core' ); ?></label>
			<input type="tel" id="cafecore-phone" name="<?php echo esc_attr( \CafePress\CafeCore\Frontend\Tracking::ARG_PHONE ); ?>"
				dir="ltr" inputmode="tel" autocomplete="tel" value="<?php echo esc_attr( (string) $phone ); ?>" />
		</p>

		<p class="cafecore-form__actions">
			<button type="submit" class="cafecore-button"><?php esc_html_e( 'Track order', 'cafe-core' ); ?></button>
		</p>
	</form>

	<?php if ( is_array( $found ) ) : ?>
		<div class="cafecore-tracking__result">
			<h3 class="cafecore-tracking__result-title">
				<?php
				printf(
					/* translators: 1: order number, 2: status label. */
					esc_html__( 'Order #%1$s — %2$s', 'cafe-core' ),
					esc_html( (string) $found['id'] ),
					esc_html( (string) $found['label'] )
				);
				?>
			</h3>

			<ol class="cafecore-timeline" role="list">
				<?php foreach ( $steps as $cafecore_step ) : ?>
					<li class="cafecore-timeline__step is-<?php echo esc_attr( (string) $cafecore_step['state'] ); ?>">
						<span class="cafecore-timeline__dot" aria-hidden="true"></span>
						<span class="cafecore-timeline__label"><?php echo esc_html( (string) $cafecore_step['label'] ); ?></span>
					</li>
				<?php endforeach; ?>
			</ol>

			<?php if ( 'cancelled' === (string) $found['status_slug'] ) : ?>
				<p class="cafecore-tracking__note"><?php esc_html_e( 'This order was cancelled. If that is a surprise, call us and we will sort it out.', 'cafe-core' ); ?></p>
			<?php endif; ?>

			<table class="cafecore-tracking__items">
				<caption class="screen-reader-text"><?php esc_html_e( 'Items in this order', 'cafe-core' ); ?></caption>
				<tbody>
					<?php foreach ( (array) $found['items'] as $cafecore_item ) : ?>
						<tr>
							<th scope="row"><?php echo esc_html( (string) $cafecore_item['name'] ); ?></th>
							<td class="cafecore-tracking__qty">×&nbsp;<?php echo esc_html( (string) $cafecore_item['quantity'] ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>

			<p class="cafecore-tracking__meta">
				<?php if ( '' !== (string) $found['created_label'] ) : ?>
					<span><?php echo esc_html( (string) $found['created_label'] ); ?></span>
				<?php endif; ?>
				<?php if ( '' !== (string) $found['destination'] ) : ?>
					<span><?php echo esc_html( (string) $found['destination'] ); ?></span>
				<?php endif; ?>
			</p>
		</div>
	<?php endif; ?>
</section>
