<?php
/**
 * Reservations screen.
 *
 * One day at a time, because that is how a host works. The day sheet at the top
 * shows the room; the list underneath shows the details and the buttons. Every
 * action goes through `Bookings`, so the sheet cannot be talked into a move the
 * engine would refuse.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\Admin;

use CafePresso\CafeCore\Core\Capabilities;
use CafePresso\CafeCore\Helpers\Input;
use CafePresso\CafeCore\Helpers\Sanitizer;
use CafePresso\CafeCore\Helpers\View;
use CafePresso\CafeCore\Reservations\Bookings;
use CafePresso\CafeCore\Reservations\Calendar;
use CafePresso\CafeCore\Reservations\ReservationRepository;
use CafePresso\CafeCore\Reservations\ReservationStatus;
use CafePresso\CafeCore\Reservations\Rules;
use CafePresso\CafeCore\Reservations\TableRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Day sheet, reservation list, approve/cancel/complete.
 */
final class ReservationsPage {

	const NONCE = 'cafecore_save_reservation';

	/**
	 * @return void
	 */
	public function register(): void {
		// Each handler guards the capability and its nonce before touching data.
		add_action( 'admin_post_cafecore_reservation_status', array( $this, 'handle_status' ) ); // phpcs:ignore audit verified in handle_status().
		add_action( 'admin_post_cafecore_reservation_create', array( $this, 'handle_create' ) ); // phpcs:ignore audit verified in handle_create().
		add_action( 'admin_post_cafecore_reservation_move', array( $this, 'handle_move' ) ); // phpcs:ignore audit verified in handle_move().
	}

	/**
	 * Moves a reservation through its status flow.
	 *
	 * @return void
	 */
	public function handle_status(): void {
		Admin::guard( Capabilities::MANAGE_RESERVATIONS );
		check_admin_referer( self::NONCE );

		$id     = Input::post_int( 'reservation_id', 0, PHP_INT_MAX, 0 );
		$status = Sanitizer::key( Input::post_string( 'to_status' ) );
		$date   = Input::post_key( 'reservation_date', '' );

		$result = Bookings::set_status( $id, $status );

		$this->finish( $date, $result['ok'], $result['ok'] ? __( 'Reservation updated.', 'cafepresso' ) : (string) $result['message'] );
	}

	/**
	 * Takes a booking on the phone.
	 *
	 * @return void
	 */
	public function handle_create(): void {
		Admin::guard( Capabilities::MANAGE_RESERVATIONS );
		check_admin_referer( self::NONCE );

		$date = Input::post_key( 'reservation_date', '' );

		$result = Bookings::create(
			array(
				'name'       => Input::post_string( 'customer_name' ),
				'phone'      => Input::post_string( 'customer_phone' ),
				'email'      => Input::post_string( 'customer_email' ),
				'party_size' => Input::post_int( 'party_size', 1, Rules::max_party(), 0 ),
				'date'       => $date,
				'time'       => Input::post_string( 'reservation_time' ),
				'table_id'   => Input::post_int( 'table_id', 0, PHP_INT_MAX, 0 ),
				'notes'      => Input::post_textarea( 'notes' ),
				'source'     => 'phone',
			),
			true
		);

		$this->finish( $date, $result['ok'], $result['ok'] ? __( 'Reservation added.', 'cafepresso' ) : (string) $result['message'] );
	}

	/**
	 * Moves an existing booking to another day, time or table.
	 *
	 * The booking keeps its table unless the owner picks another one here; a
	 * time when the table is taken is refused with the reason.
	 *
	 * @return void
	 */
	public function handle_move(): void {
		Admin::guard( Capabilities::MANAGE_RESERVATIONS );
		check_admin_referer( self::NONCE );

		$date     = Input::post_key( 'reservation_date', '' );
		$move_to  = Input::post_key( 'move_date', '' );
		$new_date = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $move_to ) ? $move_to : $date;

		$result = Bookings::reschedule(
			Input::post_int( 'reservation_id', 0, PHP_INT_MAX, 0 ),
			$new_date,
			Input::post_string( 'reservation_time' ),
			null,
			true,
			Input::post_int( 'table_id', 0, PHP_INT_MAX, 0 )
		);

