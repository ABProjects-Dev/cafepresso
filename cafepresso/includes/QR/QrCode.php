<?php
/**
 * QR code records and the stable redirect.
 *
 * One row in `{prefix}cafecore_qr_codes` is one *printed* code. The code itself
 * only ever encodes `?cafecore_qr={token}`; the target is resolved at scan time,
 * so renaming the menu page or moving it to another slug never turns a printed
 * sticker into a 404.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\QR;

use CafePresso\CafeCore\Core\Settings;
use CafePresso\CafeCore\Database\Tables;
use CafePresso\CafeCore\Helpers\Pages;
use CafePresso\CafeCore\Helpers\Sanitizer;
use CafePresso\CafeCore\Helpers\Str;
use CafePresso\CafeCore\Reservations\TableRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Persistence + resolution for printed QR codes.
 */
final class QrCode {

	const TARGET_MENU   = 'menu';
	const TARGET_TABLE  = 'table';
	const TARGET_CUSTOM = 'custom';

	/** Query argument of the printed link. */
	const QUERY_VAR = 'cafecore_qr';

	/** Token alphabet length; 16 chars of [a-z0-9] is ~82 bits of entropy. */
	const TOKEN_LENGTH = 16;

	/**
	 * Allowed target types.
	 *
	 * @return string[]
	 */
	public static function target_types(): array {
		return array( self::TARGET_MENU, self::TARGET_TABLE, self::TARGET_CUSTOM );
	}

	/**
	 * Human labels for the target types.
	 *
	 * @return array<string,string>
	 */
	public static function target_choices(): array {
		return array(
			self::TARGET_MENU   => __( 'Digital menu', 'cafepresso' ),
			self::TARGET_TABLE  => __( 'A table', 'cafepresso' ),
			self::TARGET_CUSTOM => __( 'A custom URL', 'cafepresso' ),
		);
	}

	/**
	 * Every stored code, newest first.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function all(): array {
		global $wpdb;

		$table = Tables::name( Tables::QR_CODES );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- table name comes from Tables, there is no user input.
		$rows = $wpdb->get_results( "SELECT * FROM {$table} ORDER BY id DESC", ARRAY_A );

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * One stored code by id.
	 *
	 * @param int $id Row id.
	 * @return array<string,mixed>|null
	 */
	public static function find( int $id ): ?array {
		global $wpdb;

		if ( $id <= 0 ) {
			return null;
		}

		$table = Tables::name( Tables::QR_CODES );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d LIMIT 1", $id ), ARRAY_A );

		return is_array( $row ) ? $row : null;
	}

	/**
	 * One stored code by token. The redirect handler uses this.
	 *
	 * @param string $token Token from the URL.
	 * @return array<string,mixed>|null
	 */
	public static function by_token( string $token ): ?array {
		global $wpdb;

		$token = self::normalize_token( $token );

		if ( '' === $token ) {
			return null;
		}

		$table = Tables::name( Tables::QR_CODES );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE token = %s LIMIT 1", $token ), ARRAY_A );

		return is_array( $row ) ? $row : null;
	}

