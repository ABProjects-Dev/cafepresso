<?php
/**
 * The one place a reservation is created or moved.
 *
 * Both the public form and the admin screen go through here. That is not tidiness:
 * it is the only way the two can be guaranteed to apply the same rules, and the
 * only way the double-booking check can run against the rows *just before* the
 * insert instead of against a stale list somebody read a page-load earlier.
 *
 * Concurrency on a shared host has no transactions to lean on, so the strategy is:
 *
 *   1. Re-read the day's bookings immediately before validating.
 *   2. Take a short-lived lock keyed by date+slot so two requests on the same slot
 *      serialise instead of both reading "free".
 *   3. Insert, then re-check: if the row we just wrote collides with a race winner,
 *      delete it and answer with the "taken" message.
 *
 * Step 3 is what makes the answer honest. A lock that silently expires, or a host
 * that ignores it (object cache disabled, two PHP workers, a database replica),
 * still cannot leave two parties holding one table.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\Reservations;

use CafePresso\CafeCore\Helpers\Sanitizer;
use CafePresso\CafeCore\Helpers\Str;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Validate → lock → insert → verify.
 */
final class Bookings {

	/** Seconds a booking lock is held before it expires on its own. */
	const LOCK_TTL = 10;

	/**
	 * Creates a booking from untrusted input.
	 *
	 * @param array<string,mixed> $input {
	 *     @type string $name       Guest name.
	 *     @type string $phone      Guest phone.
	 *     @type string $email      Optional.
	 *     @type int    $party_size Guests.
	 *     @type string $date       Y-m-d.
	 *     @type string $time       HH:MM.
	 *     @type int    $table_id   Chosen table, 0 for any.
	 *     @type string $notes      Optional.
	 *     @type string $source     web|admin|phone|walk_in.
	 * }
	 * @param bool     $is_admin Whether an owner is making the booking.
	 * @param int|null $now      Time reference.
	 * @return array{ok:bool,code:string,message:string,id:int,token:string,status:string,table_id:int}
	 */
	public static function create( array $input, bool $is_admin = false, ?int $now = null ): array {
		$now   = null === $now ? time() : $now;
		$name  = Str::squish( Sanitizer::text( isset( $input['name'] ) ? $input['name'] : '' ) );
		$phone = Sanitizer::phone( isset( $input['phone'] ) ? $input['phone'] : '' );
		$email = Sanitizer::email( isset( $input['email'] ) ? $input['email'] : '' );
		$party = isset( $input['party_size'] ) ? (int) $input['party_size'] : 0;
		$date  = trim( (string) ( isset( $input['date'] ) ? $input['date'] : '' ) );
		$time  = trim( (string) ( isset( $input['time'] ) ? $input['time'] : '' ) );
		$notes = Str::limit( Sanitizer::textarea( isset( $input['notes'] ) ? $input['notes'] : '' ), ReservationRepository::MAX_NOTE, '' );
		$table = isset( $input['table_id'] ) ? (int) $input['table_id'] : 0;
		$source = isset( $input['source'] ) ? Sanitizer::key( $input['source'] ) : ( $is_admin ? 'admin' : 'web' );

		if ( '' === $name ) {
			return self::fail( 'name', __( 'Please tell us your name.', 'cafepresso' ) );
		}

		if ( '' === $phone ) {
			return self::fail( 'phone', __( 'Please enter a phone number we can call.', 'cafepresso' ) );
		}

		// A table choice is only honoured when the owner enabled it (or when the
		// owner is the one booking: the boss may seat a guest anywhere).
		if ( ! $is_admin && ! Rules::allows_table_choice() ) {
			$table = 0;
		}

		$tables = TableRepository::all( true );

		if ( $tables && $table <= 0 ) {
			// No tables configured at all is fine (capacity-only mode); tables
			// configured but none chosen means "seat me anywhere".
			$table = 0;
		}

		$request = array(
			'date'       => $date,
			'time'       => $time,
			'party_size' => $party,
			'table_id'   => $table,
		);

		// Rate limit before any database work, so a bot cannot make us read rows.
		if ( ! $is_admin ) {
			$recent = ReservationRepository::for_phone( $phone, $now - HOUR_IN_SECONDS );

			if ( count( $recent ) >= Rules::form_rate_limit() ) {
				return self::fail( 'rate', __( 'You have already made several reservations. Please call us instead.', 'cafepresso' ) );
			}
		}

		$lock = self::lock( $date, $time, $party );

		if ( ! $lock ) {
			return self::fail( 'busy', __( 'Someone else is booking that time right now. Please try again.', 'cafepresso' ) );
		}

		try {
			$booked     = ReservationRepository::for_date( $date );
			$validation = Rules::validate( $request, $booked, $tables, $now, $is_admin );

			if ( empty( $validation['ok'] ) ) {
				self::unlock( $lock );

				return self::fail( (string) $validation['code'], (string) $validation['message'] );
			}

			$status = $is_admin ? ReservationStatus::CONFIRMED : Rules::initial_status();
			$minute = (int) $validation['minute'];
			$seat   = (int) $validation['table_id'];

			$id = ReservationRepository::create(
				array(
					'name'       => $name,
					'phone'      => $phone,
					'email'      => $email,
					'party_size' => $party,
					'date'       => $date,
					'minute'     => $minute,
					'table_id'   => $seat,
					'status'     => $status,
					'notes'      => $notes,
					'source'     => $source,
				)
			);

			if ( ! is_int( $id ) ) {
				self::unlock( $lock );

				// A failed insert on a chosen table is usually the unique
				// (reserved_for, table_id) key doing exactly its job.
				if ( 'db' === $id && $seat > 0 ) {
					return self::fail( 'table_taken', __( 'That table was just taken. Please pick another time.', 'cafepresso' ) );
				}

				return self::fail( (string) $id, self::create_error( (string) $id ) );
			}

			$row = ReservationRepository::find( $id );
			$tag = is_array( $row ) ? (string) $row['token'] : '';

			// Verify: if a racing request took the same table, back out. The row we
			// wrote is the newest, so we are the one who has to leave.
			if ( $seat > 0 && '' !== $tag && ! self::seat_still_ours( $tag, $seat, $minute, $date ) ) {
				ReservationRepository::delete( $id );
				self::unlock( $lock );

				return self::fail( 'table_taken', __( 'That table was just taken. Please pick another time.', 'cafepresso' ) );
			}

			self::unlock( $lock );
		} finally {
			self::forget( $lock );
		}

		$row = is_array( $row ?? null ) ? $row : ReservationRepository::find( $id );

		/**
		 * Fires after a reservation is created.
		 *
		 * @param int                 $id   Reservation id.
		 * @param array<string,mixed> $row  Stored row.
		 * @param bool                $is_admin Whether an owner created it.
		 */
		do_action( 'cafecore/reservation/created', $id, $row, $is_admin );

		return array(
			'ok'       => true,
			'code'     => '',
			'message'  => '',
			'id'       => $id,
			'token'    => is_array( $row ) ? (string) $row['token'] : '',
			'status'   => is_array( $row ) ? (string) $row['status'] : $status,
			'table_id' => is_array( $row ) ? (int) $row['table_id'] : $seat,
		);
	}

