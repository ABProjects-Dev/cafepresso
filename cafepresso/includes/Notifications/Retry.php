<?php
/**
 * Retry queue for failed sends.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\Notifications;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Holds the messages that failed, so cron can try them again.
 *
 * The log stores a hash of the payload, not the payload, because a log with guests'
 * phone numbers and messages in it is a privacy problem. That means a retry cannot
 * be rebuilt from the log row — so the *queued* messages live here, in a
 * short-lived option, and are deleted the moment they succeed or run out of
 * attempts.
 *
 * The queue is deliberately small and short-lived:
 *
 *  - a message that is still worth sending five minutes later is worth sending;
 *    one that surfaces a day later is a confusing duplicate, so entries expire;
 *  - the queue never grows past `MAX_QUEUE`; when it is full the oldest entry is
 *    dropped, because the newest failure is the one the owner can still act on.
 */
final class Retry {

	/** Option holding the queue. */
	const OPTION = 'cafecore_notification_retry';

	/** How long an entry stays queued. */
	const TTL = 15 * MINUTE_IN_SECONDS;

	/** Most entries kept. */
	const MAX_QUEUE = 25;

	/**
	 * Queues a failed send.
	 *
	 * @param int   $log_id  Log row id.
	 * @param Event $event   Event.
	 * @param string $channel Channel slug.
	 * @return void
	 */
	public static function add( int $log_id, Event $event, string $channel ): void {
		if ( $log_id <= 0 ) {
			return;
		}

		$queue = self::queue();

		$queue[ $log_id ] = array(
			'log_id'   => $log_id,
			'channel'  => $channel,
			'event'    => self::export( $event ),
			'added_at' => time(),
		);

		if ( count( $queue ) > self::MAX_QUEUE ) {
			$queue = array_slice( $queue, -self::MAX_QUEUE, null, true );
		}

		update_option( self::OPTION, $queue, false );
	}

	/**
	 * Drops an entry (after success, after the last attempt, or on demand).
	 *
	 * @param int $log_id Log row id.
	 * @return void
	 */
	public static function forget( int $log_id ): void {
		$queue = self::queue();

		unset( $queue[ $log_id ] );

		update_option( self::OPTION, $queue, false );
	}

	/**
	 * The queue, minus expired entries.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function queue(): array {
		$stored = get_option( self::OPTION, array() );

		if ( ! is_array( $stored ) ) {
			return array();
		}

		$cutoff = time() - self::TTL;
		$out    = array();

		foreach ( $stored as $key => $entry ) {
			if ( ! is_array( $entry ) || empty( $entry['added_at'] ) || empty( $entry['event'] ) ) {
				continue;
			}

			if ( (int) $entry['added_at'] < $cutoff ) {
				continue;
			}

			$out[ (int) $key ] = $entry;
		}

		return $out;
	}

	/**
	 * Rebuilds an event from its stored form.
	 *
	 * @param array<string,mixed> $entry Queue entry.
	 * @return Event|null
	 */
	public static function event( array $entry ): ?Event {
		$data = isset( $entry['event'] ) ? (array) $entry['event'] : array();

		if ( empty( $data['key'] ) ) {
			return null;
		}

		return new Event(
			(string) $data['key'],
			(string) ( $data['audience'] ?? Event::AUDIENCE_ADMIN ),
			(string) ( $data['subject'] ?? '' ),
			(string) ( $data['body'] ?? '' ),
			(array) ( $data['recipient'] ?? array() ),
			(array) ( $data['links'] ?? array() ),
			(array) ( $data['context'] ?? array() )
		);
	}

	/**
	 * Runs one retry pass.
	 *
	 * @return array{sent:int,still_queued:int,exhausted:int}
	 */
	public static function run(): array {
		$dispatcher = new Dispatcher();
		$channels   = $dispatcher->channels();
		$summary    = array(
			'sent'         => 0,
			'still_queued' => 0,
			'exhausted'    => 0,
		);

		foreach ( self::queue() as $log_id => $entry ) {
			$row = Log::find( (int) $log_id );

			if ( null === $row ) {
				self::forget( (int) $log_id );
				continue;
			}

			if ( Log::STATUS_SENT === $row['status'] || Log::STATUS_FAILED === $row['status'] ) {
				self::forget( (int) $log_id );
				continue;
			}

			if ( $row['attempts'] >= Log::MAX_ATTEMPTS ) {
				self::forget( (int) $log_id );
				++$summary['exhausted'];
				continue;
			}

			$event   = self::event( $entry );
			$channel = $channels[ (string) ( $entry['channel'] ?? '' ) ] ?? null;

			if ( null === $event || null === $channel ) {
				self::forget( (int) $log_id );
				continue;
			}

			$result = $channel->send( $event );

			if ( ! empty( $result['ok'] ) ) {
				Log::finish( (int) $log_id, true );
				self::forget( (int) $log_id );
				++$summary['sent'];
				continue;
			}

			Log::finish( (int) $log_id, false, (string) ( $result['error'] ?? '' ) );

			if ( (int) $row['attempts'] + 1 >= Log::MAX_ATTEMPTS ) {
				self::forget( (int) $log_id );
				++$summary['exhausted'];
				continue;
			}

			++$summary['still_queued'];
		}

		return $summary;
	}

	/**
	 * Empties the queue (used by tests and by "retry now" when the log says the
	 * row is already settled).
	 *
	 * @return void
	 */
	public static function clear(): void {
		delete_option( self::OPTION );
	}

	/**
	 * Event → plain array.
	 *
	 * @param Event $event Event.
	 * @return array<string,mixed>
	 */
	private static function export( Event $event ): array {
		return array(
			'key'       => $event->key(),
			'audience'  => $event->audience(),
			'subject'   => $event->subject(),
			'body'      => $event->body(),
			'recipient' => array(
				'name'  => $event->name(),
				'email' => $event->email(),
				'phone' => $event->phone(),
			),
			'links'     => $event->links(),
			'context'   => $event->context(),
		);
	}
}