	/**
	 * Creates a code, or updates one when $id is given.
	 *
	 * @param array<string,mixed> $data {
	 *     @type int    $id          Existing row id, 0 for a new code.
	 *     @type string $label       Human name printed on the download.
	 *     @type string $target_type menu|table|custom.
	 *     @type string $target_ref  '' for menu, table code, or absolute URL.
	 * }
	 * @return int|string Row id, or an error code string.
	 */
	public static function save( array $data ) {
		global $wpdb;

		$id          = isset( $data['id'] ) ? (int) $data['id'] : 0;
		$label       = isset( $data['label'] ) ? Sanitizer::text( $data['label'] ) : '';
		$target_type = isset( $data['target_type'] ) ? Sanitizer::choice( $data['target_type'], self::target_types(), '' ) : '';
		$target_ref  = isset( $data['target_ref'] ) ? Sanitizer::text( $data['target_ref'] ) : '';

		if ( '' === $target_type ) {
			return 'target';
		}

		if ( '' === Str::squish( $label ) ) {
			$label = __( 'Untitled code', 'cafepresso' );
		}

		$label = function_exists( 'mb_substr' ) ? mb_substr( $label, 0, 120, 'UTF-8' ) : substr( $label, 0, 120 );

		if ( self::TARGET_MENU === $target_type ) {
			$target_ref = '';
		} elseif ( self::TARGET_TABLE === $target_type ) {
			$target_ref = Sanitizer::key( $target_ref );

			if ( '' === $target_ref ) {
				return 'target';
			}
		} else {
			$target_ref = Sanitizer::url( $target_ref );

			// A custom code must stay on this site; an open redirect is a phishing
			// gift, and a printed QR is exactly the vector for it.
			$host        = wp_parse_url( home_url( '/' ), PHP_URL_HOST );
			$target_host = wp_parse_url( $target_ref, PHP_URL_HOST );

			if ( '' === $target_ref || ! is_string( $host ) || ! is_string( $target_host ) || strtolower( $host ) !== strtolower( $target_host ) ) {
				return 'url';
			}
		}

		$row = array(
			'label'       => $label,
			'target_type' => $target_type,
			'target_ref'  => $target_ref,
			'updated_at'  => current_time( 'mysql', true ),
		);

		// The token is minted once and never rotated on an edit: a printed sticker
		// cannot be reprinted because somebody fixed a typo in its label.
		if ( $id > 0 ) {
			$updated = $wpdb->update( Tables::name( Tables::QR_CODES ), $row, array( 'id' => $id ), null, array( '%d' ) );

			return false === $updated ? 'db' : $id;
		}

		$row['token']      = self::new_token();
		$row['downloads']  = 0;
		$row['scans']      = 0;
		$row['created_at'] = $row['updated_at'];

		$inserted = $wpdb->insert( Tables::name( Tables::QR_CODES ), $row );

		if ( false === $inserted ) {
			return 'db';
		}

		return (int) $wpdb->insert_id;
	}

	/**
	 * Deletes one code.
	 *
	 * @param int $id Row id.
	 * @return bool
	 */
	public static function delete( int $id ): bool {
		global $wpdb;

		if ( $id <= 0 ) {
			return false;
		}

		return false !== $wpdb->delete( Tables::name( Tables::QR_CODES ), array( 'id' => $id ), array( '%d' ) );
	}

	/**
	 * Counts one PNG/SVG download.
	 *
	 * @param int $id Row id.
	 * @return void
	 */
	public static function count_download( int $id ): void {
		global $wpdb;

		if ( $id <= 0 ) {
			return;
		}

		$table = Tables::name( Tables::QR_CODES );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
		$wpdb->query( $wpdb->prepare( "UPDATE {$table} SET downloads = downloads + 1 WHERE id = %d", $id ) );
	}

	/**
	 * Counts one scan of a printed code.
	 *
	 * Only the redirect handler calls this, and only for a token that resolved:
	 * a 404 is not a scan, and counting the owner opening their own preview
	 * would be a lie in the other direction.
	 *
	 * @param int $id Row id.
	 * @return void
	 */
	public static function count_scan( int $id ): void {
		global $wpdb;

		if ( $id <= 0 ) {
			return;
		}

		$table = Tables::name( Tables::QR_CODES );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
		$wpdb->query( $wpdb->prepare( "UPDATE {$table} SET scans = scans + 1 WHERE id = %d", $id ) );
	}

	/**
	 * A token that is not in use yet.
	 *
	 * The UNIQUE index is the real guarantee; this loop only turns the
	 * once-in-a-trillion collision into a working request instead of a DB error.
	 *
	 * @return string
	 */
	public static function new_token(): string {
		for ( $attempt = 0; $attempt < 5; $attempt++ ) {
			$token = Str::random_token( self::TOKEN_LENGTH );

			if ( null === self::by_token( $token ) ) {
				return $token;
			}
		}

		return Str::random_token( self::TOKEN_LENGTH );
	}

