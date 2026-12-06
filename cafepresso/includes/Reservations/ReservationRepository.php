<?php
/**
 * Reservation rows.
 *
 * Reads and writes `{prefix}cafecore_reservations`. The public "do I have room"
 * question is answered by `Availability`; this class only moves rows.
 *
 * `slot_minute` is the redundant copy of "minutes since midnight" of `reserved_for`.
 * It exists because every capacity query compares a *range* (start → start + turn),
 * and comparing integers is the difference between an index hit and a full scan on
 * a shared host. The two are always written together.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\Reservations;

use CafePresso\CafeCore\Database\Tables;
use CafePresso\CafeCore\Helpers\Sanitizer;
use CafePresso\CafeCore\Helpers\Str;
use CafePresso\CafeCore\Options\OpeningHours;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Persistence for bookings.
 */
final class ReservationRepository {

	/** Longest note kept with a booking. */
	const MAX_NOTE = 500;

	/**
	 * Bookings that hold a table on a date.
	 *
	 * @param string $date Y-m-d.
	 * @return array<int,array<string,mixed>>
	 */
	public static function for_date( string $date ): array {
		global $wpdb;

		$date = self::clean_date( $date );

		if ( '' === $date ) {
			return array();
		}

		$table = Tables::name( Tables::RESERVATIONS );
		$from  = $date . ' 00:00:00';
		$to    = $date . ' 23:59:59';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE reserved_for BETWEEN %s AND %s ORDER BY slot_minute ASC, id ASC",
				$from,
				$to
			),
			ARRAY_A
		);

		if ( ! is_array( $rows ) ) {
			return array();
		}

		return array_map( array( self::class, 'normalize_row' ), $rows );
	}

	/**
	 * One booking by id.
	 *
	 * @param int $id Row id.
	 * @return array<string,mixed>|null
	 */
	public static function find( int $id ): ?array {
		global $wpdb;

		if ( $id <= 0 ) {
			return null;
		}

		$table = Tables::name( Tables::RESERVATIONS );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d LIMIT 1", $id ), ARRAY_A );

		return is_array( $row ) ? self::normalize_row( $row ) : null;
	}

	/**
	 * One booking by its guest token (the "manage my booking" link).
	 *
	 * @param string $token Token.
	 * @return array<string,mixed>|null
	 */
	public static function by_token( string $token ): ?array {
		global $wpdb;

		$token = preg_replace( '/[^a-z0-9]/', '', strtolower( $token ) );
		$token = is_string( $token ) ? $token : '';

		if ( '' === $token ) {
			return null;
		}

		$table = Tables::name( Tables::RESERVATIONS );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE token = %s LIMIT 1", $token ), ARRAY_A );

		return is_array( $row ) ? self::normalize_row( $row ) : null;
	}

	/**
	 * Bookings in a date range, newest date first.
	 *
	 * No screen calls this yet: the admin day sheet reads one day with
	 * for_date(). The status filter is applied in SQL, before the row cap, so a
	 * caller that asks for a rare status in a busy month gets the rows it asked
	 * for instead of the newest rows of any status.
	 *
	 * @param string   $from Y-m-d.
	 * @param string   $to   Y-m-d.
	 * @param string[] $statuses Limit to these statuses, empty for all.
	 * @param int      $limit  Row cap.
	 * @return array<int,array<string,mixed>>
	 */
	public static function range( string $from, string $to, array $statuses = array(), int $limit = 500 ): array {
		global $wpdb;

		$from = self::clean_date( $from );
		$to   = self::clean_date( $to );

		if ( '' === $from || '' === $to || $from > $to ) {
			return array();
		}

		$table = Tables::name( Tables::RESERVATIONS );

		// The status filter is part of the query, not something applied to its
		// result: with the filter after LIMIT, the newest `limit` rows were read
		// first and then thinned, so a page could come back short — or empty —
		// while matching rows sat just beyond the window.
		$statuses = array_values( array_filter( array_map( 'strval', $statuses ) ) );
		$where    = 'reserved_for BETWEEN %s AND %s';
		$args     = array( $from . ' 00:00:00', $to . ' 23:59:59' );

		if ( $statuses ) {
			$where .= ' AND status IN (' . implode( ', ', array_fill( 0, count( $statuses ), '%s' ) ) . ')';
			$args   = array_merge( $args, $statuses );
		}

		$args[] = max( 1, min( 2000, $limit ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE {$where} ORDER BY reserved_for DESC, slot_minute DESC LIMIT %d",
				$args
			),
			ARRAY_A
		);

		return is_array( $rows ) ? array_map( array( self::class, 'normalize_row' ), $rows ) : array();
	}

	/**
	 * Bookings for one phone number inside a window — the rate limit and the
	 * "you already have a booking" warning.
	 *
	 * @param string   $phone Phone in canonical form.
	 * @param int|null $since Timestamp lower bound.
	 * @return array<int,array<string,mixed>>
	 */
	public static function for_phone( string $phone, ?int $since = null ): array {
		global $wpdb;

		$phone = Sanitizer::phone( $phone );

		if ( '' === $phone ) {
			return array();
		}

		$table = Tables::name( Tables::RESERVATIONS );

		// `created_at` is written in UTC, so the bound has to be UTC too. With
		// the site's clock here, a cafe three hours ahead asked for bookings
		// "since three hours from now" and the rate limit counted none of the
		// ones just made.
		$since = null === $since ? gmdate( 'Y-m-d H:i:s' ) : gmdate( 'Y-m-d H:i:s', $since );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE customer_phone = %s AND created_at >= %s ORDER BY created_at DESC",
				$phone,
				$since
			),
			ARRAY_A
		);

		return is_array( $rows ) ? array_map( array( self::class, 'normalize_row' ), $rows ) : array();
	}

	/**
	 * Inserts a booking.
	 *
	 * @param array<string,mixed> $data {
	 *     @type string $name    Guest name.
	 *     @type string $phone   Guest phone.
	 *     @type string $email   Optional.
	 *     @type int    $party_size Guests.
	 *     @type string $date    Y-m-d.
	 *     @type int    $minute  Minutes since midnight.
	 *     @type int    $table_id Table, 0 for none.
	 *     @type string $status  Status.
	 *     @type string $notes   Optional.
	 *     @type string $source  web|admin|phone|walk_in.
	 * }
	 * @return int|string Row id, or an error code: name|phone|date|time|db.
	 */
	public static function create( array $data ) {
		global $wpdb;

		$name   = Str::squish( Sanitizer::text( isset( $data['name'] ) ? $data['name'] : '' ) );
		$phone  = Sanitizer::phone( isset( $data['phone'] ) ? $data['phone'] : '' );
		$email  = Sanitizer::email( isset( $data['email'] ) ? $data['email'] : '' );
		$party  = isset( $data['party_size'] ) ? (int) $data['party_size'] : 0;
		$date   = self::clean_date( isset( $data['date'] ) ? (string) $data['date'] : '' );
		$minute = isset( $data['minute'] ) ? (int) $data['minute'] : -1;
		$status = ReservationStatus::normalize( isset( $data['status'] ) ? (string) $data['status'] : ReservationStatus::PENDING );
		$source = isset( $data['source'] ) ? Sanitizer::key( $data['source'] ) : 'web';
		$notes  = Str::limit( Sanitizer::textarea( isset( $data['notes'] ) ? $data['notes'] : '' ), self::MAX_NOTE, '' );

		if ( '' === $name ) {
			return 'name';
		}

		if ( '' === $phone ) {
			return 'phone';
		}

		if ( '' === $date ) {
			return 'date';
		}

		if ( $minute < 0 || $minute > 1439 ) {
			return 'time';
		}

		if ( '' === $status ) {
			$status = ReservationStatus::PENDING;
		}

		if ( ! in_array( $source, array( 'web', 'admin', 'phone', 'walk_in' ), true ) ) {
			$source = 'web';
		}

		$now   = current_time( 'mysql', true );
		$stamp = Rules::timestamp( $date, $minute );

		$row = array(
			'customer_name'  => Str::limit( $name, 120, '' ),
			'customer_phone' => $phone,
			'customer_email' => '' === $email ? null : $email,
			'party_size'     => max( 1, min( Rules::max_party(), $party ) ),
			'reserved_for'   => null === $stamp ? $date . ' 00:00:00' : (string) wp_date( 'Y-m-d H:i:s', $stamp ),
			'slot_minute'    => $minute,
			'table_id'       => isset( $data['table_id'] ) && (int) $data['table_id'] > 0 ? (int) $data['table_id'] : null,
			'status'         => $status,
			'notes'          => $notes,
			'source'         => $source,
			'token'          => Str::random_token( 32 ),
			'created_at'     => $now,
			'updated_at'     => $now,
		);

		$inserted = $wpdb->insert( Tables::name( Tables::RESERVATIONS ), $row );

		return false === $inserted ? 'db' : (int) $wpdb->insert_id;
	}

	/**
	 * Changes a booking's status.
	 *
	 * @param int    $id     Row id.
	 * @param string $status New status.
	 * @return bool
	 */
	public static function set_status( int $id, string $status ): bool {
		global $wpdb;

		$status = ReservationStatus::normalize( $status );

		if ( $id <= 0 || '' === $status ) {
			return false;
		}

		$data = array(
			'status'     => $status,
			'updated_at' => current_time( 'mysql', true ),
		);

		// A cancelled booking holds no table. The unique key on
		// (reserved_for, table_id) cannot see a status, so a cancelled row that
		// kept its table kept the table locked for that time: the calendar showed
		// it free, the next guest picked it, and the database refused the insert.
		// A no-show keeps its table, because that guest may still walk in.
		if ( ReservationStatus::CANCELLED === $status ) {
			$data['table_id'] = null;
		}

		$updated = $wpdb->update(
			Tables::name( Tables::RESERVATIONS ),
			$data,
			array( 'id' => $id ),
			null,
			array( '%d' )
		);

		return false !== $updated;
	}

	/**
	 * Moves a booking in time (and optionally to another table).
	 *
	 * @param int    $id       Row id.
	 * @param string $date     Y-m-d.
	 * @param int    $minute   Minutes since midnight.
	 * @param int    $table_id Table, 0 for none.
	 * @return bool
	 */
	public static function reschedule( int $id, string $date, int $minute, int $table_id = 0 ): bool {
		global $wpdb;

		$date = self::clean_date( $date );

		if ( $id <= 0 || '' === $date || $minute < 0 || $minute > 1439 ) {
			return false;
		}

		$stamp = Rules::timestamp( $date, $minute );

		if ( null === $stamp ) {
			return false;
		}

		$updated = $wpdb->update(
			Tables::name( Tables::RESERVATIONS ),
			array(
				'reserved_for' => (string) wp_date( 'Y-m-d H:i:s', $stamp ),
				'slot_minute'  => $minute,
				'table_id'     => $table_id > 0 ? $table_id : null,
				'updated_at'   => current_time( 'mysql', true ),
			),
			array( 'id' => $id ),
			null,
			array( '%d' )
		);

		return false !== $updated;
	}

	/**
	 * Deletes a booking. Bookings are kept by default (status changes instead);
	 * this is for the owner clearing test data and for uninstall.
	 *
	 * @param int $id Row id.
	 * @return bool
	 */
	public static function delete( int $id ): bool {
		global $wpdb;

		if ( $id <= 0 ) {
			return false;
		}

		$deleted = $wpdb->delete( Tables::name( Tables::RESERVATIONS ), array( 'id' => $id ), array( '%d' ) );

		return false !== $deleted && $deleted > 0;
	}

	/**
	 * Counting helper for the dashboard: bookings on a date, optionally by status.
	 *
	 * @param string $date   Y-m-d.
	 * @param string $status Status, '' for any open one.
	 * @return int
	 */
	public static function count( string $date, string $status = '' ): int {
		$rows = self::for_date( $date );
		$out  = 0;

		foreach ( $rows as $row ) {
			if ( '' === $status ) {
				if ( ReservationStatus::is_open( (string) $row['status'] ) ) {
					++$out;
				}

				continue;
			}

			if ( (string) $row['status'] === $status ) {
				++$out;
			}
		}

		return $out;
	}

	/**
	 * @param mixed $date Raw date.
	 * @return string Y-m-d or ''.
	 */
	private static function clean_date( $date ): string {
		$date = trim( (string) $date );

		return preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) && null !== OpeningHours::date_to_timestamp( $date ) ? $date : '';
	}

	/**
	 * @param array<string,mixed> $row Raw row.
	 * @return array<string,mixed>
	 */
	public static function normalize_row( array $row ): array {
		$stamp = isset( $row['reserved_for'] ) ? strtotime( (string) $row['reserved_for'] . ' UTC' ) : 0;
		$date  = isset( $row['reserved_for'] ) ? substr( (string) $row['reserved_for'], 0, 10 ) : '';

		return array(
			'id'             => (int) ( isset( $row['id'] ) ? $row['id'] : 0 ),
			'customer_name'  => (string) ( isset( $row['customer_name'] ) ? $row['customer_name'] : '' ),
			'customer_phone' => (string) ( isset( $row['customer_phone'] ) ? $row['customer_phone'] : '' ),
			'customer_email' => isset( $row['customer_email'] ) && null !== $row['customer_email'] ? (string) $row['customer_email'] : '',
			'party_size'     => max( 1, (int) ( isset( $row['party_size'] ) ? $row['party_size'] : 1 ) ),
			'date'           => $date,
			'slot_minute'    => (int) ( isset( $row['slot_minute'] ) ? $row['slot_minute'] : 0 ),
			'time'           => OpeningHours::from_minutes( (int) ( isset( $row['slot_minute'] ) ? $row['slot_minute'] : 0 ) ),
			'timestamp'      => (int) $stamp,
			'table_id'       => isset( $row['table_id'] ) && null !== $row['table_id'] ? (int) $row['table_id'] : 0,
			'status'         => (string) ( isset( $row['status'] ) ? $row['status'] : ReservationStatus::PENDING ),
			'notes'          => (string) ( isset( $row['notes'] ) ? $row['notes'] : '' ),
			'source'         => (string) ( isset( $row['source'] ) ? $row['source'] : 'web' ),
			'token'          => (string) ( isset( $row['token'] ) ? $row['token'] : '' ),
			'created_at'     => (string) ( isset( $row['created_at'] ) ? $row['created_at'] : '' ),
		);
	}
}
