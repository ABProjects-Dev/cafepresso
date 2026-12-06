<?php
/**
 * Checkout screen.
 *
 * A single-column, mobile-first form: what you ordered, where you want it, who
 * you are. The submit button is a link into WooCommerce's own checkout, so payment,
 * coupons, taxes and receipts stay WooCommerce's job — this screen only decides
 * *what* is being bought, never *how* it is paid for.
 *
 * @package CafePresso\CafeCore
 *
 * @var array<int,array<string,mixed>> $lines       Priced lines.
 * @var array<int,array<string,mixed>> $rows        Invoice rows.
 * @var array<string,mixed>            $totals      Cart totals.
 * @var array<int,array<string,mixed>> $totals_rows Label/value rows.
 * @var string                         $service     Current service type.
 * @var array<string,string>           $services    All service labels.
 * @var string[]                       $enabled     Enabled service types.
 * @var array<string,string>           $fields      Field labels.
 * @var bool                           $ready       Whether checkout may proceed.
 * @var string                         $message     Why not, when !$ready.
 * @var bool                           $woocommerce WooCommerce present.
 * @var string                         $currency    Currency code or ''.
 * @var string                         $order_action admin-post.php URL.
 * @var string                         $payment_url WooCommerce checkout URL, '' without a shop.
 * @var string                         $nonce_action The order nonce action.
 * @var string                         $menu_url    Menu page URL.
 * @var string                         $cart_url    WooCommerce cart URL.
 * @var string                         $thank_you   Thank-you note setting.
 * @var string                         $error       Error message from a redirect.
 * @var string                         $table       Table the guest scanned, '' when there is none.
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$cafecore_empty = empty( $lines );
?>
<div class="cafecore cafecore-checkout" data-cafecore-checkout>

	<?php if ( '' !== $error ) : ?>
		<div class="cafecore-notice cafecore-notice--error" role="alert"><?php echo esc_html( $error ); ?></div>
	<?php endif; ?>

	<?php if ( $cafecore_empty ) : ?>
		<div class="cafecore-checkout__empty">
			<h2><?php esc_html_e( 'Your order is empty', 'cafepresso' ); ?></h2>
			<p><?php esc_html_e( 'Add something from the menu and it will appear here.', 'cafepresso' ); ?></p>
			<?php if ( '' !== $menu_url ) : ?>
				<a class="cafecore-button" href="<?php echo esc_url( $menu_url ); ?>"><?php esc_html_e( 'Open the menu', 'cafepresso' ); ?></a>
			<?php endif; ?>
		</div>
	<?php else : ?>

		<div class="cafecore-checkout__grid">

			<section class="cafecore-card cafecore-checkout__lines" aria-labelledby="cafecore-checkout-lines-title">
				<h2 id="cafecore-checkout-lines-title"><?php esc_html_e( 'Your order', 'cafepresso' ); ?></h2>

				<ul class="cafecore-checkout__list" role="list">
					<?php foreach ( $rows as $cafecore_index => $cafecore_row ) : ?>
						<?php $cafecore_line = isset( $lines[ $cafecore_index ] ) ? $lines[ $cafecore_index ] : array(); ?>
						<li class="cafecore-checkout__line<?php echo empty( $cafecore_line['ok'] ) ? ' is-unavailable' : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- literal class name. ?>">
							<div class="cafecore-checkout__line-main">
								<span class="cafecore-checkout__qty"><?php echo esc_html( (string) $cafecore_row['quantity'] ); ?>&times;</span>
								<span class="cafecore-checkout__name"><?php echo esc_html( $cafecore_row['name'] ); ?></span>
								<?php if ( '' !== $cafecore_row['options'] ) : ?>
									<span class="cafecore-checkout__options"><?php echo esc_html( $cafecore_row['options'] ); ?></span>
								<?php endif; ?>
							</div>
							<span class="cafecore-checkout__line-total">
								<?php echo esc_html( \CafePresso\CafeCore\Products\PriceResolver::format( (float) $cafecore_row['total'] ) ); ?>
							</span>
							<?php if ( empty( $cafecore_line['ok'] ) && '' !== (string) $cafecore_line['message'] ) : ?>
								<p class="cafecore-checkout__line-error"><?php echo esc_html( (string) $cafecore_line['message'] ); ?></p>
							<?php endif; ?>
						<?php
							/*
							 * A guest who added the wrong thing must be able to put it
							 * right without starting again, and an item that went out
							 * of stock must be removable or the whole order is stuck.
							 * Plain forms, so it works with the script blocked.
							 */
						$cafecore_signature = isset( $cafecore_line['signature'] ) && '' !== (string) $cafecore_line['signature']
							? (string) $cafecore_line['signature']
							: ( isset( $cafecore_line['stored_signature'] ) ? (string) $cafecore_line['stored_signature'] : '' );
						$cafecore_line_id = 'cafecore-line-qty-' . (int) $cafecore_index;
						?>
						<?php if ( '' !== $cafecore_signature ) : ?>
							<form class="cafecore-checkout__line-form" method="post" action="<?php echo esc_url( $order_action ); ?>">
								<?php wp_nonce_field( $nonce_action ); ?>
								<input type="hidden" name="action" value="<?php echo esc_attr( \CafePresso\CafeCore\Orders\CartEndpoint::ACTION_UPDATE ); ?>">
								<input type="hidden" name="cafecore_line" value="<?php echo esc_attr( $cafecore_signature ); ?>">
								<?php if ( ! empty( $cafecore_line['ok'] ) ) : ?>
									<label class="cafecore-sr-only" for="<?php echo esc_attr( $cafecore_line_id ); ?>">
										<?php
											printf(
												/* translators: %s: item name. */
												esc_html__( 'Quantity for %s', 'cafepresso' ),
												esc_html( $cafecore_row['name'] )
											);
										?>
									</label>
									<input
										class="cafecore-field__input cafecore-checkout__line-qty"
										type="number"
										id="<?php echo esc_attr( $cafecore_line_id ); ?>"
										name="cafecore_quantity"
										min="1"
										max="99"
										inputmode="numeric"
										value="<?php echo esc_attr( (string) (int) $cafecore_row['quantity'] ); ?>"
									>
									<button type="submit" class="cafecore-button cafecore-button--ghost cafecore-checkout__line-button"><?php esc_html_e( 'Update', 'cafepresso' ); ?></button>
								<?php endif; ?>
								<button type="submit" class="cafecore-button cafecore-button--ghost cafecore-checkout__line-button" name="cafecore_remove" value="1">
									<?php esc_html_e( 'Remove', 'cafepresso' ); ?>
									<span class="cafecore-sr-only">
										<?php
											printf(
												/* translators: %s: item name. */
												esc_html__( '%s from the order', 'cafepresso' ),
												esc_html( $cafecore_row['name'] )
											);
										?>
									</span>
								</button>
							</form>
						<?php endif; ?>
						</li>
					<?php endforeach; ?>
				</ul>

				<table class="cafecore-checkout__totals">
					<caption class="cafecore-sr-only"><?php esc_html_e( 'Order totals', 'cafepresso' ); ?></caption>
					<tbody>
						<?php foreach ( $totals_rows as $cafecore_total ) : ?>
							<tr class="<?php echo ! empty( $cafecore_total['strong'] ) ? 'is-total' : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- literal class name. ?>">
								<th scope="row"><?php echo esc_html( (string) $cafecore_total['label'] ); ?></th>
								<td>
									<?php echo esc_html( (string) $cafecore_total['value'] ); ?>
									<?php if ( '' !== $currency ) : ?>
										<span class="cafecore-checkout__currency"><?php echo esc_html( $currency ); ?></span>
									<?php endif; ?>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</section>

			<section class="cafecore-card cafecore-checkout__details">
				<h2><?php esc_html_e( 'Where should we serve it?', 'cafepresso' ); ?></h2>

				<form method="post" action="<?php echo esc_url( $order_action ); ?>" class="cafecore-checkout__form">
					<?php wp_nonce_field( $nonce_action ); ?>
					<input type="hidden" name="action" value="<?php echo esc_attr( \CafePresso\CafeCore\Orders\PlaceOrder::ACTION ); ?>">

					<?php
					/*
					 * When checkout cannot proceed the fields are still shown (so the
					 * guest can see what would be asked) but the whole group is
					 * disabled and explained: a form that silently refuses to submit
					 * is worse than one that says why, and a disabled fieldset keeps
					 * the fields out of the tab order and out of the submission.
					 */
					$cafecore_details_disabled = ! $ready;
					?>
					<fieldset class="cafecore-checkout__fields"<?php echo $cafecore_details_disabled ? ' disabled' : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- literal attribute. ?>>

					<fieldset class="cafecore-checkout__services">
						<legend><?php esc_html_e( 'Service', 'cafepresso' ); ?></legend>
						<?php foreach ( $services as $cafecore_type => $cafecore_label ) : ?>
							<?php if ( ! in_array( $cafecore_type, $enabled, true ) ) : ?>
								<?php continue; ?>
							<?php endif; ?>
							<label class="cafecore-checkout__service">
								<input type="radio"
									name="cafecore_service"
									value="<?php echo esc_attr( $cafecore_type ); ?>"
									<?php checked( $service, $cafecore_type ); ?>>
								<span><?php echo esc_html( $cafecore_label ); ?></span>
							</label>
						<?php endforeach; ?>
					</fieldset>

					<div class="cafecore-field">
						<label for="cafecore_name"><?php echo esc_html( $fields['name'] ); ?></label>
						<input type="text" id="cafecore_name" name="billing_first_name" required autocomplete="name" maxlength="80">
					</div>

					<div class="cafecore-field">
						<label for="cafecore_phone"><?php echo esc_html( $fields['phone'] ); ?></label>
						<input type="tel" id="cafecore_phone" name="billing_phone" required autocomplete="tel" inputmode="tel">
					</div>

					<div class="cafecore-field">
						<label for="cafecore_email"><?php echo esc_html( $fields['email'] ); ?></label>
						<input type="email" id="cafecore_email" name="billing_email" autocomplete="email">
					</div>

					<div class="cafecore-field">
						<label for="cafecore_table"><?php echo esc_html( $fields['table'] ); ?></label>
						<input type="text" id="cafecore_table" name="cafecore_table" maxlength="20" inputmode="numeric" value="<?php echo esc_attr( isset( $table ) ? (string) $table : '' ); ?>">
					</div>

					<div class="cafecore-field">
						<label for="cafecore_address"><?php echo esc_html( $fields['address'] ); ?></label>
						<textarea id="cafecore_address" name="cafecore_address" rows="2" maxlength="240" autocomplete="street-address"></textarea>
					</div>

					<div class="cafecore-field">
						<label for="cafecore_note"><?php echo esc_html( $fields['note'] ); ?></label>
						<textarea id="cafecore_note" name="order_comments" rows="2" maxlength="500"></textarea>
					</div>

					</fieldset>

					<?php if ( $ready ) : ?>
						<button type="submit" class="cafecore-button cafecore-checkout__submit">
							<?php esc_html_e( 'Place the order', 'cafepresso' ); ?>
						</button>
					<?php else : ?>
						<p class="cafecore-notice" role="status">
							<?php echo esc_html( '' !== $message ? $message : __( 'Checkout is not available right now.', 'cafepresso' ) ); ?>
						</p>
					<?php endif; ?>
				</form>

				<?php if ( $ready && '' !== $payment_url ) : ?>
					<p class="cafecore-checkout__alternate">
						<?php
						printf(
							/* translators: %s: link to the shop checkout. */
							esc_html__( 'Prefer the shop checkout? %s', 'cafepresso' ),
							'<a href="' . esc_url( $payment_url ) . '">' . esc_html__( 'Continue there', 'cafepresso' ) . '</a>'
						);
						?>
					</p>
				<?php endif; ?>

				<?php if ( '' !== $thank_you ) : ?>
					<p class="cafecore-checkout__note"><?php echo esc_html( $thank_you ); ?></p>
				<?php endif; ?>
			</section>
		</div>
	<?php endif; ?>
</div>