	/**
	 * Moves an existing booking to another time.
	 *
	 * The table travels with the booking: a reservation that sits at the window
	 * stays at the window, and a time when that table is taken is refused rather
	 * than answered by quietly seating the party somewhere else. Only an owner
	 * who names a table on the Move form moves the party to a different one, and
	 * that is a choice they made rather than one the system made for them.
	 *
	 * @param int      $id      Reservation id.
	 * @param string   $date    New date.
	 * @param string   $time    New time.
	 * @param int|null $now     Time reference.
	 * @param bool     $is_admin Whether an owner is moving it (skips the notice rule
	 *                           but never the double-booking rule).
	 * @param int      $table_id Table the owner chose, 0 to keep the current one.
	 * @return array{ok:bool,code:string,message:string,id:int,token:string,status:string,table_id:int}
	 */
	public static function reschedule( int $id, string $date, string $time, ?int $now = null, bool $is_admin = false, int $table_id = 0 ): array {
		$row = ReservationRepository::find( $id );

		if ( null === $row ) {
			return self::fail( 'not_found', __( 'That reservation no longer exists.', 'cafepresso' ) );
		}

		if ( ! ReservationStatus::is_open( (string) $row['status'] ) ) {
			return self::fail( 'closed_status', __( 'A cancelled or finished reservation cannot be moved.', 'cafepresso' ) );
		}

		$request = array(
			'date'       => $date,
			'time'       => $time,
			'party_size' => (int) $row['party_size'],
			'table_id'   => $is_admin && $table_id > 0 ? $table_id : (int) $row['table_id'],
		);

		$lock = self::lock( $date, $time, (int) $row['party_size'] );

		if ( ! $lock ) {
			return self::fail( 'busy', __( 'Someone else is booking that time right now. Please try again.', 'cafepresso' ) );
		}

		try {
			$booked = array_values(
				array_filter(
					ReservationRepository::for_date( $date ),
					static function ( array $candidate ) use ( $id ): bool {
						return (int) $candidate['id'] !== $id;
					}
				)
			);

			$validation = Rules::validate( $request, $booked, TableRepository::all( true ), $now, $is_admin );

			if ( empty( $validation['ok'] ) ) {
				// The reservation keeps its table or it does not move. Re-running the
				// check with "any table" used to move the party to a different table
				// without telling anyone — the host reads the table from the row, and
				// the guest was told their booking simply moved.
				if ( 'table_taken' === $validation['code'] ) {
					return self::fail(
						'table_taken',
						__( 'That table is already reserved at the new time. Pick a time when it is free, or move the other booking first.', 'cafepresso' )
					);
				}

				return self::fail( (string) $validation['code'], (string) $validation['message'] );
			}

			$moved = ReservationRepository::reschedule(
				$id,
				$date,
				(int) $validation['minute'],
				(int) $validation['table_id']
			);

			if ( ! $moved ) {
				return self::fail( 'db', __( 'The reservation could not be moved. Please try again.', 'cafepresso' ) );
			}
		} finally {
			self::unlock( $lock );
			self::forget( $lock );
		}

		$fresh = ReservationRepository::find( $id );

		do_action( 'cafecore/reservation/rescheduled', $id, is_array( $fresh ) ? $fresh : array(), $is_admin );

		return array(
			'ok'       => true,
			'code'     => '',
			'message'  => '',
			'id'       => $id,
			'token'    => is_array( $fresh ) ? (string) $fresh['token'] : '',
			'status'   => is_array( $fresh ) ? (string) $fresh['status'] : '',
			'table_id' => is_array( $fresh ) ? (int) $fresh['table_id'] : 0,
		);
	}

