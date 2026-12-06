<?php
/**
 * Tables screen.
 *
 * @package CafePresso\CafeCore
 *
 * @var array<int,array<string,mixed>> $tables     All tables.
 * @var string[]                       $zones      Zones already used.
 * @var int                            $max_seats  Maximum seats per table.
 * @var string                         $action_url admin-post.php.
 * @var string                         $nonce      Nonce action.
 * @var bool                           $saved      Success flag.
 * @var string                         $error      Error message.
 * @var string                         $reservations_url Reservations screen.
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap cafecore-admin cafecore-tables">
	<h1 class="wp-heading-inline"><?php esc_html_e( 'Tables', 'cafepresso' ); ?></h1>
	<a href="<?php echo esc_url( (string) $reservations_url ); ?>" class="page-title-action"><?php esc_html_e( 'Reservations', 'cafepresso' ); ?></a>
	<hr class="wp-header-end" />

	<?php if ( $saved ) : ?>
		<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Table saved.', 'cafepresso' ); ?></p></div>
	<?php endif; ?>

	<?php if ( '' !== (string) $error ) : ?>
		<div class="notice notice-error"><p><?php echo esc_html( (string) $error ); ?></p></div>
	<?php endif; ?>

	<p class="description cafecore-tables__intro">
		<?php esc_html_e( 'Each table you add here can be booked. The code is printed on the QR sticker, so keep it short and lowercase.', 'cafepresso' ); ?>
	</p>

	<?php if ( ! $tables ) : ?>
		<p class="cafecore-notice"><?php esc_html_e( 'No tables yet. Until you add one, reservations are limited only by the seats-per-slot setting.', 'cafepresso' ); ?></p>
	<?php else : ?>
		<table class="wp-list-table widefat fixed striped cafecore-tables__table">
			<caption class="cafecore-sr-only"><?php esc_html_e( 'Cafe tables', 'cafepresso' ); ?></caption>
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Name', 'cafepresso' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Code', 'cafepresso' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Seats', 'cafepresso' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Zone', 'cafepresso' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Order', 'cafepresso' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Status', 'cafepresso' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Actions', 'cafepresso' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $tables as $cafecore_table ) : ?>
					<tr>
						<td>
							<details>
								<summary><strong><?php echo esc_html( (string) $cafecore_table['name'] ); ?></strong></summary>
								<form method="post" action="<?php echo esc_url( (string) $action_url ); ?>" class="cafecore-form cafecore-tables__edit">
									<input type="hidden" name="action" value="cafecore_save_table">
									<input type="hidden" name="table_id" value="<?php echo esc_attr( (string) $cafecore_table['id'] ); ?>">
									<?php wp_nonce_field( (string) $nonce ); ?>

									<p>
										<label for="cafecore-name-<?php echo esc_attr( (string) $cafecore_table['id'] ); ?>"><?php esc_html_e( 'Name', 'cafepresso' ); ?></label>
										<input type="text" id="cafecore-name-<?php echo esc_attr( (string) $cafecore_table['id'] ); ?>" name="table_name" value="<?php echo esc_attr( (string) $cafecore_table['name'] ); ?>" required maxlength="120">
									</p>
									<p>
										<label for="cafecore-code-<?php echo esc_attr( (string) $cafecore_table['id'] ); ?>"><?php esc_html_e( 'Code', 'cafepresso' ); ?></label>
										<input type="text" id="cafecore-code-<?php echo esc_attr( (string) $cafecore_table['id'] ); ?>" name="table_code" value="<?php echo esc_attr( (string) $cafecore_table['code'] ); ?>" maxlength="32" dir="ltr">
									</p>
									<p>
										<label for="cafecore-seats-<?php echo esc_attr( (string) $cafecore_table['id'] ); ?>"><?php esc_html_e( 'Seats', 'cafepresso' ); ?></label>
										<input type="number" min="1" max="<?php echo esc_attr( (string) $max_seats ); ?>" id="cafecore-seats-<?php echo esc_attr( (string) $cafecore_table['id'] ); ?>" name="table_capacity" value="<?php echo esc_attr( (string) $cafecore_table['capacity'] ); ?>" required>
									</p>
									<p>
										<label for="cafecore-zone-<?php echo esc_attr( (string) $cafecore_table['id'] ); ?>"><?php esc_html_e( 'Zone', 'cafepresso' ); ?></label>
										<input type="text" id="cafecore-zone-<?php echo esc_attr( (string) $cafecore_table['id'] ); ?>" name="table_zone" value="<?php echo esc_attr( (string) $cafecore_table['zone'] ); ?>" maxlength="60" list="cafecore-zones">
									</p>
									<p>
										<label for="cafecore-order-<?php echo esc_attr( (string) $cafecore_table['id'] ); ?>"><?php esc_html_e( 'Order', 'cafepresso' ); ?></label>
										<input type="number" min="0" max="9999" id="cafecore-order-<?php echo esc_attr( (string) $cafecore_table['id'] ); ?>" name="table_order" value="<?php echo esc_attr( (string) $cafecore_table['sort_order'] ); ?>">
									</p>
									<p>
										<label>
											<input type="checkbox" name="table_active" value="1"<?php checked( ! empty( $cafecore_table['is_active'] ) ); ?>>
											<?php esc_html_e( 'Bookable', 'cafepresso' ); ?>
										</label>
									</p>
									<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Save table', 'cafepresso' ); ?></button></p>
								</form>
							</details>
						</td>
						<td><code dir="ltr"><?php echo esc_html( (string) $cafecore_table['code'] ); ?></code></td>
						<td><?php echo esc_html( (string) $cafecore_table['capacity'] ); ?></td>
						<td><?php echo '' !== (string) $cafecore_table['zone'] ? esc_html( (string) $cafecore_table['zone'] ) : '—'; ?></td>
						<td><?php echo esc_html( (string) $cafecore_table['sort_order'] ); ?></td>
						<td>
							<?php if ( ! empty( $cafecore_table['is_active'] ) ) : ?>
								<span class="cafecore-status cafecore-status--confirmed"><?php esc_html_e( 'Bookable', 'cafepresso' ); ?></span>
							<?php else : ?>
								<span class="cafecore-status cafecore-status--cancelled"><?php esc_html_e( 'Off', 'cafepresso' ); ?></span>
							<?php endif; ?>
						</td>
						<td>
							<form method="post" action="<?php echo esc_url( (string) $action_url ); ?>" onsubmit="return confirm('<?php echo esc_js( __( 'Delete this table? Its bookings are kept but lose their table.', 'cafepresso' ) ); ?>');">
								<input type="hidden" name="action" value="cafecore_delete_table">
								<input type="hidden" name="table_id" value="<?php echo esc_attr( (string) $cafecore_table['id'] ); ?>">
								<?php wp_nonce_field( (string) $nonce ); ?>
								<button type="submit" class="button button-small button-link-delete"><?php esc_html_e( 'Delete', 'cafepresso' ); ?></button>
							</form>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	<?php endif; ?>

	<datalist id="cafecore-zones">
		<?php foreach ( $zones as $cafecore_zone ) : ?>
			<option value="<?php echo esc_attr( (string) $cafecore_zone ); ?>"></option>
		<?php endforeach; ?>
	</datalist>

	<h2 class="cafecore-section-title"><?php esc_html_e( 'Add a table', 'cafepresso' ); ?></h2>

	<form method="post" action="<?php echo esc_url( (string) $action_url ); ?>" class="cafecore-form">
		<input type="hidden" name="action" value="cafecore_save_table">
		<input type="hidden" name="table_id" value="0">
		<?php wp_nonce_field( (string) $nonce ); ?>

		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="cafecore-new-table-name"><?php esc_html_e( 'Name', 'cafepresso' ); ?></label></th>
				<td>
					<input class="regular-text" type="text" id="cafecore-new-table-name" name="table_name" required maxlength="120" placeholder="<?php esc_attr_e( 'Window 2', 'cafepresso' ); ?>">
					<p class="description"><?php esc_html_e( 'How the staff refers to it.', 'cafepresso' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="cafecore-new-table-code"><?php esc_html_e( 'Code', 'cafepresso' ); ?></label></th>
				<td>
					<input class="regular-text" type="text" id="cafecore-new-table-code" name="table_code" maxlength="32" dir="ltr" placeholder="<?php esc_attr_e( 'w2', 'cafepresso' ); ?>">
					<p class="description"><?php esc_html_e( 'Leave empty to build one from the name.', 'cafepresso' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="cafecore-new-table-seats"><?php esc_html_e( 'Seats', 'cafepresso' ); ?></label></th>
				<td><input type="number" min="1" max="<?php echo esc_attr( (string) $max_seats ); ?>" id="cafecore-new-table-seats" name="table_capacity" value="2" required></td>
			</tr>
			<tr>
				<th scope="row"><label for="cafecore-new-table-zone"><?php esc_html_e( 'Zone', 'cafepresso' ); ?></label></th>
				<td><input class="regular-text" type="text" id="cafecore-new-table-zone" name="table_zone" maxlength="60" list="cafecore-zones" placeholder="<?php esc_attr_e( 'Terrace', 'cafepresso' ); ?>"></td>
			</tr>
			<tr>
				<th scope="row"><label for="cafecore-new-table-order"><?php esc_html_e( 'Order', 'cafepresso' ); ?></label></th>
				<td><input type="number" min="0" max="9999" id="cafecore-new-table-order" name="table_order" value="0"></td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Bookable', 'cafepresso' ); ?></th>
				<td>
					<label>
						<input type="checkbox" name="table_active" value="1" checked>
						<?php esc_html_e( 'Guests may be seated here', 'cafepresso' ); ?>
					</label>
				</td>
			</tr>
		</table>

		<p class="submit">
			<button type="submit" class="button button-primary"><?php esc_html_e( 'Add table', 'cafepresso' ); ?></button>
		</p>
	</form>
</div>
