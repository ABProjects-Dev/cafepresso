<?php
/**
 * Opening hours screen: weekly schedule + date exceptions.
 *
 * @package CafePress\CafeCore
 *
 * @var array  $week         Current weekly schedule.
 * @var array  $weekdays     Weekday labels.
 * @var array  $exceptions   Upcoming exceptions.
 * @var array  $status       Current open/closed status.
 * @var string $action_url   admin-post.php URL.
 * @var string $status_label Human readable status.
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap cafecore-admin cafecore-hours">
	<h1><?php echo esc_html__( 'Opening hours', 'cafe-core' ); ?></h1>

	<?php if ( '1' === \CafePress\CafeCore\Helpers\Input::get_key( 'cafecore_saved' ) ) : ?>
		<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Opening hours updated.', 'cafe-core' ); ?></p></div>
	<?php endif; ?>

	<?php if ( 'date' === \CafePress\CafeCore\Helpers\Input::get_key( 'cafecore_error' ) ) : ?>
		<div class="notice notice-error"><p><?php esc_html_e( 'That date is not valid. Use the date picker.', 'cafe-core' ); ?></p></div>
	<?php elseif ( 'time' === \CafePress\CafeCore\Helpers\Input::get_key( 'cafecore_error' ) ) : ?>
		<div class="notice notice-error"><p><?php esc_html_e( 'Closing time must be later than opening time on the same day.', 'cafe-core' ); ?></p></div>
	<?php endif; ?>

	<p class="cafecore-status-line">
		<span class="cafecore-pill <?php echo $status['open'] ? 'cafecore-pill--ok' : 'cafecore-pill--warn'; // phpcs:ignore audit literal class names. ?>">
			<?php echo esc_html( $status_label ); ?>
		</span>
		<span class="description"><?php esc_html_e( 'Based on the site timezone:', 'cafe-core' ); ?> <?php echo esc_html( wp_timezone_string() ); ?></span>
	</p>

	<form method="post" action="<?php echo esc_url( $action_url ); ?>" class="cafecore-form">
		<?php wp_nonce_field( 'cafecore_save_hours' ); ?>
		<input type="hidden" name="action" value="cafecore_save_hours" />

		<h2 class="cafecore-section-title"><?php esc_html_e( 'Weekly schedule', 'cafe-core' ); ?></h2>

		<table class="widefat cafecore-week">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Day', 'cafe-core' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Closed', 'cafe-core' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Opens', 'cafe-core' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Closes', 'cafe-core' ); ?></th>
				</tr>
			</thead>
			<tbody>
			<?php foreach ( $weekdays as $key => $label ) : ?>
				<?php
				$row    = isset( $week[ $key ] ) ? (array) $week[ $key ] : array( 'closed' => false, 'open' => '08:00', 'close' => '22:00' );
				$closed = ! empty( $row['closed'] );
				?>
				<tr>
					<th scope="row"><?php echo esc_html( $label ); ?></th>
					<td><input type="checkbox" name="weekly[<?php echo esc_attr( $key ); ?>][closed]" value="1" <?php checked( $closed ); ?> /></td>
					<td><input type="time" name="weekly[<?php echo esc_attr( $key ); ?>][open]" value="<?php echo esc_attr( (string) $row['open'] ); ?>" /></td>
					<td><input type="time" name="weekly[<?php echo esc_attr( $key ); ?>][close]" value="<?php echo esc_attr( (string) $row['close'] ); ?>" /></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>

		<h2 class="cafecore-section-title"><?php esc_html_e( 'Reservation slots', 'cafe-core' ); ?></h2>
		<table class="form-table" role="presentation">
			<tbody>
				<tr>
					<th scope="row"><label for="cp-slot-resolution"><?php esc_html_e( 'Slot length (minutes)', 'cafe-core' ); ?></label></th>
					<td>
						<select id="cp-slot-resolution" name="slot_resolution">
							<?php foreach ( array( 15, 20, 30, 45, 60 ) as $minutes ) : ?>
								<option value="<?php echo esc_attr( (string) $minutes ); ?>" <?php selected( (int) $slot_resolution, $minutes ); ?>>
									<?php echo esc_html( sprintf( /* translators: %d: minutes. */ _n( '%d minute', '%d minutes', $minutes, 'cafe-core' ), $minutes ) ); ?>
								</option>
							<?php endforeach; ?>
						</select>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="cp-last-reservation"><?php esc_html_e( 'Last reservation (minutes before closing)', 'cafe-core' ); ?></label></th>
					<td><input type="number" min="0" max="240" step="5" id="cp-last-reservation" name="last_reservation" value="<?php echo esc_attr( (string) $last_reservation ); ?>" class="small-text" /></td>
				</tr>
			</tbody>
		</table>

		<?php submit_button( __( 'Save opening hours', 'cafe-core' ) ); ?>
	</form>

	<hr />

	<h2 class="cafecore-section-title"><?php esc_html_e( 'Holidays & exceptions', 'cafe-core' ); ?></h2>
	<p class="description">
		<?php esc_html_e( 'A date added here replaces the weekly schedule for that day — use it for holidays, private events or a late opening.', 'cafe-core' ); ?>
	</p>

	<form method="post" action="<?php echo esc_url( $action_url ); ?>" class="cafecore-form cafecore-inline-form">
		<?php wp_nonce_field( 'cafecore_save_hours' ); ?>
		<input type="hidden" name="action" value="cafecore_save_exception" />

		<div class="cafecore-row">
			<p>
				<label for="cp-exc-date"><?php esc_html_e( 'Date', 'cafe-core' ); ?></label>
				<input type="date" id="cp-exc-date" name="exception_date" required />
			</p>
			<p>
				<label><input type="checkbox" name="exception_closed" value="1" checked /> <?php esc_html_e( 'Closed all day', 'cafe-core' ); ?></label>
			</p>
			<p>
				<label for="cp-exc-open"><?php esc_html_e( 'Opens', 'cafe-core' ); ?></label>
				<input type="time" id="cp-exc-open" name="exception_open" value="10:00" />
			</p>
			<p>
				<label for="cp-exc-close"><?php esc_html_e( 'Closes', 'cafe-core' ); ?></label>
				<input type="time" id="cp-exc-close" name="exception_close" value="18:00" />
			</p>
			<p>
				<label for="cp-exc-note"><?php esc_html_e( 'Note', 'cafe-core' ); ?></label>
				<input type="text" id="cp-exc-note" name="exception_note" class="regular-text" placeholder="<?php esc_attr_e( 'e.g. Nowruz holidays', 'cafe-core' ); ?>" />
			</p>
			<p>
				<button type="submit" class="button button-primary"><?php esc_html_e( 'Add exception', 'cafe-core' ); ?></button>
			</p>
		</div>
	</form>

	<?php if ( $exceptions ) : ?>
		<table class="widefat striped cafecore-exceptions">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Date', 'cafe-core' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Status', 'cafe-core' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Hours', 'cafe-core' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Note', 'cafe-core' ); ?></th>
					<th scope="col"></th>
				</tr>
			</thead>
			<tbody>
			<?php foreach ( $exceptions as $exception ) : ?>
				<?php $is_closed = (bool) (int) $exception['is_closed']; ?>
				<tr>
					<td><?php echo esc_html( (string) $exception['date'] ); ?></td>
					<td>
						<?php if ( $is_closed ) : ?>
							<span class="cafecore-pill cafecore-pill--bad"><?php esc_html_e( 'Closed', 'cafe-core' ); ?></span>
						<?php else : ?>
							<span class="cafecore-pill cafecore-pill--ok"><?php esc_html_e( 'Special hours', 'cafe-core' ); ?></span>
						<?php endif; ?>
					</td>
					<td>
						<?php if ( $is_closed ) : ?>
							<span aria-hidden="true">&mdash;</span>
						<?php else : ?>
							<?php echo esc_html( substr( (string) $exception['open_time'], 0, 5 ) . ' – ' . substr( (string) $exception['close_time'], 0, 5 ) ); ?>
						<?php endif; ?>
					</td>
					<td><?php echo '' !== $exception['note'] ? esc_html( (string) $exception['note'] ) : '—'; ?></td>
					<td>
						<form method="post" action="<?php echo esc_url( $action_url ); ?>" class="cafecore-inline">
							<?php wp_nonce_field( 'cafecore_save_hours' ); ?>
							<input type="hidden" name="action" value="cafecore_delete_exception" />
							<input type="hidden" name="exception_date" value="<?php echo esc_attr( (string) $exception['date'] ); ?>" />
							<button type="submit" class="button-link button-link-delete" data-cafecore-confirm="<?php esc_attr_e( 'Delete this exception?', 'cafe-core' ); ?>">
								<?php esc_html_e( 'Delete', 'cafe-core' ); ?>
							</button>
						</form>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
	<?php else : ?>
		<p class="description"><?php esc_html_e( 'No upcoming exceptions.', 'cafe-core' ); ?></p>
	<?php endif; ?>
</div>
