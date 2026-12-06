<?php
/**
 * Reservations screen: day sheet, list, phone booking.
 *
 * @package CafePresso\CafeCore
 *
 * @var string                            $date         Shown date.
 * @var array<string,mixed>               $calendar     Day grid from Calendar::day().
 * @var array<int,array<string,mixed>>    $strip        Dates around $date.
 * @var array<int,array<string,mixed>>    $reservations Rows.
 * @var array<int,array<string,mixed>>    $tables       Active tables.
 * @var array<string,array<string,mixed>> $statuses     Status definitions.
 * @var array<string,string>              $filters      Filter links.
 * @var string                            $filter       Active filter.
 * @var bool                              $enabled      Reservations switched on.
 * @var int                               $max_party    Largest party.
 * @var string                            $action_url   admin-post.php.
 * @var string                            $nonce        Nonce action.
 * @var string                            $book_url     Public booking page.
 * @var bool                              $saved        Success flag.
 * @var string                            $error        Error message.
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$cafecore_base  = admin_url( 'admin.php?page=cafecore-reservations' );
$cafecore_cells = isset( $calendar['columns'] ) ? (array) $calendar['columns'] : array();
$cafecore_rows  = isset( $calendar['rows'] ) ? (array) $calendar['rows'] : array();
?>
<div class="wrap cafecore-admin cafecore-reservations-admin">
	<h1 class="wp-heading-inline"><?php esc_html_e( 'Reservations', 'cafepresso' ); ?></h1>
	<?php if ( '' !== (string) $book_url ) : ?>
		<a href="<?php echo esc_url( (string) $book_url ); ?>" class="page-title-action" target="_blank" rel="noopener"><?php esc_html_e( 'Booking page', 'cafepresso' ); ?></a>
	<?php endif; ?>
	<a href="<?php echo esc_url( admin_url( 'admin.php?page=cafecore-tables' ) ); ?>" class="page-title-action"><?php esc_html_e( 'Manage tables', 'cafepresso' ); ?></a>
	<hr class="wp-header-end" />

	<?php if ( $saved ) : ?>
		<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Reservation saved.', 'cafepresso' ); ?></p></div>
	<?php endif; ?>

	<?php if ( '' !== (string) $error ) : ?>
		<div class="notice notice-error"><p><?php echo esc_html( (string) $error ); ?></p></div>
	<?php endif; ?>

	<?php if ( ! $enabled ) : ?>
		<div class="notice notice-warning"><p>
			<?php esc_html_e( 'Online reservations are switched off, so guests cannot book from the site. You can still add bookings here by phone.', 'cafepresso' ); ?>
		</p></div>
	<?php endif; ?>

	<nav class="cafecore-daystrip" aria-label="<?php esc_attr_e( 'Choose a day', 'cafepresso' ); ?>">
		<?php foreach ( $strip as $cafecore_day ) : ?>
			<a class="cafecore-daystrip__day<?php echo ! empty( $cafecore_day['current'] ) ? ' is-current' : ''; ?><?php echo ! empty( $cafecore_day['today'] ) ? ' is-today' : ''; ?>"
				href="<?php echo esc_url( add_query_arg( 'date', (string) $cafecore_day['date'], $cafecore_base ) ); ?>">
				<span class="cafecore-daystrip__weekday"><?php echo esc_html( (string) $cafecore_day['weekday'] ); ?></span>
				<span class="cafecore-daystrip__date"><?php echo esc_html( (string) $cafecore_day['label'] ); ?></span>
			</a>
		<?php endforeach; ?>
	</nav>

	<h2 class="cafecore-section-title">
		<?php echo esc_html( (string) $calendar['label'] ); ?>
		<span class="description">
			<?php
			printf(
				/* translators: 1: number of open bookings, 2: number of guests. */
				esc_html__( '%1$d bookings, %2$d guests', 'cafepresso' ),
				(int) array_sum( array_intersect_key( (array) $calendar['counts'], array( 'pending' => 1, 'confirmed' => 1, 'seated' => 1 ) ) ),
				(int) $calendar['guests']
			);
			?>
		</span>
	</h2>

	<?php if ( ! $cafecore_rows ) : ?>
		<p class="cafecore-notice"><?php esc_html_e( 'No times on this day. Check the opening hours if that is wrong.', 'cafepresso' ); ?></p>
	<?php else : ?>
		<div class="cafecore-plan" role="table" aria-label="<?php esc_attr_e( 'Day sheet', 'cafepresso' ); ?>">
			<div class="cafecore-plan__row cafecore-plan__row--head" role="row">
				<span class="cafecore-plan__time" role="columnheader"><?php esc_html_e( 'Time', 'cafepresso' ); ?></span>
				<?php foreach ( $cafecore_cells as $cafecore_column ) : ?>
					<span class="cafecore-plan__table" role="columnheader">
						<?php echo esc_html( (string) $cafecore_column['name'] ); ?>
						<small><?php echo esc_html( sprintf( /* translators: %d: seats. */ _n( '%d seat', '%d seats', (int) $cafecore_column['capacity'], 'cafepresso' ), (int) $cafecore_column['capacity'] ) ); ?></small>
					</span>
				<?php endforeach; ?>
				<?php if ( ! $cafecore_cells ) : ?>
					<span class="cafecore-plan__table" role="columnheader"><?php esc_html_e( 'Unassigned', 'cafepresso' ); ?></span>
				<?php endif; ?>
				<span class="cafecore-plan__load" role="columnheader"><?php esc_html_e( 'Seats', 'cafepresso' ); ?></span>
			</div>

			<?php foreach ( $cafecore_rows as $cafecore_row ) : ?>
				<div class="cafecore-plan__row<?php echo (int) $cafecore_row['seats'] > 0 ? ' has-bookings' : ''; ?>" role="row">
					<span class="cafecore-plan__time" role="cell"><?php echo esc_html( (string) $cafecore_row['label'] ); ?></span>

					<?php foreach ( $cafecore_cells as $cafecore_column ) : ?>
						<span class="cafecore-plan__cell" role="cell">
							<?php foreach ( (array) ( isset( $cafecore_row['cells'][ $cafecore_column['id'] ] ) ? $cafecore_row['cells'][ $cafecore_column['id'] ] : array() ) as $cafecore_booking ) : ?>
								<a class="cafecore-chip cafecore-chip--<?php echo esc_attr( (string) $cafecore_booking['status'] ); ?>"
									href="#cafecore-res-<?php echo esc_attr( (string) $cafecore_booking['id'] ); ?>"
									title="<?php echo esc_attr( (string) $cafecore_booking['customer_name'] ); ?>">
									<?php echo esc_html( (string) $cafecore_booking['customer_name'] ); ?>
									<small><?php echo esc_html( (string) $cafecore_booking['party_size'] ); ?></small>
								</a>
							<?php endforeach; ?>
						</span>
					<?php endforeach; ?>

					<?php if ( ! $cafecore_cells ) : ?>
						<span class="cafecore-plan__cell" role="cell">
							<?php foreach ( (array) $cafecore_row['unassigned'] as $cafecore_booking ) : ?>
								<a class="cafecore-chip cafecore-chip--<?php echo esc_attr( (string) $cafecore_booking['status'] ); ?>"
									href="#cafecore-res-<?php echo esc_attr( (string) $cafecore_booking['id'] ); ?>">
									<?php echo esc_html( (string) $cafecore_booking['customer_name'] ); ?>
									<small><?php echo esc_html( (string) $cafecore_booking['party_size'] ); ?></small>
								</a>
							<?php endforeach; ?>
						</span>
					<?php endif; ?>

					<span class="cafecore-plan__load" role="cell">
						<?php
						echo esc_html(
							(int) $cafecore_row['total'] > 0
								/* translators: 1: seats used, 2: seats in the slot. */
								? sprintf( __( '%1$d/%2$d', 'cafepresso' ), (int) $cafecore_row['seats'], (int) $cafecore_row['total'] )
								: (string) (int) $cafecore_row['seats']
						);
						?>
					</span>
				</div>
			<?php endforeach; ?>
		</div>
	<?php endif; ?>

	<h2 class="cafecore-section-title"><?php esc_html_e( 'Bookings', 'cafepresso' ); ?></h2>

	<ul class="subsubsub">
		<?php foreach ( $filters as $cafecore_slug => $cafecore_label ) : ?>
			<li>
				<a href="<?php echo esc_url( add_query_arg( array( 'date' => $date, 'status' => $cafecore_slug ), $cafecore_base ) ); ?>"
					class="<?php echo $filter === $cafecore_slug ? 'current' : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- literal class name. ?>">
					<?php echo esc_html( $cafecore_label ); ?>
				</a>
				<?php if ( $cafecore_slug !== array_key_last( $filters ) ) : ?>
					|
				<?php endif; ?>
			</li>
		<?php endforeach; ?>
	</ul>

	<?php if ( ! $reservations ) : ?>
		<p class="cafecore-notice"><?php esc_html_e( 'Nothing booked for this day.', 'cafepresso' ); ?></p>
	<?php else : ?>
		<table class="wp-list-table widefat fixed striped cafecore-reservations__table">
			<caption class="cafecore-sr-only"><?php esc_html_e( 'Reservations for the day', 'cafepresso' ); ?></caption>
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Time', 'cafepresso' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Guest', 'cafepresso' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Party', 'cafepresso' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Table', 'cafepresso' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Source', 'cafepresso' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Status', 'cafepresso' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Actions', 'cafepresso' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $reservations as $cafecore_res ) : ?>
					<tr id="cafecore-res-<?php echo esc_attr( (string) $cafecore_res['id'] ); ?>">
						<td><strong><?php echo esc_html( (string) $cafecore_res['time_label'] ); ?></strong></td>
						<td>
							<?php echo esc_html( (string) $cafecore_res['customer_name'] ); ?>
							<?php if ( '' !== (string) $cafecore_res['tel'] ) : ?>
								<br><a href="tel:<?php echo esc_attr( (string) $cafecore_res['tel'] ); ?>" dir="ltr"><?php echo esc_html( (string) $cafecore_res['customer_phone'] ); ?></a>
							<?php endif; ?>
							<?php if ( '' !== (string) $cafecore_res['notes'] ) : ?>
								<br><span class="description"><?php echo esc_html( (string) $cafecore_res['notes'] ); ?></span>
							<?php endif; ?>
						</td>
						<td><?php echo esc_html( (string) $cafecore_res['party_size'] ); ?></td>
						<td><?php echo '' !== (string) $cafecore_res['table_name'] ? esc_html( (string) $cafecore_res['table_name'] ) : '—'; ?></td>
						<td><span class="description"><?php echo esc_html( (string) $cafecore_res['source'] ); ?></span></td>
						<td>
							<span class="cafecore-status cafecore-status--<?php echo esc_attr( (string) $cafecore_res['status'] ); ?>">
								<?php echo esc_html( (string) $cafecore_res['status_label'] ); ?>
							</span>
						</td>
						<td class="cafecore-reservations__actions">
							<?php foreach ( (array) $cafecore_res['next'] as $cafecore_to => $cafecore_next_label ) : ?>
								<form method="post" action="<?php echo esc_url( (string) $action_url ); ?>" class="cafecore-inline-form">
									<input type="hidden" name="action" value="cafecore_reservation_status">
									<input type="hidden" name="reservation_id" value="<?php echo esc_attr( (string) $cafecore_res['id'] ); ?>">
									<input type="hidden" name="reservation_date" value="<?php echo esc_attr( (string) $date ); ?>">
									<input type="hidden" name="to_status" value="<?php echo esc_attr( (string) $cafecore_to ); ?>">
									<?php wp_nonce_field( (string) $nonce ); ?>
									<button type="submit" class="button button-small<?php echo in_array( $cafecore_to, array( 'cancelled', 'no_show' ), true ) ? ' button-link-delete' : ''; ?>">
										<?php echo esc_html( (string) $cafecore_next_label ); ?>
									</button>
								</form>
							<?php endforeach; ?>

							<?php if ( ! empty( $cafecore_res['next'] ) ) : ?>
								<details class="cafecore-move">
									<summary class="button button-small"><?php esc_html_e( 'Move', 'cafepresso' ); ?></summary>
									<form method="post" action="<?php echo esc_url( (string) $action_url ); ?>" class="cafecore-move__form">
										<input type="hidden" name="action" value="cafecore_reservation_move">
										<input type="hidden" name="reservation_id" value="<?php echo esc_attr( (string) $cafecore_res['id'] ); ?>">
										<input type="hidden" name="reservation_date" value="<?php echo esc_attr( (string) $date ); ?>">
										<?php wp_nonce_field( (string) $nonce ); ?>
										<label>
											<span class="screen-reader-text"><?php esc_html_e( 'New date', 'cafepresso' ); ?></span>
											<input type="date" name="move_date" value="<?php echo esc_attr( (string) $date ); ?>" required>
										</label>
										<label>
											<span class="screen-reader-text"><?php esc_html_e( 'New time', 'cafepresso' ); ?></span>
											<input type="time" name="reservation_time" value="<?php echo esc_attr( (string) $cafecore_res['time'] ); ?>" step="300" required>
										</label>
										<label>
											<span class="screen-reader-text"><?php esc_html_e( 'Table', 'cafepresso' ); ?></span>
											<select name="table_id">
												<option value="0"><?php esc_html_e( 'Keep the same table', 'cafepresso' ); ?></option>
												<?php foreach ( $tables as $cafecore_table ) : ?>
													<option value="<?php echo esc_attr( (string) $cafecore_table['id'] ); ?>"<?php selected( (int) $cafecore_table['id'], (int) $cafecore_res['table_id'] ); ?>>
														<?php echo esc_html( sprintf( '%1$s (%2$d)', (string) $cafecore_table['name'], (int) $cafecore_table['capacity'] ) ); ?>
													</option>
												<?php endforeach; ?>
											</select>
										</label>
										<button type="submit" class="button button-small"><?php esc_html_e( 'Save', 'cafepresso' ); ?></button>
									</form>
								</details>
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	<?php endif; ?>

	<h2 class="cafecore-section-title"><?php esc_html_e( 'Add a booking (phone)', 'cafepresso' ); ?></h2>

	<form method="post" action="<?php echo esc_url( (string) $action_url ); ?>" class="cafecore-form cafecore-reservations__new">
		<input type="hidden" name="action" value="cafecore_reservation_create">
		<input type="hidden" name="reservation_date" value="<?php echo esc_attr( (string) $date ); ?>">
		<?php wp_nonce_field( (string) $nonce ); ?>

		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="cafecore-new-name"><?php esc_html_e( 'Name', 'cafepresso' ); ?></label></th>
				<td><input class="regular-text" type="text" id="cafecore-new-name" name="customer_name" required maxlength="120"></td>
			</tr>
			<tr>
				<th scope="row"><label for="cafecore-new-phone"><?php esc_html_e( 'Phone', 'cafepresso' ); ?></label></th>
				<td><input class="regular-text" type="tel" id="cafecore-new-phone" name="customer_phone" required maxlength="32" dir="ltr"></td>
			</tr>
			<tr>
				<th scope="row"><label for="cafecore-new-email"><?php esc_html_e( 'Email', 'cafepresso' ); ?></label></th>
				<td><input class="regular-text" type="email" id="cafecore-new-email" name="customer_email" maxlength="190" dir="ltr"></td>
			</tr>
			<tr>
				<th scope="row"><label for="cafecore-new-time"><?php esc_html_e( 'Time', 'cafepresso' ); ?></label></th>
				<td><input type="time" id="cafecore-new-time" name="reservation_time" step="300" required></td>
			</tr>
			<tr>
				<th scope="row"><label for="cafecore-new-party"><?php esc_html_e( 'Guests', 'cafepresso' ); ?></label></th>
				<td>
					<select id="cafecore-new-party" name="party_size">
						<?php for ( $cafecore_n = 1; $cafecore_n <= (int) $max_party; $cafecore_n++ ) : ?>
							<option value="<?php echo esc_attr( (string) $cafecore_n ); ?>"<?php selected( 2, $cafecore_n ); ?>><?php echo esc_html( (string) $cafecore_n ); ?></option>
						<?php endfor; ?>
					</select>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="cafecore-new-table"><?php esc_html_e( 'Table', 'cafepresso' ); ?></label></th>
				<td>
					<select id="cafecore-new-table" name="table_id">
						<option value="0"><?php esc_html_e( 'Any table', 'cafepresso' ); ?></option>
						<?php foreach ( $tables as $cafecore_table ) : ?>
							<option value="<?php echo esc_attr( (string) $cafecore_table['id'] ); ?>">
								<?php echo esc_html( sprintf( '%1$s (%2$d)', (string) $cafecore_table['name'], (int) $cafecore_table['capacity'] ) ); ?>
							</option>
						<?php endforeach; ?>
					</select>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="cafecore-new-notes"><?php esc_html_e( 'Note', 'cafepresso' ); ?></label></th>
				<td><textarea id="cafecore-new-notes" name="notes" rows="2" class="large-text" maxlength="500"></textarea></td>
			</tr>
		</table>

		<p class="submit">
			<button type="submit" class="button button-primary"><?php esc_html_e( 'Add reservation', 'cafepresso' ); ?></button>
		</p>
	</form>
</div>
