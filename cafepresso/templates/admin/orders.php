<?php
/**
 * Orders screen.
 *
 * @package CafePresso\CafeCore
 *
 * @var array<int,array<string,mixed>> $orders        Orders on this page.
 * @var int                            $page          Current page.
 * @var int                            $pages         Total pages.
 * @var int                            $total         Matching orders.
 * @var int                            $from          First row number.
 * @var int                            $to            Last row number.
 * @var string                         $status        Active status filter.
 * @var array<string,string>           $filters       Status filters.
 * @var bool                           $woocommerce   WooCommerce present.
 * @var string                         $action_url    admin-post.php URL.
 * @var string                         $nonce_status  Status nonce action.
 * @var string                         $nonce_invoice Invoice nonce action.
 * @var array<string,string>           $service_labels Service labels.
 * @var bool                           $saved         Success flag.
 * @var string                         $error         Error message.
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$cafecore_base = admin_url( 'admin.php?page=cafecore-orders' );
?>
<div class="wrap cafecore-admin cafecore-orders">
	<h1 class="wp-heading-inline"><?php esc_html_e( 'Orders', 'cafepresso' ); ?></h1>
	<?php if ( $woocommerce ) : ?>
		<a href="<?php echo esc_url( admin_url( 'edit.php?post_type=shop_order' ) ); ?>" class="page-title-action"><?php esc_html_e( 'All shop orders', 'cafepresso' ); ?></a>
	<?php endif; ?>
	<hr class="wp-header-end" />

	<?php if ( $saved ) : ?>
		<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Order updated.', 'cafepresso' ); ?></p></div>
	<?php endif; ?>

	<?php if ( '' !== $error ) : ?>
		<div class="notice notice-error"><p><?php echo esc_html( $error ); ?></p></div>
	<?php endif; ?>

	<?php if ( ! $woocommerce ) : ?>
		<div class="notice notice-warning"><p>
			<?php esc_html_e( 'WooCommerce is not active. Guests can browse the menu and send their order on WhatsApp, but online orders are not being taken.', 'cafepresso' ); ?>
		</p>
		<p>
			<a class="button" href="<?php echo esc_url( admin_url( 'plugin-install.php?s=woocommerce&tab=search&type=term' ) ); ?>"><?php esc_html_e( 'Install WooCommerce', 'cafepresso' ); ?></a>
		</p></div>
	<?php else : ?>

		<ul class="subsubsub">
			<?php foreach ( $filters as $cafecore_slug => $cafecore_label ) : ?>
				<li>
					<a href="<?php echo esc_url( '' === $cafecore_slug ? $cafecore_base : add_query_arg( 'status', $cafecore_slug, $cafecore_base ) ); ?>"
						class="<?php echo $status === $cafecore_slug ? 'current' : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- literal class name. ?>">
						<?php echo esc_html( $cafecore_label ); ?>
					</a>
					<?php if ( $cafecore_slug !== array_key_last( $filters ) ) : ?>
						|
					<?php endif; ?>
				</li>
			<?php endforeach; ?>
		</ul>

		<p class="cafecore-orders__count">
			<?php
			printf(
				/* translators: 1: first row, 2: last row, 3: total orders. */
				esc_html__( 'Showing %1$d–%2$d of %3$d orders.', 'cafepresso' ),
				(int) $from,
				(int) $to,
				(int) $total
			);
			?>
		</p>

		<?php if ( ! $orders ) : ?>
			<p class="cafecore-notice"><?php esc_html_e( 'Nothing waiting. Every order is done.', 'cafepresso' ); ?></p>
		<?php else : ?>
			<table class="wp-list-table widefat fixed striped cafecore-orders__table">
				<caption class="cafecore-sr-only"><?php esc_html_e( 'Orders waiting in the cafe', 'cafepresso' ); ?></caption>
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Order', 'cafepresso' ); ?></th>
						<th scope="col"><?php esc_html_e( 'When', 'cafepresso' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Guest', 'cafepresso' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Items', 'cafepresso' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Total', 'cafepresso' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Status', 'cafepresso' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Actions', 'cafepresso' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $orders as $cafecore_order ) : ?>
						<tr>
							<td>
								<strong>#<?php echo esc_html( (string) $cafecore_order['id'] ); ?></strong>
								<?php if ( '' !== (string) $cafecore_order['service'] ) : ?>
									<br><span class="description">
										<?php echo esc_html( isset( $service_labels[ (string) $cafecore_order['service'] ] ) ? $service_labels[ (string) $cafecore_order['service'] ] : (string) $cafecore_order['service'] ); ?>
										<?php if ( '' !== (string) $cafecore_order['destination'] ) : ?>
											— <?php echo esc_html( (string) $cafecore_order['destination'] ); ?>
										<?php endif; ?>
									</span>
								<?php endif; ?>
							</td>
							<td><?php echo esc_html( (string) $cafecore_order['created_label'] ); ?></td>
							<td>
								<?php echo esc_html( (string) $cafecore_order['customer'] ); ?>
								<?php if ( '' !== (string) $cafecore_order['phone'] ) : ?>
									<br><a href="tel:<?php echo esc_attr( (string) $cafecore_order['phone'] ); ?>"><?php echo esc_html( (string) $cafecore_order['phone'] ); ?></a>
								<?php endif; ?>
							</td>
							<td>
								<ul class="cafecore-orders__items" role="list">
									<?php foreach ( (array) $cafecore_order['items'] as $cafecore_item ) : ?>
										<li>
											<?php echo esc_html( (string) $cafecore_item['quantity'] ); ?>&times;
											<?php echo esc_html( (string) $cafecore_item['name'] ); ?>
											<?php if ( '' !== (string) $cafecore_item['options'] ) : ?>
												<span class="description">(<?php echo esc_html( (string) $cafecore_item['options'] ); ?>)</span>
											<?php endif; ?>
										</li>
									<?php endforeach; ?>
								</ul>
								<?php if ( '' !== (string) $cafecore_order['note'] ) : ?>
									<p class="cafecore-orders__note">
										<span class="cafecore-label"><?php esc_html_e( 'Note', 'cafepresso' ); ?></span>
										<?php echo esc_html( (string) $cafecore_order['note'] ); ?>
									</p>
								<?php endif; ?>
							</td>
							<td><?php echo esc_html( \CafePresso\CafeCore\Products\PriceResolver::format( (float) $cafecore_order['total'] ) ); ?></td>
							<td>
								<span class="cafecore-pill cafecore-pill--<?php echo esc_attr( (string) $cafecore_order['status_slug'] ); ?>">
									<?php echo esc_html( (string) $cafecore_order['label'] ); ?>
								</span>
							</td>
							<td class="cafecore-orders__actions">
								<?php foreach ( (array) $cafecore_order['next'] as $cafecore_target => $cafecore_next ) : ?>
									<form method="post" action="<?php echo esc_url( $action_url ); ?>" class="cafecore-orders__action">
										<?php wp_nonce_field( $nonce_status ); ?>
										<input type="hidden" name="action" value="cafecore_order_status">
										<input type="hidden" name="order_id" value="<?php echo esc_attr( (string) $cafecore_order['id'] ); ?>">
										<input type="hidden" name="to_status" value="<?php echo esc_attr( (string) $cafecore_target ); ?>">
										<button type="submit" class="button button-small"><?php echo esc_html( (string) $cafecore_next ); ?></button>
									</form>
								<?php endforeach; ?>

								<form method="post" action="<?php echo esc_url( $action_url ); ?>" target="_blank" class="cafecore-orders__action">
									<?php wp_nonce_field( $nonce_invoice ); ?>
									<input type="hidden" name="action" value="cafecore_order_invoice">
									<input type="hidden" name="order_id" value="<?php echo esc_attr( (string) $cafecore_order['id'] ); ?>">
									<button type="submit" class="button button-small"><?php esc_html_e( 'Invoice', 'cafepresso' ); ?></button>
								</form>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>

			<?php if ( $pages > 1 ) : ?>
				<nav class="tablenav" aria-label="<?php esc_attr_e( 'Orders pages', 'cafepresso' ); ?>">
					<div class="tablenav-pages">
						<?php
						$cafecore_links = paginate_links(
							array(
								'base'      => add_query_arg( 'paged', '%#%', '' === $status ? $cafecore_base : add_query_arg( 'status', $status, $cafecore_base ) ),
								'format'    => '',
								'current'   => $page,
								'total'     => $pages,
								'type'      => 'plain',
								'prev_text' => __( '‹ Previous', 'cafepresso' ),
								'next_text' => __( 'Next ›', 'cafepresso' ),
							)
						);

						echo wp_kses_post( (string) $cafecore_links );
						?>
					</div>
				</nav>
			<?php endif; ?>
		<?php endif; ?>
	<?php endif; ?>
</div>
