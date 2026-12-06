<?php
/**
 * Notification log screen.
 *
 * @package CafePresso\CafeCore
 *
 * @var array<string,array{label:string,enabled:bool,ready:bool,reason:string}> $channels Channel status.
 * @var array<int,array<string,mixed>> $log        Recent rows.
 * @var array<string,int>              $counts     sent/failed/queued totals.
 * @var array<int,array<string,mixed>> $notices    Undismissed admin notices.
 * @var int                            $pending    Queued retries.
 * @var array<string,mixed>            $test       Last test result.
 * @var array<string,int>              $retry      Last retry pass summary.
 * @var string                         $nonce      Nonce action.
 * @var string                         $action_url admin-post.php URL.
 * @var string                         $settings_url Notification settings tab.
 * @var bool                           $tested     Just ran a test.
 * @var bool                           $retried    Just ran a retry pass.
 * @var bool                           $deleted    Just deleted a row.
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$cafecore_status_labels = array(
	'sent'    => __( 'Sent', 'cafepresso' ),
	'queued'  => __( 'Queued for retry', 'cafepresso' ),
	'failed'  => __( 'Failed', 'cafepresso' ),
	'skipped' => __( 'Not sent', 'cafepresso' ),
);

// Each state gets one colour class, so the table reads at a glance.
$cafecore_status_class = array(
	'sent'    => 'ok',
	'queued'  => 'warn',
	'failed'  => 'bad',
	'skipped' => 'muted',
);

$cafecore_event_labels = array(
	'order_new'             => __( 'New order', 'cafepresso' ),
	'order_status'          => __( 'Order status', 'cafepresso' ),
	'reservation_new'       => __( 'New reservation', 'cafepresso' ),
	'reservation_confirmed' => __( 'Reservation confirmed', 'cafepresso' ),
	'reservation_cancelled' => __( 'Reservation cancelled', 'cafepresso' ),
	'contact_message'       => __( 'Contact message', 'cafepresso' ),
);
?>
<div class="wrap cafecore-admin cafecore-notifications">
	<h1><?php esc_html_e( 'Notifications', 'cafepresso' ); ?></h1>

	<?php if ( $tested ) : ?>
		<div class="notice notice-info is-dismissible">
			<p>
				<?php
				$cafecore_sent = (int) ( $test['sent'] ?? 0 );

				printf(
					/* translators: %d: number of channels that accepted the test. */
					esc_html( _n( '%d channel accepted the test message.', '%d channels accepted the test message.', $cafecore_sent, 'cafepresso' ) ),
					(int) $cafecore_sent
				);
				?>
			</p>
			<?php if ( ! empty( $test['failed'] ) ) : ?>
				<ul>
					<?php foreach ( (array) $test['failed'] as $cafecore_error ) : ?>
						<li><?php echo esc_html( (string) $cafecore_error ); ?></li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		</div>
	<?php endif; ?>

	<?php if ( $retried ) : ?>
		<div class="notice notice-info is-dismissible">
			<p>
				<?php
				printf(
					/* translators: 1: sent, 2: still queued, 3: given up. */
					esc_html__( 'Retry pass: %1$d sent, %2$d still queued, %3$d given up.', 'cafepresso' ),
					(int) ( $retry['sent'] ?? 0 ),
					(int) ( $retry['still_queued'] ?? 0 ),
					(int) ( $retry['exhausted'] ?? 0 )
				);
				?>
			</p>
		</div>
	<?php endif; ?>

	<?php if ( $deleted ) : ?>
		<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'The entry was removed from the log.', 'cafepresso' ); ?></p></div>
	<?php endif; ?>

	<h2 class="cafecore-section-title"><?php esc_html_e( 'Channels', 'cafepresso' ); ?></h2>
	<table class="widefat striped cafecore-notify-channels">
		<thead>
			<tr>
				<th scope="col"><?php esc_html_e( 'Channel', 'cafepresso' ); ?></th>
				<th scope="col"><?php esc_html_e( 'State', 'cafepresso' ); ?></th>
				<th scope="col"><?php esc_html_e( 'What to fix', 'cafepresso' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php foreach ( $channels as $cafecore_slug => $cafecore_channel ) : ?>
				<tr>
					<th scope="row"><?php echo esc_html( (string) $cafecore_channel['label'] ); ?></th>
					<td>
						<?php if ( ! $cafecore_channel['enabled'] ) : ?>
							<span class="cafecore-pill cafecore-pill--muted"><?php esc_html_e( 'Off', 'cafepresso' ); ?></span>
						<?php elseif ( $cafecore_channel['ready'] ) : ?>
							<span class="cafecore-pill cafecore-pill--ok"><?php esc_html_e( 'Ready', 'cafepresso' ); ?></span>
						<?php else : ?>
							<span class="cafecore-pill cafecore-pill--warn"><?php esc_html_e( 'Needs configuration', 'cafepresso' ); ?></span>
						<?php endif; ?>
					</td>
					<td>
						<?php if ( $cafecore_channel['enabled'] && ! $cafecore_channel['ready'] ) : ?>
							<?php echo esc_html( (string) $cafecore_channel['reason'] ); ?>
							<a href="<?php echo esc_url( (string) $settings_url ); ?>"><?php esc_html_e( 'Open settings', 'cafepresso' ); ?></a>
						<?php elseif ( ! $cafecore_channel['enabled'] ) : ?>
							<a href="<?php echo esc_url( (string) $settings_url ); ?>"><?php esc_html_e( 'Turn it on', 'cafepresso' ); ?></a>
						<?php else : ?>
							<span class="description"><?php esc_html_e( 'Nothing to fix.', 'cafepresso' ); ?></span>
						<?php endif; ?>
					</td>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>

	<h2 class="cafecore-section-title"><?php esc_html_e( 'Send a test', 'cafepresso' ); ?></h2>
	<form method="post" action="<?php echo esc_url( (string) $action_url ); ?>" class="cafecore-notify-test">
		<input type="hidden" name="action" value="cafecore_notification_test" />
		<?php wp_nonce_field( (string) $nonce ); ?>
		<p>
			<label for="cafecore-test-email"><?php esc_html_e( 'Where should the test email go?', 'cafepresso' ); ?></label>
			<input type="email" id="cafecore-test-email" name="test_email" class="regular-text" dir="ltr"
				value="<?php echo esc_attr( (string) get_option( 'admin_email', '' ) ); ?>" />
		</p>
		<p class="description">
			<?php esc_html_e( 'Every channel that is on gets one message. The admin notice appears at the top of this page; email goes through your site mail; SMS and WhatsApp only work when they have a provider and a key.', 'cafepresso' ); ?>
		</p>
		<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Send test', 'cafepresso' ); ?></button></p>
	</form>

	<?php if ( $notices ) : ?>
		<h2 class="cafecore-section-title"><?php esc_html_e( 'Waiting for you', 'cafepresso' ); ?></h2>
		<ul class="cafecore-notify-list" role="list">
			<?php foreach ( $notices as $cafecore_notice ) : ?>
				<li class="cafecore-notify-item">
					<div>
						<strong><?php echo esc_html( (string) ( $cafecore_notice['subject'] ?? '' ) ); ?></strong>
						<p><?php echo nl2br( esc_html( (string) ( $cafecore_notice['body'] ?? '' ) ) ); ?></p>
						<?php foreach ( (array) ( $cafecore_notice['links'] ?? array() ) as $cafecore_label => $cafecore_link ) : ?>
							<?php if ( '' === (string) $cafecore_link ) : ?>
								<?php continue; ?>
							<?php endif; ?>
							<a class="cafecore-notify-link" href="<?php echo esc_url( (string) $cafecore_link ); ?>"><?php echo esc_html( (string) $cafecore_label ); ?></a>
						<?php endforeach; ?>
					</div>
					<form method="post" action="<?php echo esc_url( (string) $action_url ); ?>">
						<input type="hidden" name="action" value="cafecore_notification_dismiss" />
						<input type="hidden" name="notice_id" value="<?php echo esc_attr( (string) ( $cafecore_notice['id'] ?? '' ) ); ?>" />
						<?php wp_nonce_field( (string) $nonce ); ?>
						<button type="submit" class="button-link"><?php esc_html_e( 'Dismiss', 'cafepresso' ); ?></button>
					</form>
				</li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>

	<h2 class="cafecore-section-title">
		<?php esc_html_e( 'Recent sends', 'cafepresso' ); ?>
		<span class="cafecore-notify-counts">
			<?php
			printf(
				/* translators: 1: sent, 2: failed, 3: queued. */
				esc_html__( 'sent %1$d · failed %2$d · queued %3$d', 'cafepresso' ),
				(int) ( $counts['sent'] ?? 0 ),
				(int) ( $counts['failed'] ?? 0 ),
				(int) ( $counts['queued'] ?? 0 )
			);
			?>
		</span>
	</h2>

	<?php if ( $pending > 0 ) : ?>
		<form method="post" action="<?php echo esc_url( (string) $action_url ); ?>" class="cafecore-notify-retry">
			<input type="hidden" name="action" value="cafecore_notification_retry" />
			<?php wp_nonce_field( (string) $nonce ); ?>
			<p>
				<?php
				printf(
					/* translators: %d: number of queued messages. */
					esc_html( _n( '%d message is waiting to be retried.', '%d messages are waiting to be retried.', $pending, 'cafepresso' ) ),
					(int) $pending
				);
				?>
				<button type="submit" class="button"><?php esc_html_e( 'Retry now', 'cafepresso' ); ?></button>
			</p>
		</form>
	<?php endif; ?>

	<table class="widefat striped cafecore-notify-log">
		<thead>
			<tr>
				<th scope="col"><?php esc_html_e( 'When', 'cafepresso' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Event', 'cafepresso' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Channel', 'cafepresso' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Recipient', 'cafepresso' ); ?></th>
				<th scope="col"><?php esc_html_e( 'State', 'cafepresso' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Why', 'cafepresso' ); ?></th>
				<th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'cafepresso' ); ?></span></th>
			</tr>
		</thead>
		<tbody>
			<?php if ( ! $log ) : ?>
				<tr><td colspan="7"><?php esc_html_e( 'Nothing has been sent yet.', 'cafepresso' ); ?></td></tr>
			<?php endif; ?>
			<?php foreach ( $log as $cafecore_row ) : ?>
				<tr>
					<td>
						<?php
						echo esc_html(
							$cafecore_row['created'] > 0
								? (string) ( function_exists( 'wp_date' ) ? wp_date( 'Y-m-d H:i', (int) $cafecore_row['created'] ) : gmdate( 'Y-m-d H:i', (int) $cafecore_row['created'] ) )
								: '—'
						);
						?>
					</td>
					<td><?php echo esc_html( (string) ( $cafecore_event_labels[ $cafecore_row['event'] ] ?? $cafecore_row['event'] ) ); ?></td>
					<td><?php echo esc_html( (string) ( $channels[ $cafecore_row['channel'] ]['label'] ?? $cafecore_row['channel'] ) ); ?></td>
					<td dir="ltr" class="dir-ltr"><?php echo esc_html( (string) $cafecore_row['recipient'] ); ?></td>
					<td>
						<span class="cafecore-pill cafecore-pill--<?php echo esc_attr( $cafecore_status_class[ $cafecore_row['status'] ] ?? 'muted' ); ?>">
							<?php echo esc_html( (string) ( $cafecore_status_labels[ $cafecore_row['status'] ] ?? $cafecore_row['status'] ) ); ?>
						</span>
						<?php if ( $cafecore_row['attempts'] > 0 ) : ?>
							<span class="description">
								<?php
								printf(
									/* translators: %d: attempts. */
									esc_html__( '(%d attempts)', 'cafepresso' ),
									(int) $cafecore_row['attempts']
								);
								?>
							</span>
						<?php endif; ?>
					</td>
					<td><?php echo esc_html( (string) $cafecore_row['error'] ); ?></td>
					<td>
						<form method="post" action="<?php echo esc_url( (string) $action_url ); ?>">
							<input type="hidden" name="action" value="cafecore_notification_delete" />
							<input type="hidden" name="log_id" value="<?php echo esc_attr( (string) $cafecore_row['id'] ); ?>" />
							<?php wp_nonce_field( (string) $nonce ); ?>
							<button type="submit" class="button-link button-link-delete"><?php esc_html_e( 'Remove', 'cafepresso' ); ?></button>
						</form>
					</td>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>

	<p class="cafecore-notify-footer">
		<a href="<?php echo esc_url( (string) $settings_url ); ?>"><?php esc_html_e( 'Notification settings', 'cafepresso' ); ?></a>
	</p>
</div>
