<?php
/**
 * Date exceptions: holidays, late openings, private events.
 *
 * Stored in the dedicated table so a row-per-date query stays trivial, with a
 * small per-request cache because the menu page asks twice (badge + JSON-LD).
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\Options;

use CafePresso\CafeCore\Database\Tables;
use CafePresso\CafeCore\Helpers\Sanitizer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * CRUD for cafecore_special_hours.
 */
final class SpecialHours {

	/**
	 * Per-request cache: date => row|null.
	 *
	 * @var array<string,array<string,mixed>|null>
	 */
	private static $cache = array();

	/**
	 * Clears the per-request cache.
	 *
	 * Needed after a direct table write (import, tests) and by the admin screen
	 * after a redirect-less save.
	 *
	 * @return void
	 */
	public static function flush_cache(): void {
		self::$cache = array();
	}

	/**
	 * Rows inside a date range, ordered by date.
	 *
	 * @param string $from Y-m-d.
	 * @param string $to   Y-m-d.
	 * @return array<int,array<string,mixed>>
	 */
	public static function range( string $from, string $to ): array {
		global $wpdb;

		$table = Tables::name( Tables::SPECIAL_HOURS );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name only.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, date, is_closed, open_time, close_time, note FROM {$table} WHERE date BETWEEN %s AND %s ORDER BY date ASC",
				$from,
				$to
			),
			ARRAY_A
		);

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Exception for one date, or null when the normal week applies.
	 *
	 * @param string $date Y-m-d.
	 * @return array{is_closed:bool,open:string,close:string,note:string}|null
	 */
	public static function for_date( string $date ): ?array {
		if ( array_key_exists( $date, self::$cache ) ) {
			return self::$cache[ $date ];
		}

		global $wpdb;

		$table = Tables::name( Tables::SPECIAL_HOURS );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name only.
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT is_closed, open_time, close_time, note FROM {$table} WHERE date = %s LIMIT 1",
				$date
			),
			ARRAY_A
		);

		if ( ! is_array( $row ) ) {
			self::$cache[ $date ] = null;
			return null;
		}

		$result = array(
			'is_closed' => (bool) (int) $row['is_closed'],
			'open'      => self::trim_time( (string) $row['open_time'] ),
			'close'     => self::trim_time( (string) $row['close_time'] ),
			'note'      => (string) $row['note'],
		);

		self::$cache[ $date ] = $result;

		return $result;
	}

	/**
	 * Creates or replaces the exception of a date.
	 *
	 * @param string $date      Y-m-d.
	 * @param bool   $is_closed Whether the cafe is closed all day.
	 * @param string $open      "HH:MM" (ignored when closed).
	 * @param string $close     "HH:MM".
	 * @param string $note      Free text.
	 * @return bool True when the row was written.
	 */
	public static function save( string $date, bool $is_closed, string $open, string $close, string $note = '' ): bool {
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
			return false;
		}

		global $wpdb;

		$table = Tables::name( Tables::SPECIAL_HOURS );
		$now   = current_time( 'mysql', true );

		$open_clean  = $is_closed ? null : Sanitizer::time( $open );
		$close_clean = $is_closed ? null : Sanitizer::time( $close );

		if ( ! $is_closed && ( null === $open_clean || null === $close_clean || '' === $open_clean || '' === $close_clean || $close_clean <= $open_clean ) ) {
			return false;
		}

		$data = array(
			'date'       => $date,
			'is_closed'  => $is_closed ? 1 : 0,
			'open_time'  => $is_closed ? null : $open_clean,
			'close_time' => $is_closed ? null : $close_clean,
			'note'       => Sanitizer::text( $note ),
			'updated_at' => $now,
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$existing = $wpdb->get_var(
			$wpdb->prepare( "SELECT id FROM {$table} WHERE date = %s LIMIT 1", $date ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name only.
		);

		self::$cache = array();

		if ( $existing ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			return false !== $wpdb->update( $table, $data, array( 'id' => (int) $existing ) );
		}

		$data['created_at'] = $now;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- single insert.
		return 1 === (int) $wpdb->insert( $table, $data );
	}

	/**
	 * Deletes an exception.
	 *
	 * @param string $date Y-m-d.
	 * @return bool
	 */
	public static function delete( string $date ): bool {
		global $wpdb;

		$table = Tables::name( Tables::SPECIAL_HOURS );

		self::$cache = array();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return false !== $wpdb->delete( $table, array( 'date' => $date ), array( '%s' ) );
	}

	/**
	 * Upcoming exceptions, for the admin list.
	 *
	 * @param int $limit How many.
	 * @return array<int,array<string,mixed>>
	 */
	public static function upcoming( int $limit = 20 ): array {
		global $wpdb;

		$table = Tables::name( Tables::SPECIAL_HOURS );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name only.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, date, is_closed, open_time, close_time, note FROM {$table} WHERE date >= %s ORDER BY date ASC LIMIT %d",
				(string) wp_date( 'Y-m-d' ),
				max( 1, $limit )
			),
			ARRAY_A
		);

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Converts MySQL TIME ("08:00:00") to "08:00".
	 *
	 * @param string $time Time.
	 * @return string
	 */
	private static function trim_time( string $time ): string {
		return '' === $time ? '' : substr( $time, 0, 5 );
	}
}
