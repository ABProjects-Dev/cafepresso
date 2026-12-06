<?php
/**
 * Dashboard template.
 *
 * @package CafePresso\CafeCore
 *
 * @var array $stats        Dashboard counters.
 * @var array $report       Environment report rows.
 * @var array $completeness Setup completeness.
 * @var array $settings     Feature flags.
 * @var array $urls         Pre-built admin URLs.
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap cafecore-admin cafecore-dashboard">
	<h1><?php echo esc_html__( 'CafePresso dashboard', 'cafepresso' ); ?></h1>

	<?php if ( empty( $settings['wizard'] ) ) : ?>
		<div class="notice notice-warning">
			<p>
				<strong><?php esc_html_e( 'Setup is not finished.', 'cafepresso' ); ?></strong>
				<?php esc_html_e( 'The wizard takes about two minutes and fills in the business details, colours and opening hours.', 'cafepresso' ); ?>
				<a href="<?php echo esc_url( (string) $urls['wizard'] ); ?>" class="button button-primary" style="margin-inline-start:8px">
					<?php esc_html_e( 'Run the setup wizard', 'cafepresso' ); ?>
				</a>
			</p>
		</div>
	<?php endif; ?>

	<div class="cafecore-grid">
		<div class="cafecore-card">
			<h2><?php esc_html_e( 'Digital menu', 'cafepresso' ); ?></h2>
			<p class="cafecore-stat"><?php echo esc_html( (string) $stats['menu_items'] ); ?></p>
			<p class="cafecore-stat__label"><?php esc_html_e( 'published products', 'cafepresso' ); ?></p>
			<p class="cafecore-stat"><?php echo esc_html( (string) $stats['categories'] ); ?></p>
			<p class="cafecore-stat__label"><?php esc_html_e( 'categories', 'cafepresso' ); ?></p>
			<p>
				<a class="button" href="<?php echo esc_url( (string) $urls['products'] ); ?>"><?php esc_html_e( 'Products', 'cafepresso' ); ?></a>
				<a class="button" href="<?php echo esc_url( (string) $urls['categories'] ); ?>"><?php esc_html_e( 'Categories', 'cafepresso' ); ?></a>
			</p>
			<?php if ( ! empty( $urls['menu_page'] ) ) : ?>
				<p><a href="<?php echo esc_url( (string) $urls['menu_page'] ); ?>" target="_blank" rel="noopener">
					<?php esc_html_e( 'View the menu page', 'cafepresso' ); ?>
				</a></p>
			<?php endif; ?>
		</div>

		<div class="cafecore-card">
			<h2><?php esc_html_e( 'Reservations', 'cafepresso' ); ?></h2>
			<?php if ( ! $stats['reservations_available'] ) : ?>
				<p class="description"><?php esc_html_e( 'Reservation storage is not installed yet. Run the setup wizard or deactivate and reactivate the plugin.', 'cafepresso' ); ?></p>
			<?php else : ?>
				<p class="cafecore-stat"><?php echo esc_html( (string) $stats['reservations_today'] ); ?></p>
				<p class="cafecore-stat__label"><?php esc_html_e( 'today', 'cafepresso' ); ?></p>
				<p class="cafecore-stat"><?php echo esc_html( (string) $stats['pending_reservations'] ); ?></p>
				<p class="cafecore-stat__label"><?php esc_html_e( 'awaiting approval', 'cafepresso' ); ?></p>
				<p class="cafecore-stat"><?php echo esc_html( (string) $stats['tables'] ); ?></p>
				<p class="cafecore-stat__label"><?php esc_html_e( 'active tables', 'cafepresso' ); ?></p>
			<?php endif; ?>
		</div>

		<div class="cafecore-card">
			<h2><?php esc_html_e( 'Orders', 'cafepresso' ); ?></h2>
			<?php if ( ! $stats['orders_available'] ) : ?>
				<p class="description"><?php esc_html_e( 'WooCommerce is not active. The menu, QR codes and reservations keep working without it.', 'cafepresso' ); ?></p>
				<p>
					<a class="button" href="<?php echo esc_url( admin_url( 'plugin-install.php?s=woocommerce&tab=search&type=term' ) ); ?>">
						<?php esc_html_e( 'Install WooCommerce', 'cafepresso' ); ?>
					</a>
				</p>
			<?php else : ?>
				<p class="cafecore-stat"><?php echo esc_html( (string) $stats['new_orders'] ); ?></p>
				<p class="cafecore-stat__label"><?php esc_html_e( 'orders needing attention', 'cafepresso' ); ?></p>
			<?php endif; ?>
		</div>

		<div class="cafecore-card">
			<h2><?php esc_html_e( 'Setup progress', 'cafepresso' ); ?></h2>
			<div class="cafecore-progress" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?php echo esc_attr( (string) $completeness['percent'] ); ?>">
				<span style="width: <?php echo esc_attr( (string) $completeness['percent'] ); ?>%"></span>
			</div>
			<p class="description">
				<?php
				printf(
					/* translators: 1: number of completed steps, 2: total steps. */
					esc_html__( '%1$d of %2$d essentials completed', 'cafepresso' ),
					(int) $completeness['configured'],
					(int) $completeness['total']
				);
				?>
			</p>
			<p><a class="button" href="<?php echo esc_url( (string) $urls['business'] ); ?>"><?php esc_html_e( 'Business information', 'cafepresso' ); ?></a></p>
		</div>
	</div>

	<h2><?php esc_html_e( 'System status', 'cafepresso' ); ?></h2>
	<table class="widefat striped cafecore-status">
		<tbody>
		<?php foreach ( $report as $row ) : ?>
			<tr>
				<th scope="row"><?php echo esc_html( (string) $row['label'] ); ?></th>
				<td>
					<span class="cafecore-status__value <?php echo esc_attr( $row['ok'] ? 'is-ok' : 'is-warn' ); ?>">
						<?php echo esc_html( (string) $row['value'] ); ?>
					</span>
				</td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
</div>
