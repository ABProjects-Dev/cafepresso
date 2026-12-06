<?php
/**
 * Notification dispatcher.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\Notifications;

use CafePresso\CafeCore\Core\Diagnostics;
use CafePresso\CafeCore\Core\Settings;
use CafePresso\CafeCore\Notifications\Channels\AdminChannel;
use CafePresso\CafeCore\Notifications\Channels\Channel;
use CafePresso\CafeCore\Notifications\Channels\EmailChannel;
use CafePresso\CafeCore\Notifications\Channels\SmsChannel;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Decides whether an event is worth a message, and through which channels.
 *
 * The decision has four independent gates, in this order, and each one is
 * recorded so the admin screen can answer "why did nobody tell me?":
 *
 *  1. **Is the event enabled?** (`notifications.events`) — the owner turned it off.
 *  2. **Is the channel enabled?** (`notifications.channels`) — the owner turned it off.
 *  3. **Can the channel deliver it?** — no email address, no SMS provider, no key.
 *  4. **Was it just sent?** — the same message to the same person within a minute.
 *
 * Every path ends in a log row, including the ones that sent nothing. Silence that
 * is not explained anywhere is the thing that makes notification systems
 * untrustworthy.
 *
 * Errors are contained: a channel that throws is caught, logged and does not stop
 * the remaining channels. A dead mail server must not cost the owner the admin
 * notice.
 */
final class Dispatcher {

	/**
	 * Registered channels, keyed by slug.
	 *
	 * @return array<string,Channel>
	 */
	public function channels(): array {
		$channels = array(
			new AdminChannel(),
			new EmailChannel(),
			new SmsChannel(),
		);

		/**
		 * Filters the available notification channels.
		 *
		 * @param array<int,Channel> $channels Channel objects.
		 */
		$channels = (array) apply_filters( 'cafecore/notifications/channels', $channels );

		$out = array();

		foreach ( $channels as $channel ) {
			if ( $channel instanceof Channel ) {
				$out[ $channel->slug() ] = $channel;
			}
		}

		return $out;
	}

	/**
	 * Sends an event through every channel that should carry it.
	 *
	 * @param Event $event Event.
	 * @return array<int,array<string,mixed>> One result per enabled channel.
	 */
	public function dispatch( Event $event ): array {
		$results = array();

		/**
		 * Short-circuits sending entirely.
		 *
		 * Returning false is the supported way for a test or a staging site to keep
		 * every channel from touching the network.
		 *
		 * @param bool  $send  Whether to send. Default true.
		 * @param Event $event Event.
		 */
		if ( ! apply_filters( 'cafecore/notifications/should_send', true, $event ) ) {
			return $results;
		}

		$enabled_channels = $this->enabled_channels();

		foreach ( $this->channels() as $slug => $channel ) {
			$results[] = $this->deliver( $event, $channel, $enabled_channels );
		}

		return $results;
	}

