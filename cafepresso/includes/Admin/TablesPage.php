<?php
/**
 * Tables screen.
 *
 * A cafe has a handful of tables, so this is a single page: the list, an inline
 * edit form per row, and one "add a table" form. Nothing is paginated and there
 * is no separate setup step — the owner sets this up in the ten minutes before
 * opening.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\Admin;

use CafePresso\CafeCore\Core\Capabilities;
use CafePresso\CafeCore\Helpers\Input;
use CafePresso\CafeCore\Helpers\Sanitizer;
use CafePresso\CafeCore\Helpers\View;
use CafePresso\CafeCore\Reservations\TableRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Table CRUD.
 */
final class TablesPage {

	const NONCE = 'cafecore_save_tables';

	/**
	 * @return void
	 */
	public function register(): void {
		// Both handlers guard the capability and the nonce first.
		add_action( 'admin_post_cafecore_save_table', array( $this, 'handle_save' ) ); // phpcs:ignore audit verified in handle_save().
		add_action( 'admin_post_cafecore_delete_table', array( $this, 'handle_delete' ) ); // phpcs:ignore audit verified in handle_delete().
	}

	/**
	 * Creates or updates a table.
	 *
	 * @return void
	 */
	public function handle_save(): void {
		Admin::guard( Capabilities::MANAGE_TABLES );
		check_admin_referer( self::NONCE );

		$result = TableRepository::save(
			array(
				'id'         => Input::post_int( 'table_id', 0, PHP_INT_MAX, 0 ),
				'name'       => Input::post_string( 'table_name' ),
				'code'       => Input::post_string( 'table_code' ),
				'capacity'   => Input::post_int( 'table_capacity', 1, TableRepository::MAX_CAPACITY, 2 ),
				'zone'       => Input::post_string( 'table_zone' ),
				'sort_order' => Input::post_int( 'table_order', 0, 9999, 0 ),
				'is_active'  => Input::post_bool( 'table_active' ),
			)
		);

		if ( is_int( $result ) ) {
			Admin::finish( $this->url( array( 'cafecore_saved' => '1' ) ) );
		}

		Admin::finish( $this->url( array( 'cafecore_error' => urlencode( $this->message( (string) $result ) ) ) ) );
	}

	/**
	 * Removes a table, keeping the bookings that pointed at it.
	 *
	 * @return void
	 */
	public function handle_delete(): void {
		Admin::guard( Capabilities::MANAGE_TABLES );
		check_admin_referer( self::NONCE );

		$deleted = TableRepository::delete( Input::post_int( 'table_id', 0, PHP_INT_MAX, 0 ) );

		Admin::finish( $this->url( array( 'cafecore_saved' => $deleted ? '1' : '0' ) ) );
	}

	/**
	 * Renders the screen.
	 *
	 * @return void
	 */
	public function render(): void {
		Admin::guard( Capabilities::MANAGE_TABLES );

		$tables = TableRepository::all( false );

		View::output(
			'admin/tables.php',
			array(
				'tables'     => $tables,
				'zones'      => $this->zones( $tables ),
				'max_seats'  => TableRepository::MAX_CAPACITY,
				'action_url' => admin_url( 'admin-post.php' ),
				'nonce'      => self::NONCE,
				'saved'      => '1' === Input::get_key( 'cafecore_saved' ),
				'error'      => Sanitizer::text( Input::get_string( 'cafecore_error' ) ),
				'reservations_url' => add_query_arg( array( 'page' => 'cafecore-reservations' ), admin_url( 'admin.php' ) ),
			)
		);
	}

	/**
	 * Distinct zones already in use, so the owner can reuse instead of retype.
	 *
	 * @param array<int,array<string,mixed>> $tables Tables.
	 * @return string[]
	 */
	private function zones( array $tables ): array {
		$out = array();

		foreach ( $tables as $table ) {
			$zone = (string) $table['zone'];

			if ( '' !== $zone ) {
				$out[ $zone ] = true;
			}
		}

		return array_keys( $out );
	}

	/**
	 * @param array<string,string> $args Query args.
	 * @return string
	 */
	private function url( array $args ): string {
		return add_query_arg( array_merge( array( 'page' => 'cafecore-tables' ), $args ), admin_url( 'admin.php' ) );
	}

	/**
	 * @param string $code Error code.
	 * @return string
	 */
	private function message( string $code ): string {
		$map = array(
			'name'       => __( 'A table needs a name.', 'cafepresso' ),
			'code'       => __( 'A table needs a short code.', 'cafepresso' ),
			'code_taken' => __( 'Another table already uses that code.', 'cafepresso' ),
			'capacity'   => __( 'Seats must be between 1 and the maximum.', 'cafepresso' ),
			'db'         => __( 'The table could not be saved. Please try again.', 'cafepresso' ),
		);

		return isset( $map[ $code ] ) ? $map[ $code ] : __( 'The table could not be saved. Please try again.', 'cafepresso' );
	}
}