		$this->finish( $date, $result['ok'], $result['ok'] ? __( 'Reservation moved.', 'cafepresso' ) : (string) $result['message'] );
	}

	/**
	 * Renders the screen.
	 *
	 * @return void
	 */
	public function render(): void {
		Admin::guard( Capabilities::MANAGE_RESERVATIONS );

		$date = Sanitizer::key( Input::get_string( 'date' ) );

		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
			$date = (string) wp_date( 'Y-m-d' );
		}

		$booked = ReservationRepository::for_date( $date );
		$tables = TableRepository::all( true );

		View::output(
			'admin/reservations.php',
			array(
				'date'        => $date,
				'calendar'    => Calendar::day( $date, $booked, $tables ),
				'strip'       => Calendar::strip( $date ),
				'reservations' => $this->rows( $booked, $tables ),
				'tables'      => $tables,
				'statuses'    => ReservationStatus::definitions(),
				'filters'     => $this->filters(),
				'filter'      => $this->current_filter(),
				'enabled'     => Rules::enabled(),
				'max_party'   => Rules::max_party(),
				'action_url'  => admin_url( 'admin-post.php' ),
				'nonce'       => self::NONCE,
				'book_url'    => \CafePresso\CafeCore\Frontend\Reservations::page_url(),
				'saved'       => '1' === Input::get_key( 'cafecore_saved' ),
				'error'       => Sanitizer::text( Input::get_string( 'cafecore_error' ) ),
			)
		);
	}

	/**
	 * The list rows, with the buttons the status allows.
	 *
	 * @param array<int,array<string,mixed>> $booked Bookings.
	 * @param array<int,array<string,mixed>> $tables Tables.
	 * @return array<int,array<string,mixed>>
	 */
	private function rows( array $booked, array $tables ): array {
		$filter  = $this->current_filter();
		$names   = array();
		$out     = array();

		foreach ( $tables as $table ) {
			$names[ (int) $table['id'] ] = (string) $table['name'];
		}

		foreach ( $booked as $row ) {
			$status = (string) $row['status'];

			if ( 'open' === $filter && ! ReservationStatus::is_open( $status ) ) {
				continue;
			}

			if ( '' !== $filter && 'open' !== $filter && $status !== $filter ) {
				continue;
			}

			$table_id = (int) $row['table_id'];

			$row['time_label']   = Rules::time_label( (int) $row['slot_minute'] );
			$row['status_label'] = ReservationStatus::label( $status );
			$row['table_name']   = $table_id > 0 && isset( $names[ $table_id ] ) ? $names[ $table_id ] : '';
			$row['next']         = ReservationStatus::next_choices( $status );
			$row['tel']          = (string) preg_replace( '/[^0-9+]/', '', (string) $row['customer_phone'] );

			$out[] = $row;
		}

		return $out;
	}

	/**
	 * @return array<string,string>
	 */
	private function filters(): array {
		$out = array(
			''     => __( 'All', 'cafepresso' ),
			'open' => __( 'Open', 'cafepresso' ),
		);

		foreach ( ReservationStatus::definitions() as $slug => $definition ) {
			$out[ $slug ] = (string) $definition['label'];
		}

		return $out;
	}

	/**
	 * @return string
	 */
	private function current_filter(): string {
		$filter = Sanitizer::key( Input::get_string( 'status' ) );

		if ( 'open' === $filter || isset( ReservationStatus::definitions()[ $filter ] ) ) {
			return $filter;
		}

		return '';
	}

	/**
	 * Redirects back to the same day.
	 *
	 * @param string $date    Date.
	 * @param bool   $ok      Whether it worked.
	 * @param string $message Message.
	 * @return void
	 */
	private function finish( string $date, bool $ok, string $message ): void {
		$args = array( 'page' => 'cafecore-reservations' );

		if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
			$args['date'] = $date;
		}

		if ( $ok ) {
			$args['cafecore_saved'] = '1';
		} else {
			$args['cafecore_error'] = urlencode( $message );
		}

		Admin::finish( add_query_arg( $args, admin_url( 'admin.php' ) ) );
	}
}
