<?php
/**
 * Cafe tables.
 *
 * A table row is a physical table the owner can point at: a name ("Window 2"),
 * a short code printed on a QR sticker ("w2"), a seat count, and an optional zone.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\Reservations;

use CafePresso\CafeCore\Database\Tables;
use CafePresso\CafeCore\Helpers\Sanitizer;
use CafePresso\CafeCore\Helpers\Str;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * CRUD for `{prefix}cafecore_tables`.
 */
final class TableRepository {

	/** Seats a single table may claim. Beyond this it is a room, not a table. */
	const MAX_CAPACITY = 50;

	/**
	 * Every table, active first, then by the owner's chosen order.
	 *
	 * @param bool $active_only Drop deactivated tables.
	 * @return array<int,array<string,mixed>>
	 */
	public static function all( bool $active_only = false ): array {
		global $wpdb;

		$table = Tables::name( Tables::TABLES );
		$where = $active_only ? ' WHERE is_active = 1' : '';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- table name from Tables, no user input.
		$rows = $wpdb->get_results( "SELECT * FROM {$table}{$where} ORDER BY sort_order ASC, id ASC", ARRAY_A );

		if ( ! is_array( $rows ) ) {
			return array();
		}

		return array_map( array( self::class, 'normalize_row' ), $rows );
	}

	/**
	 * One table.
	 *
	 * @param int $id Table id.
	 * @return array<string,mixed>|null
	 */
	public static function find( int $id ): ?array {
		global $wpdb;

		if ( $id <= 0 ) {
			return null;
		}

		$table = Tables::name( Tables::TABLES );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d LIMIT 1", $id ), ARRAY_A );

		return is_array( $row ) ? self::normalize_row( $row ) : null;
	}

	/**
	 * One table by its printed code — the QR redirect and the table QR flow use it.
	 *
	 * @param string $code        Table code.
	 * @param bool   $active_only Ignore deactivated tables. A guest arriving
	 *                            from a table QR must not be seated at a table
	 *                            the owner switched off; the uniqueness check in
	 *                            save() still has to see every row.
	 * @return array<string,mixed>|null
	 */
	public static function by_code( string $code, bool $active_only = false ): ?array {
		global $wpdb;

		$code = Sanitizer::key( $code );

		if ( '' === $code ) {
			return null;
		}

		$table = Tables::name( Tables::TABLES );
		$where = $active_only ? ' AND is_active = 1' : '';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE code = %s{$where} LIMIT 1", $code ), ARRAY_A );

		return is_array( $row ) ? self::normalize_row( $row ) : null;
	}

	/**
	 * Creates or updates a table.
	 *
	 * @param array<string,mixed> $data {
	 *     @type int    $id        Existing id, 0 to create.
	 *     @type string $name      Human name.
	 *     @type string $code      Short code (unique).
	 *     @type int    $capacity  Seats, 1–50.
	 *     @type string $zone      Optional zone.
	 *     @type int    $sort_order Owner's ordering.
	 *     @type bool   $is_active Whether it can be booked.
	 * }
	 * @return int|string Row id, or an error code: name|code|code_taken|capacity|db.
	 */
	public static function save( array $data ) {
		global $wpdb;

		$id     = isset( $data['id'] ) ? (int) $data['id'] : 0;
		$name   = isset( $data['name'] ) ? Str::squish( Sanitizer::text( $data['name'] ) ) : '';
		$code   = isset( $data['code'] ) ? Sanitizer::key( $data['code'] ) : '';
		$seats  = isset( $data['capacity'] ) ? (int) $data['capacity'] : 2;
		$zone   = isset( $data['zone'] ) ? Str::squish( Sanitizer::text( $data['zone'] ) ) : '';
		$order  = isset( $data['sort_order'] ) ? (int) $data['sort_order'] : 0;
		$active = isset( $data['is_active'] ) ? (bool) $data['is_active'] : true;

		if ( '' === $name ) {
			return 'name';
		}

		$name = Str::limit( $name, 120, '' );
		$zone = Str::limit( $zone, 60, '' );

		if ( '' === $code ) {
			$code = Sanitizer::key( self::slug_for( $name ) );
		}

		if ( '' === $code ) {
			return 'code';
		}

		$code = substr( $code, 0, 32 );

		if ( $seats < 1 || $seats > self::MAX_CAPACITY ) {
			return 'capacity';
		}

		$existing = self::by_code( $code );

		if ( null !== $existing && (int) $existing['id'] !== $id ) {
			return 'code_taken';
		}

		$row = array(
			'name'       => $name,
			'code'       => $code,
			'capacity'   => $seats,
			'zone'       => '' === $zone ? null : $zone,
			'sort_order' => $order,
			'is_active'  => $active ? 1 : 0,
			'updated_at' => current_time( 'mysql', true ),
		);

		if ( $id > 0 ) {
			if ( null === self::find( $id ) ) {
				return 'db';
			}

			$updated = $wpdb->update( Tables::name( Tables::TABLES ), $row, array( 'id' => $id ), null, array( '%d' ) );

			return false === $updated ? 'db' : $id;
		}

		$row['created_at'] = $row['updated_at'];

		$inserted = $wpdb->insert( Tables::name( Tables::TABLES ), $row );

		return false === $inserted ? 'db' : (int) $wpdb->insert_id;
	}

	/**
	 * Deletes a table. Reservations that point at it are kept (the history matters)
	 * but their table reference is cleared and the guest is told by phone.
	 *
	 * @param int $id Table id.
	 * @return bool
	 */
	public static function delete( int $id ): bool {
		global $wpdb;

		if ( $id <= 0 ) {
			return false;
		}

		$wpdb->update(
			Tables::name( Tables::RESERVATIONS ),
			array( 'table_id' => null ),
			array( 'table_id' => $id ),
			array( '%d' ),
			array( '%d' )
		);

		$deleted = $wpdb->delete( Tables::name( Tables::TABLES ), array( 'id' => $id ), array( '%d' ) );

		return false !== $deleted && $deleted > 0;
	}

	/**
	 * Code from a name, so the owner never has to invent one.
	 *
	 * @param string $name Table name.
	 * @return string
	 */
	public static function slug_for( string $name ): string {
		$slug = sanitize_title( $name );

		if ( '' === $slug ) {
			$slug = 'table';
		}

		return substr( str_replace( '-', '', $slug ), 0, 16 );
	}

	/**
	 * @param array<string,mixed> $row Raw row.
	 * @return array<string,mixed>
	 */
	public static function normalize_row( array $row ): array {
		return array(
			'id'         => (int) ( isset( $row['id'] ) ? $row['id'] : 0 ),
			'name'       => (string) ( isset( $row['name'] ) ? $row['name'] : '' ),
			'code'       => (string) ( isset( $row['code'] ) ? $row['code'] : '' ),
			'capacity'   => max( 1, (int) ( isset( $row['capacity'] ) ? $row['capacity'] : 1 ) ),
			'zone'       => isset( $row['zone'] ) && null !== $row['zone'] ? (string) $row['zone'] : '',
			'sort_order' => (int) ( isset( $row['sort_order'] ) ? $row['sort_order'] : 0 ),
			'is_active'  => (bool) (int) ( isset( $row['is_active'] ) ? $row['is_active'] : 1 ),
			'created_at' => (string) ( isset( $row['created_at'] ) ? $row['created_at'] : '' ),
		);
	}
}
