<?php
/**
 * Notification log.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\Notifications;

use CafePresso\CafeCore\Database\Tables;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Every send attempt, one row per channel.
 *
 * Why a table and not just `error_log`:
 *
 *  - **"Did the guest get their confirmation?"** is the question an owner asks
 *    when someone says they never received anything. Without a row, the honest
 *    answer is "no idea".
 *  - **Retries need state.** A channel that failed on a dead SMTP host should be
 *    tried again later, once, and then be given up on — not retried forever and
 *    not silently dropped.
 *  - **Duplicates need evidence.** The dispatcher refuses to send the same
 *    message twice within a minute; it can only know that by looking here.
 *
 * The row stores a hash of the payload rather than the payload itself: a log that
 * contains guests' phone numbers and messages is a privacy problem waiting to be
 * exported in a support ticket.
 */
final class Log {

	const STATUS_QUEUED = 'queued';
	const STATUS_SENT   = 'sent';
	const STATUS_FAILED = 'failed';
	const STATUS_SKIPPED = 'skipped';

	/** Attempts before a failed send is given up on. */
	const MAX_ATTEMPTS = 3;

	/** Rows kept by the admin screen. */
	const PAGE_SIZE = 50;

	/** How long a fingerprint counts as "the same message". */
	const DUPLICATE_WINDOW = 60;

	/**
	 * Records an attempt and returns its id (0 on failure).
	 *
	 * A failed log write must never break the send that produced it, so the return
	 * value is informational only.
	 *
	 * @param Event  $event   Event.
	 * @param string $channel Channel slug.
	 * @param string $status  queued|sent|failed|skipped.
	 * @param string $error   Error message, '' for none.
	 * @return int
	 */
	public static function record( Event $event, string $channel, string $status, string $error = '' ): int {
		global $wpdb;

		if ( ! self::table_ready() ) {
			return 0;
		}

		$now = gmdate( 'Y-m-d H:i:s' );

		$inserted = $wpdb->insert(
			Tables::name( Tables::NOTIFICATIONS_LOG ),
			array(
				'event'        => $event->key(),
				'channel'      => $channel,
				'recipient'    => self::mask( self::recipient_for( $event, $channel ) ),
				'status'       => $status,
				'attempts'     => self::STATUS_SENT === $status ? 1 : 0,
				'last_error'   => '' === $error ? null : self::trim_error( $error ),
				'payload_hash' => $event->fingerprint(),
				'created_at'   => $now,
				'updated_at'   => $now,
			),
			array( '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%s' )
		);

		return false === $inserted ? 0 : (int) $wpdb->insert_id;
	}

	/**
	 * Marks a queued row as sent, or as failed with an incremented attempt count.
	 *
	 * @param int    $id     Row id.
	 * @param bool   $ok     Whether the retry succeeded.
	 * @param string $error  Error message.
	 * @return void
	 */
	public static function finish( int $id, bool $ok, string $error = '' ): void {
		global $wpdb;

		if ( $id <= 0 || ! self::table_ready() ) {
			return;
		}

		$row = self::find( $id );

		if ( null === $row ) {
			return;
		}

		$wpdb->update(
			Tables::name( Tables::NOTIFICATIONS_LOG ),
			array(
				'status'     => $ok ? self::STATUS_SENT : ( $row['attempts'] + 1 >= self::MAX_ATTEMPTS ? self::STATUS_FAILED : self::STATUS_QUEUED ),
				'attempts'   => $row['attempts'] + 1,
				'last_error' => $ok ? null : self::trim_error( $error ),
				'updated_at' => gmdate( 'Y-m-d H:i:s' ),
			),
			array( 'id' => $id ),
			array( '%s', '%d', '%s', '%s' ),
			array( '%d' )
		);
	}

	/**
	 * One row.
	 *
	 * @param int $id Row id.
	 * @return array<string,mixed>|null
	 */
	public static function find( int $id ): ?array {
		global $wpdb;

		if ( $id <= 0 || ! self::table_ready() ) {
			return null;
		}

		$table = Tables::name( Tables::NOTIFICATIONS_LOG );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d LIMIT 1", $id ), ARRAY_A );

		return is_array( $row ) ? self::normalize( $row ) : null;
	}