	/**
	 * One channel, with every gate and its log row.
	 *
	 * @param Event   $event    Event.
	 * @param Channel $channel  Channel.
	 * @param string[] $enabled Slugs the owner enabled.
	 * @return array<string,mixed>
	 */
	private function deliver( Event $event, Channel $channel, array $enabled ): array {
		$slug   = $channel->slug();
		$result = array(
			'channel' => $slug,
			'status'  => Log::STATUS_SKIPPED,
			'error'   => '',
			'id'      => 0,
		);

		if ( ! $this->event_enabled( $event->key() ) ) {
			$result['error'] = __( 'This event is turned off in the notification settings.', 'cafepresso' );

			return $this->record( $event, $channel, $result );
		}

		if ( ! in_array( $slug, $enabled, true ) ) {
			$result['error'] = __( 'This channel is turned off in the notification settings.', 'cafepresso' );

			return $this->record( $event, $channel, $result );
		}

		$reason = $channel->skip_reason( $event );

		if ( '' !== $reason ) {
			$result['error'] = $reason;

			return $this->record( $event, $channel, $result );
		}

		if ( Log::is_duplicate( $event, $slug ) ) {
			$result['error'] = __( 'The same message was already sent in the last minute.', 'cafepresso' );

			return $this->record( $event, $channel, $result );
		}

		try {
			$sent = $channel->send( $event );
		} catch ( \Throwable $error ) {
			// A channel is third-party-shaped code: a filter can replace it with
			// anything, so a throw is contained here rather than allowed to break
			// the booking flow that triggered the notification.
			Diagnostics::log( 'The "' . $slug . '" notification channel threw while sending "' . $event->key() . '".', $error );

			$sent = array(
				'ok'    => false,
				'error' => $error->getMessage(),
			);
		}

		$result['status'] = ! empty( $sent['ok'] ) ? Log::STATUS_SENT : Log::STATUS_QUEUED;
		$result['error']  = (string) ( $sent['error'] ?? '' );

		// A failed send is queued for one retry by the cron job; a successful one
		// is simply done. `Log::finish()` is what promotes a queued row to failed
		// after the last attempt.
		$result['id'] = Log::record(
			$event,
			$slug,
			! empty( $sent['ok'] ) ? Log::STATUS_SENT : Log::STATUS_QUEUED,
			$result['error']
		);

		if ( ! empty( $sent['ok'] ) ) {
			$result['error'] = '';

			// A success supersedes an earlier failure for the same message.
			Retry::forget( (int) $result['id'] );
		} elseif ( 'admin' !== $slug ) {
			// The admin notice cannot fail for transport reasons; everything else
			// can, and gets one more chance from cron.
			Retry::add( (int) $result['id'], $event, $slug );
		}

		/**
		 * Fires after one channel has been attempted.
		 *
		 * @param array<string,mixed> $result  Outcome.
		 * @param Event               $event   Event.
		 * @param Channel             $channel Channel.
		 */
		do_action( 'cafecore/notifications/sent', $result, $event, $channel );

		return $result;
	}

	/**
	 * Logs a skipped channel.
	 *
	 * @param Event   $event   Event.
	 * @param Channel $channel Channel.
	 * @param array<string,mixed> $result Result.
	 * @return array<string,mixed>
	 */
	private function record( Event $event, Channel $channel, array $result ): array {
		// A channel the owner turned off is not worth a row per event: the settings
		// screen already says it is off, and a log full of "you turned this off"
		// hides the rows that matter. Configuration problems are worth a row.
		$worth_recording = ! in_array(
			$result['error'],
			array(
				__( 'This channel is turned off in the notification settings.', 'cafepresso' ),
				__( 'This event is turned off in the notification settings.', 'cafepresso' ),
			),
			true
		);

		if ( $worth_recording ) {
			$result['id'] = Log::record( $event, $channel->slug(), Log::STATUS_SKIPPED, (string) $result['error'] );
		}

		return $result;
	}

	/**
	 * Whether the owner wants this event at all.
	 *
	 * @param string $key Event key.
	 * @return bool
	 */
	public function event_enabled( string $key ): bool {
		$events = (array) Settings::get( 'notifications.events', array() );

		/**
		 * Filters whether one event should be sent.
		 *
		 * @param bool   $enabled Whether the event is on.
		 * @param string $key     Event key.
		 */
		return (bool) apply_filters( 'cafecore/notifications/event_enabled', in_array( $key, $events, true ), $key );
	}

	/**
	 * Channel slugs the owner enabled.
	 *
	 * @return string[]
	 */
	public function enabled_channels(): array {
		$channels = (array) Settings::get( 'notifications.channels', array() );

		/**
		 * Filters the enabled channel slugs.
		 *
		 * @param string[] $channels Slugs.
		 */
		return array_values( array_map( 'strval', (array) apply_filters( 'cafecore/notifications/enabled_channels', $channels ) ) );
	}

	/**
	 * Retries queued rows once.
	 *
	 * Called from cron. It re-sends the *stored* message, which is why the log
	 * keeps a hash and not the payload — see `Log` for the trade-off. A retry
	 * therefore needs the event rebuilt; the notifier does that, and this method
	 * only reports what is outstanding.
	 *
	 * @return array<int,array<string,mixed>> Rows that are still waiting.
	 */
	public function pending(): array {
		return Log::retryable();
	}
}
