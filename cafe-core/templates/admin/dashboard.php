<?php
/**
 * Dashboard template.
 *
 * @package CafePress\CafeCore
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
	<h1><?php echo esc_html__( 'CafePress dashboard', 'cafe-core' ); ?></h1>

	<?php if ( empty( $settings['wizard'] ) ) : ?>
		<div class="notice notice-warning">
			<p>
				<strong><?php esc_html_e( 'Setup is not finished.', 'cafe-core' ); ?></strong>
				<?php esc_html_e( 'The wizard takes about two minutes and fills in the business details, colours and opening hours.', 'cafe-core' ); ?>
				<a href="<?php echo esc_url( (string) $urls['wizard'] ); ?>" class="button button-primary" style="margin-inline-start:8px">
					<?php esc_html_e( 'Run the setup wizard', 'cafe-core' ); ?>
				</a>
			</p>
		</div>
	<?php endif; ?>

	<div class="cafecore-grid">
		<div class="cafecore-card">
			<h2><?php esc_html_e( 'Digital menu', 'cafe-core' ); ?></h2>
			<p class="cafecore-stat"><?php echo esc_html( (string) $stats['menu_items'] ); ?></p>
			<p class="cafecore-stat__label"><?php esc_html_e( 'published products', 'cafe-core' ); ?></p>
			<p class="cafecore-stat"><?php echo esc_html( (string) $stats['categories'] ); ?></p>
			<p class="cafecore-stat__label"><?php esc_html_e( 'categories', 'cafe-core' ); ?></p>
			<p>
				<a class="button" href="<?php echo esc_url( (string) $urls['products'] ); ?>"><?php esc_html_e( 'Products', 'cafe-core' ); ?></a>
				<a class="button" href="<?php echo esc_url( (string) $urls['categories'] ); ?>"><?php esc_html_e( 'Categories', 'cafe-core' ); ?></a>
			</p>
			<?php if ( ! empty( $urls['menu_page'] ) ) : ?>
				<p><a href="<?php echo esc_url( (string) $urls['menu_page'] ); ?>" target="_blank" rel="noopener">
					<?php esc_html_e( 'View the menu page', 'cafe-core' ); ?>
				</a></p>
			<?php endif; ?>
		</div>

		<div class="cafecore-card">
			<h2><?php esc_html_e( 'Reservations', 'cafe-core' ); ?></h2>
			<?php if ( ! $stats['reservations_available'] ) : ?>
				<p class="description"><?php esc_html_e( 'Reservation storage is not installed yet. Run the setup wizard or deactivate and reactivate the plugin.', 'cafe-core' ); ?></p>
			<?php else : ?>
				<p class="cafecore-stat"><?php echo esc_html( (string) $stats['reservations_today'] ); ?></p>
				<p class="cafecore-stat__label"><?php esc_html_e( 'today', 'cafe-core' ); ?></p>
				<p class="cafecore-stat"><?php echo esc_html( (string) $stats['pending_reservations'] ); ?></p>
				<p class="cafecore-stat__label"><?php esc_html_e( 'awaiting approval', 'cafe-core' ); ?></p>
				<p class="cafecore-stat"><?php echo esc_html( (string) $stats['tables'] ); ?></p>
				<p class="cafecore-stat__label"><?php esc_html_e( 'active tables', 'cafe-core' ); ?></p>
			<?php endif; ?>
		</div>

		<div class="cafecore-card">
			<h2><?php esc_html_e( 'Orders', 'cafe-core' ); ?></h2>
			<?php if ( ! $stats['orders_available'] ) : ?>
				<p class="description"><?php esc_html_e( 'WooCommerce is not active. The menu, QR codes and reservations keep working without it.', 'cafe-core' ); ?></p>
				<p>
					<a class="button" href="<?php echo esc_url( admin_url( 'plugin-install.php?s=woocommerce&tab=search&type=term' ) ); ?>">
						<?php esc_html_e( 'Install WooCommerce', 'cafe-core' ); ?>
					</a>
				</p>
			<?php else : ?>
				<p class="cafecore-stat"><?php echo esc_html( (string) $stats['new_orders'] ); ?></p>
				<p class="cafecore-stat__label"><?php esc_html_e( 'orders needing attention', 'cafe-core' ); ?></p>
			<?php endif; ?>
		</div>

		<div class="cafecore-card">
			<h2><?php esc_html_e( 'Setup progress', 'cafe-core' ); ?></h2>
			<div class="cafecore-progress" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?php echo esc_attr( (string) $completeness['percent'] ); ?>">
				<span style="width: <?php echo esc_attr( (string) $completeness['percent'] ); ?>%"></span>
			</div>
			<p class="description">
				<?php
				printf(
					/* translators: 1: number of completed steps, 2: total steps. */
					esc_html__( '%1$d of %2$d essentials completed', 'cafe-core' ),
					(int) $completeness['configured'],
					(int) $completeness['total']
				);
				?>
			</p>
			<p><a class="button" href="<?php echo esc_url( (string) $urls['business'] ); ?>"><?php esc_html_e( 'Business information', 'cafe-core' ); ?></a></p>
		</div>
	</div>

	<h2><?php esc_html_e( 'System status', 'cafe-core' ); ?></h2>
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
