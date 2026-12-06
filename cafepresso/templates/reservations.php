<?php
/**
 * Reservation form.
 *
 * Three questions in the order a guest asks them: how many, when, and who to call.
 * The slots are rendered server-side so the page is usable without JavaScript, and
 * tagged with `data-tables` so the script can re-filter them when the party size
 * changes without another round trip. The seat count of each table rides along as
 * `data-cafecore-capacities`, because the table picker (the other place the script
 * could have read them from) is not rendered unless the owner allows a choice.
 *
 * @package CafePresso\CafeCore
 *
 * @var array<string,mixed> $data Template data from Frontend\Reservations.
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$cafecore_enabled = ! empty( $data['enabled'] );
$cafecore_lookup  = isset( $data['lookup'] ) && is_array( $data['lookup'] ) ? $data['lookup'] : null;
$cafecore_notice  = isset( $data['notice'] ) && is_array( $data['notice'] ) ? $data['notice'] : null;
$cafecore_error   = isset( $data['error'] ) ? (string) $data['error'] : '';
$cafecore_slots   = isset( $data['slots'] ) ? (array) $data['slots'] : array();
$cafecore_tables  = isset( $data['tables'] ) ? (array) $data['tables'] : array();
$cafecore_party   = isset( $data['party'] ) ? (int) $data['party'] : 2;
?>
<div class="cafecore cafecore-reservations" data-cafecore-reservations data-cafecore-capacities="<?php echo esc_attr( (string) wp_json_encode( isset( $data['capacities'] ) ? (array) $data['capacities'] : array() ) ); ?>">
	<?php if ( $cafecore_notice ) : ?>
		<p class="cafecore-reservations__notice cafecore-reservations__notice--<?php echo esc_attr( (string) $cafecore_notice['type'] ); ?>" role="status">
			<?php echo esc_html( (string) $cafecore_notice['text'] ); ?>
		</p>
	<?php endif; ?>

	<?php if ( '' !== $cafecore_error ) : ?>
		<p class="cafecore-reservations__error" role="alert"><?php echo esc_html( $cafecore_error ); ?></p>
	<?php endif; ?>

	<?php if ( ! $cafecore_enabled ) : ?>
		<div class="cafecore-reservations__closed">
			<p><?php esc_html_e( 'Online reservations are turned off at the moment. Please call us and we will find you a table.', 'cafepresso' ); ?></p>
			<?php if ( '' !== (string) $data['phone'] ) : ?>
				<p><a class="cafecore-button" href="tel:<?php echo esc_attr( (string) preg_replace( '/[^0-9+]/', '', (string) $data['phone'] ) ); ?>"><?php echo esc_html( (string) $data['phone'] ); ?></a></p>
			<?php endif; ?>
		</div>
	<?php else : ?>

		<?php if ( $cafecore_lookup ) : ?>
			<section class="cafecore-reservations__booking" aria-labelledby="cafecore-booking-title">
				<h2 class="cafecore-reservations__booking-title" id="cafecore-booking-title"><?php esc_html_e( 'Your reservation', 'cafepresso' ); ?></h2>
				<dl class="cafecore-reservations__summary">
					<div><dt><?php esc_html_e( 'Number', 'cafepresso' ); ?></dt><dd>#<?php echo esc_html( (string) $cafecore_lookup['id'] ); ?></dd></div>
					<div><dt><?php esc_html_e( 'Name', 'cafepresso' ); ?></dt><dd><?php echo esc_html( (string) $cafecore_lookup['customer_name'] ); ?></dd></div>
					<div><dt><?php esc_html_e( 'Guests', 'cafepresso' ); ?></dt><dd><?php echo esc_html( (string) $cafecore_lookup['party_size'] ); ?></dd></div>
					<div><dt><?php esc_html_e( 'Date', 'cafepresso' ); ?></dt><dd><?php echo esc_html( (string) $cafecore_lookup['date_label'] ); ?></dd></div>
					<div><dt><?php esc_html_e( 'Time', 'cafepresso' ); ?></dt><dd><?php echo esc_html( (string) $cafecore_lookup['time_label'] ); ?></dd></div>
					<div><dt><?php esc_html_e( 'Status', 'cafepresso' ); ?></dt><dd><span class="cafecore-status cafecore-status--<?php echo esc_attr( (string) $cafecore_lookup['status'] ); ?>"><?php echo esc_html( (string) $cafecore_lookup['status_label'] ); ?></span></dd></div>
					<?php if ( '' !== (string) $cafecore_lookup['table_name'] ) : ?>
						<div><dt><?php esc_html_e( 'Table', 'cafepresso' ); ?></dt><dd><?php echo esc_html( (string) $cafecore_lookup['table_name'] ); ?></dd></div>
					<?php endif; ?>
				</dl>

				<?php if ( ! empty( $cafecore_lookup['can_cancel'] ) ) : ?>
					<form class="cafecore-reservations__cancel" method="post" action="<?php echo esc_url( (string) $data['cancel_action'] ); ?>">
						<input type="hidden" name="action" value="<?php echo esc_attr( \CafePresso\CafeCore\Frontend\Reservations::CANCEL_ACTION ); ?>">
						<input type="hidden" name="cafecore_token" value="<?php echo esc_attr( (string) $cafecore_lookup['token'] ); ?>">
						<?php wp_nonce_field( (string) $data['cancel_nonce'] ); ?>
						<button type="submit" class="cafecore-button cafecore-button--ghost" data-confirm="<?php esc_attr_e( 'Cancel this reservation?', 'cafepresso' ); ?>">
							<?php esc_html_e( 'Cancel this reservation', 'cafepresso' ); ?>
						</button>
					</form>
				<?php endif; ?>
			</section>
		<?php endif; ?>

		<form class="cafecore-reservations__form" method="post" action="<?php echo esc_url( (string) $data['action'] ); ?>" data-cafecore-booking-form>
			<input type="hidden" name="action" value="<?php echo esc_attr( \CafePresso\CafeCore\Frontend\Reservations::ACTION ); ?>">
			<?php wp_nonce_field( (string) $data['nonce_action'] ); ?>

			<div class="cafecore-field cafecore-reservations__party">
				<label class="cafecore-field__label" for="cafecore-party-size"><?php esc_html_e( 'How many guests?', 'cafepresso' ); ?></label>
				<select class="cafecore-field__input" id="cafecore-party-size" name="cafecore_party_size" data-cafecore-party>
					<?php foreach ( (array) $data['parties'] as $cafecore_n ) : ?>
						<option value="<?php echo esc_attr( (string) $cafecore_n ); ?>"<?php selected( (int) $cafecore_n, $cafecore_party ); ?>><?php echo esc_html( (string) $cafecore_n ); ?></option>
					<?php endforeach; ?>
				</select>
			</div>

			<fieldset class="cafecore-reservations__days">
				<legend class="cafecore-field__label"><?php esc_html_e( 'Which day?', 'cafepresso' ); ?></legend>
				<div class="cafecore-reservations__day-list" role="radiogroup">
					<?php
					foreach ( (array) $data['days'] as $cafecore_day ) :
						$cafecore_is_current = (string) $cafecore_day['date'] === (string) $data['date'];
						$cafecore_class     = '';

						if ( ! empty( $cafecore_day['closed'] ) ) {
							$cafecore_class .= ' cafecore-day--closed';
						}

						if ( $cafecore_is_current ) {
							$cafecore_class .= ' cafecore-day--current';
						}
						?>
						<label class="cafecore-day<?php echo esc_attr( $cafecore_class ); ?>">
							<input
								type="radio"
								name="cafecore_date"
								value="<?php echo esc_attr( (string) $cafecore_day['date'] ); ?>"
								data-cafecore-day
								<?php checked( $cafecore_is_current ); ?>
								<?php disabled( ! empty( $cafecore_day['closed'] ) ); ?>
							>
							<span class="cafecore-day__weekday"><?php echo esc_html( ! empty( $cafecore_day['today'] ) ? __( 'Today', 'cafepresso' ) : (string) $cafecore_day['weekday'] ); ?></span>
							<span class="cafecore-day__date"><?php echo esc_html( (string) $cafecore_day['label'] ); ?></span>
						</label>
					<?php endforeach; ?>
				</div>
			</fieldset>

			<fieldset class="cafecore-reservations__slots">
				<legend class="cafecore-field__label"><?php esc_html_e( 'What time?', 'cafepresso' ); ?></legend>

				<?php if ( $cafecore_slots ) : ?>
					<div class="cafecore-reservations__slot-list" role="radiogroup">
						<?php foreach ( $cafecore_slots as $cafecore_slot ) : ?>
							<label class="cafecore-slot<?php echo ! empty( $cafecore_slot['disabled'] ) ? ' cafecore-slot--full' : ''; ?>">
								<input
									type="radio"
									name="cafecore_time"
									value="<?php echo esc_attr( (string) $cafecore_slot['time'] ); ?>"
									data-cafecore-slot
									data-tables="<?php echo esc_attr( implode( ',', array_map( 'intval', (array) $cafecore_slot['tables'] ) ) ); ?>"
									data-left="<?php echo esc_attr( (string) $cafecore_slot['left'] ); ?>"
									<?php disabled( ! empty( $cafecore_slot['disabled'] ) ); ?>
									required
								>
								<span class="cafecore-slot__time"><?php echo esc_html( (string) $cafecore_slot['label'] ); ?></span>
								<?php if ( ! empty( $cafecore_slot['disabled'] ) ) : ?>
									<span class="cafecore-slot__note"><?php esc_html_e( 'Full', 'cafepresso' ); ?></span>
								<?php elseif ( (int) $cafecore_slot['show_left'] > 0 ) : ?>
									<span class="cafecore-slot__note"><?php echo esc_html( sprintf( /* translators: %d: seats left. */ _n( '%d seat left', '%d seats left', (int) $cafecore_slot['show_left'], 'cafepresso' ), (int) $cafecore_slot['show_left'] ) ); ?></span>
								<?php endif; ?>
							</label>
						<?php endforeach; ?>
					</div>
				<?php elseif ( empty( $data['open'] ) ) : ?>
					<p class="cafecore-reservations__empty"><?php esc_html_e( 'We are closed on that day. Please choose another day.', 'cafepresso' ); ?></p>
				<?php else : ?>
					<p class="cafecore-reservations__empty"><?php esc_html_e( 'No table is free at this size on that day. Try another day, or give us a call.', 'cafepresso' ); ?></p>
				<?php endif; ?>
			</fieldset>

			<?php if ( ! empty( $data['table_choice'] ) ) : ?>
				<div class="cafecore-field cafecore-reservations__table">
					<label class="cafecore-field__label" for="cafecore-table-id"><?php esc_html_e( 'Table (optional)', 'cafepresso' ); ?></label>
					<select class="cafecore-field__input" id="cafecore-table-id" name="cafecore_table_id" data-cafecore-table>
						<option value="0"><?php esc_html_e( 'Any table', 'cafepresso' ); ?></option>
						<?php foreach ( $cafecore_tables as $cafecore_table ) : ?>
							<option value="<?php echo esc_attr( (string) $cafecore_table['id'] ); ?>" data-capacity="<?php echo esc_attr( (string) $cafecore_table['capacity'] ); ?>"<?php selected( (int) $cafecore_table['id'], isset( $data['table_id'] ) ? (int) $data['table_id'] : 0 ); ?>>
								<?php
								printf(
									/* translators: 1: table name, 2: seats. */
									esc_html__( '%1$s — %2$d seats', 'cafepresso' ),
									esc_html( (string) $cafecore_table['name'] ),
									(int) $cafecore_table['capacity']
								);
								?>
							</option>
						<?php endforeach; ?>
					</select>
				</div>
			<?php endif; ?>

			<div class="cafecore-reservations__details">
				<div class="cafecore-field">
					<label class="cafecore-field__label" for="cafecore-res-name"><?php esc_html_e( 'Your name', 'cafepresso' ); ?></label>
					<input class="cafecore-field__input" type="text" id="cafecore-res-name" name="cafecore_name" required autocomplete="name" maxlength="120">
				</div>
				<div class="cafecore-field">
					<label class="cafecore-field__label" for="cafecore-res-phone"><?php esc_html_e( 'Phone number', 'cafepresso' ); ?></label>
					<input class="cafecore-field__input" type="tel" id="cafecore-res-phone" name="cafecore_phone" required autocomplete="tel" inputmode="tel" maxlength="32" dir="ltr">
				</div>
				<div class="cafecore-field">
					<label class="cafecore-field__label" for="cafecore-res-email"><?php esc_html_e( 'Email (optional)', 'cafepresso' ); ?></label>
					<input class="cafecore-field__input" type="email" id="cafecore-res-email" name="cafecore_email" autocomplete="email" maxlength="190" dir="ltr">
				</div>
				<div class="cafecore-field cafecore-field--wide">
					<label class="cafecore-field__label" for="cafecore-res-notes"><?php esc_html_e( 'Anything we should know? (optional)', 'cafepresso' ); ?></label>
					<textarea class="cafecore-field__input" id="cafecore-res-notes" name="cafecore_notes" rows="3" maxlength="500" placeholder="<?php esc_attr_e( 'Birthday, pram, high chair, allergies…', 'cafepresso' ); ?>"></textarea>
				</div>
			</div>

			<p class="cafecore-reservations__terms"><?php echo esc_html( (string) $data['terms'] ); ?></p>

			<button type="submit" class="cafecore-button cafecore-reservations__submit">
				<?php echo esc_html( ! empty( $data['requires_approval'] ) ? __( 'Request a table', 'cafepresso' ) : __( 'Book a table', 'cafepresso' ) ); ?>
			</button>
		</form>
	<?php endif; ?>
</div>
