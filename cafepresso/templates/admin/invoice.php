<?php
/**
 * Printable invoice.
 *
 * A standalone document opened in a new tab: the owner presses the browser's
 * print button (or "Save as PDF") and gets a receipt. The `<pre>` copy at the
 * bottom is the exact text that goes to WhatsApp and to a thermal printer, so
 * what the kitchen sees and what the guest gets cannot drift apart.
 *
 * @package CafePresso\CafeCore
 *
 * @var array<string,mixed> $order  Invoice data from OrdersPage::invoice_data().
 * @var string              $plain  Plain-text rendering.
 * @var string              $footer Footer note.
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<meta name="robots" content="noindex, nofollow">
	<title><?php echo esc_html( sprintf( /* translators: %s: order reference. */ __( 'Invoice %s', 'cafepresso' ), (string) $order['reference'] ) ); ?></title>
	<style>
		:root { color-scheme: light; }
		body { margin: 0; padding: 24px; background: #f6f7f7; color: #1d2327; font: 14px/1.5 -apple-system, "Segoe UI", Roboto, Arial, sans-serif; }
		.cafecore-invoice { max-width: 720px; margin: 0 auto; background: #fff; padding: 32px; border: 1px solid #dcdcde; }
		.cafecore-invoice__head { display: flex; justify-content: space-between; gap: 24px; border-bottom: 2px solid #1d2327; padding-bottom: 16px; }
		.cafecore-invoice__business { font-size: 18px; font-weight: 700; }
		.cafecore-invoice__meta { text-align: right; font-size: 13px; }
		.cafecore-invoice__meta dt { font-weight: 600; }
		.cafecore-invoice table { width: 100%; border-collapse: collapse; margin: 24px 0 0; }
		.cafecore-invoice th, .cafecore-invoice td { padding: 8px 6px; border-bottom: 1px solid #e6e6e6; text-align: left; vertical-align: top; }
		.cafecore-invoice td.num, .cafecore-invoice th.num { text-align: right; white-space: nowrap; }
		.cafecore-invoice__options { display: block; color: #50575e; font-size: 12px; }
		.cafecore-invoice tfoot th { border-bottom: none; }
		.cafecore-invoice__total { font-size: 16px; }
		.cafecore-invoice__footer { margin-top: 24px; padding-top: 16px; border-top: 1px dashed #c3c4c7; font-size: 12px; color: #50575e; }
		.cafecore-invoice__plain { max-width: 720px; margin: 24px auto 0; }
		.cafecore-invoice__plain pre { background: #fff; border: 1px solid #dcdcde; padding: 16px; overflow-x: auto; font-size: 12px; }
		.cafecore-invoice__print { display: block; margin: 0 auto 24px; padding: 10px 18px; border: 1px solid #2271b1; border-radius: 4px; background: #2271b1; color: #fff; font: inherit; cursor: pointer; }
		@media print {
			body { padding: 0; background: #fff; }
			.cafecore-invoice { border: none; max-width: none; padding: 0; }
			.cafecore-invoice__print, .cafecore-invoice__plain { display: none; }
		}
	</style>
</head>
<body>
	<button type="button" class="cafecore-invoice__print" onclick="window.print()"><?php esc_html_e( 'Print', 'cafepresso' ); ?></button>

	<main class="cafecore-invoice">
		<div class="cafecore-invoice__head">
			<div>
				<p class="cafecore-invoice__business"><?php echo esc_html( '' !== (string) $order['business'] ? (string) $order['business'] : get_bloginfo( 'name' ) ); ?></p>
				<?php if ( '' !== (string) $order['address'] ) : ?>
					<p><?php echo esc_html( (string) $order['address'] ); ?></p>
				<?php endif; ?>
				<?php if ( '' !== (string) $order['phone_biz'] ) : ?>
					<p><?php echo esc_html( (string) $order['phone_biz'] ); ?></p>
				<?php endif; ?>
			</div>
			<dl class="cafecore-invoice__meta">
				<dt><?php esc_html_e( 'Order', 'cafepresso' ); ?></dt>
				<dd><?php echo esc_html( (string) $order['reference'] ); ?></dd>
				<dt><?php esc_html_e( 'Date', 'cafepresso' ); ?></dt>
				<dd><?php echo esc_html( (string) $order['created'] ); ?></dd>
				<dt><?php esc_html_e( 'Status', 'cafepresso' ); ?></dt>
				<dd><?php echo esc_html( (string) $order['status'] ); ?></dd>
			</dl>
		</div>

		<table>
			<caption class="cafecore-sr-only"><?php esc_html_e( 'Items', 'cafepresso' ); ?></caption>
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Item', 'cafepresso' ); ?></th>
					<th scope="col" class="num"><?php esc_html_e( 'Qty', 'cafepresso' ); ?></th>
					<th scope="col" class="num"><?php esc_html_e( 'Total', 'cafepresso' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( (array) $order['rows'] as $cafecore_row ) : ?>
					<tr>
						<th scope="row">
							<?php echo esc_html( (string) $cafecore_row['name'] ); ?>
							<?php if ( '' !== (string) $cafecore_row['options'] ) : ?>
								<span class="cafecore-invoice__options"><?php echo esc_html( (string) $cafecore_row['options'] ); ?></span>
							<?php endif; ?>
						</th>
						<td class="num"><?php echo esc_html( (string) $cafecore_row['quantity'] ); ?></td>
						<td class="num"><?php echo esc_html( (string) $cafecore_row['total_label'] ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
			<tfoot>
				<?php foreach ( (array) $order['totals'] as $cafecore_total ) : ?>
					<tr class="<?php echo ! empty( $cafecore_total['strong'] ) ? 'cafecore-invoice__total' : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- literal class name. ?>">
						<th scope="row" colspan="2"><?php echo esc_html( (string) $cafecore_total['label'] ); ?></th>
						<td class="num"><?php echo esc_html( (string) $cafecore_total['value'] ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tfoot>
		</table>

		<div class="cafecore-invoice__footer">
			<p>
				<?php esc_html_e( 'Where', 'cafepresso' ); ?>: <?php echo esc_html( (string) $order['destination'] ); ?>
				<?php if ( '' !== (string) $order['customer'] ) : ?>
					· <?php echo esc_html( (string) $order['customer'] ); ?>
				<?php endif; ?>
				<?php if ( '' !== (string) $order['phone'] ) : ?>
					· <?php echo esc_html( (string) $order['phone'] ); ?>
				<?php endif; ?>
			</p>
			<?php if ( '' !== (string) $order['note'] ) : ?>
				<p><?php esc_html_e( 'Note', 'cafepresso' ); ?>: <?php echo esc_html( (string) $order['note'] ); ?></p>
			<?php endif; ?>
			<?php if ( '' !== $footer ) : ?>
				<p><?php echo esc_html( $footer ); ?></p>
			<?php endif; ?>
		</div>
	</main>

	<section class="cafecore-invoice__plain">
		<h2><?php esc_html_e( 'Plain text (WhatsApp / receipt printer)', 'cafepresso' ); ?></h2>
		<pre><?php echo esc_html( $plain ); ?></pre>
	</section>
</body>
</html>