	/**
	 * The URL a printed code encodes. Never contains anything but the token.
	 *
	 * @param string $token Token.
	 * @return string
	 */
	public static function public_url( string $token ): string {
		return add_query_arg( self::QUERY_VAR, rawurlencode( self::normalize_token( $token ) ), home_url( '/' ) );
	}

	/**
	 * Resolves the storage target of a code to a URL.
	 *
	 * @param array<string,mixed> $row Stored row.
	 * @return string Empty when the target no longer exists.
	 */
	public static function target_url( array $row ): string {
		$type = isset( $row['target_type'] ) ? (string) $row['target_type'] : '';
		$ref  = isset( $row['target_ref'] ) ? (string) $row['target_ref'] : '';

		if ( self::TARGET_TABLE === $type ) {
			// The `table` argument is read by the menu, the checkout and the
			// booking form, but only for a table that exists: a code left over
			// from a table the owner deleted opens the menu with nothing
			// remembered rather than a table nobody can identify.
			$table = TableRepository::by_code( $ref, true );
			$url   = Pages::url( 'menu' );

			if ( null !== $table ) {
				$url = add_query_arg( 'table', rawurlencode( (string) $table['code'] ), $url );
			}

			/**
			 * Filters the URL a table QR lands on.
			 *
			 * @param string $url  Resolved URL.
			 * @param string $code Table code.
			 * @param array  $row  Stored QR row.
			 */
			return (string) apply_filters( 'cafecore/qr/table_url', $url, $ref, $row );
		}

		if ( self::TARGET_CUSTOM === $type ) {
			return $ref;
		}

		return (string) Pages::url( 'menu' );
	}

	/**
	 * Resolves a code for the redirect handler: the stored row and where it
	 * points now. Counting the scan is the caller's decision, because only the
	 * redirect handler knows that this request was a scan.
	 *
	 * @param string $token Token from the query string.
	 * @return array{row:array<string,mixed>,url:string}|null Null when the token is unknown.
	 */
	public static function resolve_row( string $token ): ?array {
		$row = self::by_token( $token );

		if ( null === $row ) {
			return null;
		}

		$url = self::target_url( $row );

		/**
		 * Filters the destination of a scanned QR code.
		 *
		 * @param string              $url Destination.
		 * @param array<string,mixed> $row Stored QR row.
		 */
		$url = (string) apply_filters( 'cafecore/qr/redirect', $url, $row );

		return array(
			'row' => $row,
			'url' => $url,
		);
	}

	/**
	 * Where a code points, '' when the token is unknown.
	 *
	 * @param string $token Token from the query string.
	 * @return string URL, '' when the token is unknown.
	 */
	public static function resolve( string $token ): string {
		$resolved = self::resolve_row( $token );

		return null === $resolved ? '' : $resolved['url'];
	}

	/**
	 * Matrix of a stored code, honouring the QR settings.
	 *
	 * @param string $token Token.
	 * @return array<int,array<int,bool>>|null
	 */
	public static function matrix( string $token ): ?array {
		$token = self::normalize_token( $token );

		if ( '' === $token ) {
			return null;
		}

		$level = (string) Settings::get( 'qr.error_level', 'M' );
		$level = in_array( $level, array( 'L', 'M', 'Q', 'H' ), true ) ? $level : 'M';

		// A printed code is scanned once, in poor light, at an angle. The quiet
		// zone is four modules per the standard and is never configurable.
		return Encoder::encode( self::public_url( $token ), $level, 1, 4 );
	}

	/**
	 * Reduces user input to a token shape, so a token can never smuggle SQL or
	 * markup into a query.
	 *
	 * @param string $token Raw token.
	 * @return string
	 */
	public static function normalize_token( string $token ): string {
		$token = strtolower( trim( $token ) );

		if ( ! preg_match( '/^[a-z0-9]{4,32}$/', $token ) ) {
			return '';
		}

		return $token;
	}
}