	/**
	 * Changes a status, refusing moves the transition table forbids.
	 *
	 * @param int    $id     Reservation id.
	 * @param string $status New status.
	 * @return array{ok:bool,code:string,message:string,from:string,to:string}
	 */
	public static function set_status( int $id, string $status ): array {
		$row  = ReservationRepository::find( $id );
		$target = ReservationStatus::normalize( $status );

		if ( null === $row ) {
			return array(
				'ok'      => false,
				'code'    => 'not_found',
				'message' => __( 'That reservation no longer exists.', 'cafepresso' ),
				'from'    => '',
				'to'      => '',
			);
		}

		$from = (string) $row['status'];

		if ( '' === $target || ! ReservationStatus::can_transition( $from, $target ) ) {
			return array(
				'ok'      => false,
				'code'    => 'transition',
				'message' => sprintf(
					/* translators: 1: current status, 2: requested status. */
					__( 'A reservation that is “%1$s” cannot become “%2$s”.', 'cafepresso' ),
					ReservationStatus::label( $from ),
					ReservationStatus::label( '' === $target ? $status : $target )
				),
				'from'    => $from,
				'to'      => $target,
			);
		}

		// Confirming a booking that is now in the past would seat nobody; allow it
		// (the owner may be catching up) but never silently release the table.
		if ( ! ReservationRepository::set_status( $id, $target ) ) {
			return array(
				'ok'      => false,
				'code'    => 'db',
				'message' => __( 'The reservation could not be updated. Please try again.', 'cafepresso' ),
				'from'    => $from,
				'to'      => $target,
			);
		}

		/**
		 * Fires after a reservation changes status.
		 *
		 * @param int    $id     Reservation id.
		 * @param string $to     New status.
		 * @param string $from   Previous status.
		 */
		do_action( 'cafecore/reservation/status', $id, $target, $from );

		return array(
			'ok'      => true,
			'code'    => '',
			'message' => '',
			'from'    => $from,
			'to'      => $target,
		);
	}

