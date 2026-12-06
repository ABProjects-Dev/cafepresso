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

	/** How long a write lock is honoured before it is treated as abandoned. */
	const LOCK_TTL = 10;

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

		// Read-modify-write of one option: without a lock two requests that
		// fail at the same moment each read the queue before the other wrote
		// it, and one of the two messages was never retried.
		$lock = self::lock();

		try {
			$queue = self::prune( self::read() );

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
		} finally {
			self::unlock( $lock );
		}
	}

	/**
	 * Drops an entry (after success, after the last attempt, or on demand).
	 *
	 * @param int $log_id Log row id.
	 * @return void
	 */
	public static function forget( int $log_id ): void {
		$lock = self::lock();

		try {
			$queue = self::prune( self::read() );

			unset( $queue[ $log_id ] );

			update_option( self::OPTION, $queue, false );
		} finally {
			self::unlock( $lock );
		}
	}

	/**
	 * The queue, minus expired entries.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function queue(): array {
		$stored = self::read();
		$out    = self::prune( $stored );

		if ( count( $out ) === count( $stored ) ) {
			return $out;
		}

		// Something expired. An expired entry holds a guest's message, and
		// nothing else would ever remove it once the failures stop — so the
		// pruned queue is written back, under the lock.
		$lock = self::lock();

		try {
			$stored = self::read();
			$out    = self::prune( $stored );

			if ( count( $out ) !== count( $stored ) ) {
				update_option( self::OPTION, $out, false );
			}
		} finally {
			self::unlock( $lock );
		}

		return $out;
	}

	/**
	 * The stored queue as it is, expired entries and all.
	 *
	 * @return array<int|string,mixed>
	 */
	private static function read(): array {
		$stored = get_option( self::OPTION, array() );

		return is_array( $stored ) ? $stored : array();
	}

	/**
	 * The stored queue without the entries that are too old to send.
	 *
	 * @param array<int|string,mixed> $stored Stored queue.
	 * @return array<int,array<string,mixed>>
	 */
	private static function prune( array $stored ): array {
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
	 * Takes the write lock.
	 *
	 * `add_option()` is atomic in MySQL — the unique key on the option name
	 * means the second caller gets false — which is exactly what a lock needs.
	 *
	 * @return string Lock key, '' when it could not be taken.
	 */
	private static function lock(): string {
		if ( ! function_exists( 'add_option' ) ) {
			return '';
		}

		$key = self::OPTION . '_lock';

		if ( add_option( $key, time(), '', false ) ) {
			return $key;
		}

		$since = (int) get_option( $key, 0 );

		// A request that died holding the lock must not wedge the queue.
		if ( $since > 0 && ( time() - $since ) > self::LOCK_TTL ) {
			delete_option( $key );

			return add_option( $key, time(), '', false ) ? $key : '';
		}

		return '';
	}

	/**
	 * Releases the write lock.
	 *
	 * A caller that could not take the lock still writes: the queue is a
	 * best-effort retry, and losing an entry is no worse than never queueing.
	 *
	 * @param string $key Lock key.
	 * @return void
	 */
	private static function unlock( string $key ): void {
		if ( '' !== $key && function_exists( 'delete_option' ) ) {
			delete_option( $key );
		}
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