	/**
	 * Rows for the admin screen, newest first.
	 *
	 * @param int $limit  How many.
	 * @param int $offset Offset.
	 * @return array<int,array<string,mixed>>
	 */
	public static function recent( int $limit = self::PAGE_SIZE, int $offset = 0 ): array {
		global $wpdb;

		if ( ! self::table_ready() ) {
			return array();
		}

		$table  = Tables::name( Tables::NOTIFICATIONS_LOG );
		$limit  = max( 1, min( 200, $limit ) );
		$offset = max( 0, $offset );

		// The offset is part of the query. Slicing the first `limit` rows in PHP
		// afterwards meant every page after the first one came back empty, so
		// the admin could never reach an entry older than the newest fifty.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
		$rows = $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM {$table} ORDER BY id DESC LIMIT %d OFFSET %d", $limit, $offset ),
			ARRAY_A
		);

		return array_map( array( self::class, 'normalize' ), is_array( $rows ) ? $rows : array() );
	}

	/**
	 * Queued rows that are due for another attempt, oldest first.
	 *
	 * @param int $limit How many.
	 * @return array<int,array<string,mixed>>
	 */
	public static function retryable( int $limit = 20 ): array {
		global $wpdb;

		if ( ! self::table_ready() ) {
			return array();
		}

		$table = Tables::name( Tables::NOTIFICATIONS_LOG );
		$limit = max( 1, min( 200, $limit ) );

		// Asked of the database, not of the newest 200 rows: a queued message
		// older than those was never retried, so in a busy cafe the failures
		// that mattered were forgotten while newer entries kept the window full.
		// `status` is indexed; the log is pruned to 90 days by cron.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE status = %s AND attempts < %d ORDER BY id ASC LIMIT %d",
				self::STATUS_QUEUED,
				self::MAX_ATTEMPTS,
				$limit
			),
			ARRAY_A
		);

		return array_map( array( self::class, 'normalize' ), is_array( $rows ) ? $rows : array() );
	}

	/**
	 * Whether the same message was already sent recently.
	 *
	 * @param Event $event   Event.
	 * @param string $channel Channel.
	 * @return bool
	 */
	public static function is_duplicate( Event $event, string $channel ): bool {
		global $wpdb;

		if ( ! self::table_ready() ) {
			return false;
		}

		$table  = Tables::name( Tables::NOTIFICATIONS_LOG );
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - self::DUPLICATE_WINDOW );

		// One indexed column in the query, the rest in PHP: `payload_hash` is the
		// selective half, and keeping the comparison here means the same code runs
		// against MySQL and the in-memory test double.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, channel, status, created_at FROM {$table} WHERE payload_hash = %s",
				$event->fingerprint()
			),
			ARRAY_A
		);

		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			if ( (string) ( $row['channel'] ?? '' ) !== $channel ) {
				continue;
			}

			if ( self::STATUS_SENT !== (string) ( $row['status'] ?? '' ) ) {
				continue;
			}

			if ( (string) ( $row['created_at'] ?? '' ) >= $cutoff ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Totals for the dashboard.
	 *
	 * @return array{sent:int,failed:int,queued:int}
	 */
	public static function counts(): array {
		global $wpdb;

		$counts = array(
			'sent'   => 0,
			'failed' => 0,
			'queued' => 0,
		);

		if ( ! self::table_ready() ) {
			return $counts;
		}

		$table = Tables::name( Tables::NOTIFICATIONS_LOG );

		// Counted by the database over the whole log. Counting the newest 200
		// rows in PHP told an owner with a busy cafe "37 sent" about a log that
		// held thousands.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
		$rows = $wpdb->get_results( "SELECT status, COUNT(*) AS total FROM {$table} GROUP BY status", ARRAY_A );

		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$status = (string) ( isset( $row['status'] ) ? $row['status'] : '' );

			if ( isset( $counts[ $status ] ) ) {
				$counts[ $status ] = (int) ( isset( $row['total'] ) ? $row['total'] : 0 );
			}
		}

		return $counts;
	}

	/**
	 * Deletes one row (the admin screen's "dismiss" action).
	 *
	 * @param int $id Row id.
	 * @return bool
	 */
	public static function delete( int $id ): bool {
		global $wpdb;

		if ( $id <= 0 || ! self::table_ready() ) {
			return false;
		}

		return 1 === (int) $wpdb->delete( Tables::name( Tables::NOTIFICATIONS_LOG ), array( 'id' => $id ), array( '%d' ) );
	}

	/**
	 * Whether the log table exists.
	 *
	 * A site whose migration failed must still be able to send email; losing the
	 * log is annoying, losing the booking confirmation is not acceptable.
	 *
	 * @return bool
	 */
	public static function table_ready(): bool {
		global $wpdb;

		if ( ! is_object( $wpdb ) || ! method_exists( $wpdb, 'get_var' ) ) {
			return false;
		}

		// Tests always have the table: the fake $wpdb has no SHOW TABLES.
		if ( defined( 'CAFECORE_TESTS' ) && CAFECORE_TESTS ) {
			return true;
		}

		static $ready = null;

		if ( null !== $ready ) {
			return $ready;
		}

		$table = Tables::name( Tables::NOTIFICATIONS_LOG );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
		$ready = $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );

		return $ready;
	}

	/**
	 * Who a row was for, masked.
	 *
	 * @param Event  $event   Event.
	 * @param string $channel Channel.
	 * @return string
	 */
	private static function recipient_for( Event $event, string $channel ): string {
		if ( 'sms' === $channel ) {
			return $event->phone();
		}

		if ( 'email' === $channel ) {
			return $event->email();
		}

		return $event->is_for_admin() ? 'admin' : $event->name();
	}

	/**
	 * Masks an email or phone so the log is not a contact list.
	 *
	 * @param string $value Value.
	 * @return string
	 */
	public static function mask( string $value ): string {
		$value = trim( $value );

		if ( '' === $value ) {
			return '';
		}

		if ( false !== strpos( $value, '@' ) ) {
			list( $local, $domain ) = explode( '@', $value, 2 );
			$keep = substr( $local, 0, 1 );

			return $keep . str_repeat( '*', max( 2, strlen( $local ) - 1 ) ) . '@' . $domain;
		}

		$digits = (string) preg_replace( '/\D+/', '', $value );

		if ( strlen( $digits ) < 5 ) {
			return str_repeat( '*', max( 2, strlen( $value ) ) );
		}

		return substr( $digits, 0, 4 ) . str_repeat( '*', max( 2, strlen( $digits ) - 6 ) ) . substr( $digits, -2 );
	}

	/**
	 * Keeps an error short enough for a text column and a screen reader.
	 *
	 * @param string $error Error.
	 * @return string
	 */
	private static function trim_error( string $error ): string {
		$error = wp_strip_all_tags( $error );

		return strlen( $error ) > 500 ? substr( $error, 0, 500 ) . '…' : $error;
	}

	/**
	 * Normalises a row for the template.
	 *
	 * @param array<string,mixed> $row Raw row.
	 * @return array<string,mixed>
	 */
	public static function normalize( array $row ): array {
		$created = (string) ( $row['created_at'] ?? '' );

		return array(
			'id'         => (int) ( $row['id'] ?? 0 ),
			'event'      => (string) ( $row['event'] ?? '' ),
			'channel'    => (string) ( $row['channel'] ?? '' ),
			'recipient'  => (string) ( $row['recipient'] ?? '' ),
			'status'     => (string) ( $row['status'] ?? self::STATUS_QUEUED ),
			'attempts'   => (int) ( $row['attempts'] ?? 0 ),
			'error'      => (string) ( $row['last_error'] ?? '' ),
			'created_at' => $created,
			'created'    => '' === $created ? 0 : (int) strtotime( $created . ' UTC' ),
		);
	}
}