	/**
	 * Whether the just-inserted row still holds its table.
	 *
	 * Our own row is recognised by its token rather than its id: ids are the
	 * database's business, the token is ours, and the comparison has to be right
	 * even on a host whose ids are reused.
	 *
	 * @param string $token  Our row's token.
	 * @param int    $table  Table id.
	 * @param int    $minute Slot minute.
	 * @param string $date   Date.
	 * @return bool
	 */
	private static function seat_still_ours( string $token, int $table, int $minute, string $date ): bool {
		foreach ( ReservationRepository::for_date( $date ) as $row ) {
			if ( (string) $row['token'] === $token || (int) $row['table_id'] !== $table ) {
				continue;
			}

			if ( ! Availability::blocks( $row ) || ! Availability::overlaps( $row, $minute ) ) {
				continue;
			}

			// Someone else holds this table at this time: the earlier booking wins.
			return false;
		}

		return true;
	}

	/**
	 * Takes a short-lived lock for a slot.
	 *
	 * @param string $date   Y-m-d.
	 * @param string $time   HH:MM.
	 * @param int    $party  Party size (a large party may take a different table).
	 * @return string Lock key, '' when it could not be taken.
	 */
	private static function lock( string $date, string $time, int $party ): string {
		$key = self::lock_key( $date, $time, $party );

		if ( function_exists( 'add_option' ) ) {
			// add_option() is atomic in MySQL: the second writer gets false, which is
			// exactly the semantics a lock needs.
			$taken = add_option( $key, time(), '', false );

			if ( ! $taken ) {
				// An expired lock must not wedge the slot forever.
				$since = (int) get_option( $key, 0 );

				if ( $since > 0 && ( time() - $since ) > self::LOCK_TTL ) {
					delete_option( $key );

					return add_option( $key, time(), '', false ) ? $key : '';
				}

				return '';
			}
		}

		return $key;
	}

	/**
	 * @param string $key Lock key.
	 * @return void
	 */
	private static function unlock( string $key ): void {
		if ( '' !== $key ) {
			delete_option( $key );
		}
	}

	/**
	 * A lock that could not be released (a fatal elsewhere) is dropped here too, so
	 * a stuck option cannot block a slot for ten seconds after a normal request.
	 *
	 * @param string $key Lock key.
	 * @return void
	 */
	private static function forget( string $key ): void {
		self::unlock( $key );
	}

	/**
	 * @param string $date  Date.
	 * @param string $time  Time.
	 * @param int    $party Party.
	 * @return string
	 */
	private static function lock_key( string $date, string $time, int $party ): string {
		return 'cafecore_rlock_' . substr( sha1( $date . '|' . $time . '|' . $party ), 0, 20 );
	}

	/**
	 * Message for a repository error code.
	 *
	 * @param string $code Repository code.
	 * @return string
	 */
	private static function create_error( string $code ): string {
		$map = array(
			'name'  => __( 'Please tell us your name.', 'cafepresso' ),
			'phone' => __( 'Please enter a phone number we can call.', 'cafepresso' ),
			'date'  => __( 'Please choose a date.', 'cafepresso' ),
			'time'  => __( 'Please choose a time.', 'cafepresso' ),
		);

		return isset( $map[ $code ] ) ? $map[ $code ] : __( 'The reservation could not be saved. Please try again, or call us.', 'cafepresso' );
	}

	/**
	 * @param string $code    Code.
	 * @param string $message Message.
	 * @return array{ok:bool,code:string,message:string,id:int,token:string,status:string,table_id:int}
	 */
	private static function fail( string $code, string $message ): array {
		return array(
			'ok'       => false,
			'code'     => $code,
			'message'  => $message,
			'id'       => 0,
			'token'    => '',
			'status'   => '',
			'table_id' => 0,
		);
	}
}
