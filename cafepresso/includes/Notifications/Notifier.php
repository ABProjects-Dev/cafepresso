<?php
/**
 * Turns plugin events into notification messages.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\Notifications;

use CafePresso\CafeCore\Core\Settings;
use CafePresso\CafeCore\Helpers\Pages;
use CafePresso\CafeCore\Integrations\WooCommerce;
use CafePresso\CafeCore\Orders\OrderList;
use CafePresso\CafeCore\Orders\OrderStatus;
use CafePresso\CafeCore\Reservations\ReservationRepository;
use CafePresso\CafeCore\Reservations\ReservationStatus;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The one place that knows what a sentence about a booking or an order says.
 *
 * Two audiences, two tones:
 *
 *  - **The owner** gets facts and a way to act: who, how many, when, which table,
 *    and a link to the day sheet.
 *  - **The guest** gets reassurance and one link: "your table is booked for
 *    Friday at 8, here is how to cancel it".
 *
 * Both are plain text with no markup, because the same string goes to email, SMS
 * and WhatsApp. Anything that needs a table or a button belongs on the page the
 * message links to.
 *
 * Every handler is wired to a real plugin action in `register()`, so the
 * notification layer has no idea the booking code exists and the booking code has
 * no idea this class exists.
 */
final class Notifier {

	/**
	 * @return void
	 */
	public function register(): void {
		add_action( 'cafecore/reservation/created', array( $this, 'reservation_created' ), 10, 3 );
		add_action( 'cafecore/reservation/status', array( $this, 'reservation_status' ), 10, 3 );
		add_action( 'cafecore/order/created', array( $this, 'order_created' ), 10, 2 );
		add_action( 'cafecore/order/status', array( $this, 'order_status' ), 10, 3 );

		// The contact form asks this class to take the message over. Returning true
		// from `cafecore/contact/handled` stops the form sending its own mail, so
		// the message goes through the log, the channels and the retry queue like
		// everything else.
		add_filter( 'cafecore/contact/handled', array( $this, 'contact_handled' ), 10, 4 );

		add_action( 'cafecore_notification_retry', array( Retry::class, 'run' ) );
	}

	/**
	 * A new booking.
	 *
	 * @param int                 $id        Reservation id.
	 * @param array<string,mixed> $row       Stored row.
	 * @param bool                $is_admin  Whether the owner created it.
	 * @return void
	 */
	public function reservation_created( int $id, $row = array(), bool $is_admin = false ): void {
		$row = is_array( $row ) && $row ? $row : ReservationRepository::find( $id );

		if ( ! is_array( $row ) ) {
			return;
		}

		$when  = $this->reservation_when( $row );
		$party = (int) $row['party_size'];
		$name  = (string) $row['customer_name'];
		$table = $this->table_name( (int) $row['table_id'] );

		$admin_body = implode(
			"\n",
			array_filter(
				array(
					sprintf(
						/* translators: 1: guest name, 2: party size. */
						__( '%1$s booked a table for %2$d.', 'cafepresso' ),
						$name,
						$party
					),
					$when,
					'' !== $table ? sprintf(
						/* translators: %s: table name. */
						__( 'Table: %s', 'cafepresso' ),
						$table
					) : '',
					'' !== (string) $row['customer_phone'] ? sprintf(
						/* translators: %s: phone number. */
						__( 'Phone: %s', 'cafepresso' ),
						(string) $row['customer_phone']
					) : '',
					'' !== (string) $row['notes'] ? sprintf(
						/* translators: %s: guest note. */
						__( 'Note: %s', 'cafepresso' ),
						(string) $row['notes']
					) : '',
					ReservationStatus::label( (string) $row['status'] ),
				)
			)
		);

		$this->dispatch(
			new Event(
				'reservation_new',
				Event::AUDIENCE_ADMIN,
				sprintf(
					/* translators: 1: guest name, 2: party size. */
					__( 'New reservation: %1$s, %2$d guests', 'cafepresso' ),
					$name,
					$party
				),
				$admin_body,
				array(),
				array(
					__( 'Reservations', 'cafepresso' ) => $this->admin_url( 'cafecore-reservations', array( 'date' => (string) $row['date'] ) ),
					__( 'Cancel for the guest', 'cafepresso' ) => Pages::url( 'reservations', array( 'cafecore_booking' => (string) $row['token'] ) ),
				),
				array(
					'reservation_id' => $id,
					'status'         => (string) $row['status'],
					'party_size'     => $party,
					'date'           => (string) $row['date'],
					'time'           => (string) $row['time'],
					'created_by'     => $is_admin ? 'admin' : 'web',
				)
			)
		);

		// The guest confirmation depends on whether the cafe auto-approves. Sending
		// "confirmed" before the owner approved is the single most damaging lie a
		// booking system can tell, so the wording follows the status.
		self::reservation_customer_message( $row, 'reservation_new' );
	}

	/**
	 * A booking changed status.
	 *
	 * @param int    $id   Reservation id.
	 * @param string $to   New status.
	 * @param string $from Previous status.
	 * @return void
	 */
	public function reservation_status( int $id, string $to, string $from = '' ): void {
		$row = ReservationRepository::find( $id );

		if ( ! is_array( $row ) ) {
			return;
		}

		$key = ReservationStatus::CONFIRMED === $to
			? 'reservation_confirmed'
			: ( ReservationStatus::CANCELLED === $to || ReservationStatus::NO_SHOW === $to ? 'reservation_cancelled' : '' );

		// Seated/completed are service-time statuses the guest does not need a
		// message about, and `pending` is where a booking starts.
		if ( '' === $key ) {
			return;
		}

		self::reservation_customer_message( $row, $key, $from );
	}

	/**
	 * The message a guest receives about their own booking.
	 *
	 * @param array<string,mixed> $row  Row.
	 * @param string              $key  Event key.
	 * @param string              $from Previous status, for a cancellation.
	 * @return void
	 */
	public static function reservation_customer_message( array $row, string $key, string $from = '' ): void {
		self::instance()->send_reservation_message( $row, $key, $from );
	}

	/**
	 * @param array<string,mixed> $row  Row.
	 * @param string              $key  Event key.
	 * @param string              $from Previous status.
	 * @return void
	 */
	private function send_reservation_message( array $row, string $key, string $from = '' ): void {
		$when  = $this->reservation_when( $row );
		$party = (int) $row['party_size'];

		$subject = '';

		switch ( $key ) {
			case 'reservation_confirmed':
				$subject = __( 'Your table is confirmed', 'cafepresso' );
				break;

			case 'reservation_cancelled':
				$subject = __( 'Your reservation was cancelled', 'cafepresso' );
				break;

			default:
				$subject = ReservationStatus::PENDING === (string) $row['status']
					? __( 'We received your reservation request', 'cafepresso' )
					: __( 'Your table is booked', 'cafepresso' );
		}

		$body = array(
			sprintf(
				/* translators: %s: guest name. */
				__( 'Hello %s,', 'cafepresso' ),
				(string) $row['customer_name']
			),
			$when,
			sprintf(
				/* translators: %d: party size. */
				_n( 'Party of %d.', 'Party of %d.', $party, 'cafepresso' ),
				$party
			),
		);

		if ( ReservationStatus::PENDING === (string) $row['status'] && 'reservation_new' === $key ) {
			$body[] = __( 'The cafe will confirm shortly. Nothing else is needed from you.', 'cafepresso' );
		}

		if ( 'reservation_cancelled' === $key ) {
			$body[] = __( 'If this was a mistake, call us and we will find you another table.', 'cafepresso' );
		}

		$links = array();

		if ( 'reservation_cancelled' !== $key && '' !== (string) $row['token'] ) {
			$links[ __( 'Change or cancel', 'cafepresso' ) ] = Pages::url( 'reservations', array( 'cafecore_booking' => (string) $row['token'] ) );
		}

		$this->dispatch(
			new Event(
				$key,
				Event::AUDIENCE_CUSTOMER,
				$subject,
				implode( "\n", $body ),
				array(
					'name'  => (string) $row['customer_name'],
					'email' => (string) $row['customer_email'],
					'phone' => (string) $row['customer_phone'],
				),
				$links,
				array(
					'reservation_id' => (int) $row['id'],
					'status'         => (string) $row['status'],
					'from'           => $from,
				)
			)
		);
	}

	/**
	 * A new order.
	 *
	 * @param int    $order_id Order id.
	 * @param string $service  Service type.
	 * @return void
	 */
	public function order_created( int $order_id, string $service = '' ): void {
		$order = $this->normalize_order( $order_id );

		if ( null === $order ) {
			return;
		}

		$lines = array();

		foreach ( (array) $order['items'] as $item ) {
			$lines[] = sprintf( '%1$d × %2$s', (int) $item['quantity'], (string) $item['name'] );

			if ( '' !== (string) $item['options'] ) {
				$lines[ count( $lines ) - 1 ] .= ' (' . (string) $item['options'] . ')';
			}
		}

		$body = array(
			sprintf(
				/* translators: %s: order number. */
				__( 'Order #%s just came in.', 'cafepresso' ),
				(string) $order['id']
			),
			implode( "\n", $lines ),
			'' !== (string) $order['destination'] ? sprintf(
				/* translators: %s: service and address. */
				__( 'Where: %s', 'cafepresso' ),
				(string) $order['destination']
			) : '',
			'' !== (string) $order['phone'] ? sprintf(
				/* translators: %s: phone number. */
				__( 'Phone: %s', 'cafepresso' ),
				(string) $order['phone']
			) : '',
			'' !== (string) $order['note'] ? sprintf(
				/* translators: %s: guest note. */
				__( 'Note: %s', 'cafepresso' ),
				(string) $order['note']
			) : '',
			(string) $order['total_label'],
		);

		$this->dispatch(
			new Event(
				'order_new',
				Event::AUDIENCE_ADMIN,
				sprintf(
					/* translators: 1: order number, 2: total. */
					__( 'New order #%1$s — %2$s', 'cafepresso' ),
					(string) $order['id'],
					(string) $order['total_label']
				),
				implode( "\n", array_filter( array_map( 'strval', $body ) ) ),
				array( 'phone' => (string) $order['phone'] ),
				array(
					__( 'Open the order', 'cafepresso' ) => $this->admin_url( 'cafecore-orders', array( 'order' => (string) $order['id'] ) ),
				),
				array(
					'order_id' => (int) $order['id'],
					'service'  => (string) ( $service ?: $order['service'] ),
					'status'   => (string) $order['status'],
				)
			)
		);
	}

	/**
	 * An order moved to another status.
	 *
	 * Only the statuses a guest cares about are announced: received is what the
	 * order starts at, and completed is announced once.
	 *
	 * @param int    $order_id Order id.
	 * @param string $to       New status.
	 * @param string $from     Previous status.
	 * @return void
	 */
	public function order_status( int $order_id, string $to = '', string $from = '' ): void {
		$slug = OrderStatus::normalize( $to );

		// `normalize()` returns the *short* slug ("received"), while the constants
		// carry the stored prefix ("cp-received") — comparing against the constant
		// here announced every new order twice.
		if ( '' === $slug || 'received' === $slug || $slug === OrderStatus::normalize( $from ) ) {
			return;
		}

		$order = $this->normalize_order( $order_id );

		if ( null === $order ) {
			return;
		}

		$this->dispatch(
			new Event(
				'order_status',
				Event::AUDIENCE_ADMIN,
				sprintf(
					/* translators: 1: order number, 2: status label. */
					__( 'Order #%1$s is now “%2$s”', 'cafepresso' ),
					(string) $order['id'],
					OrderStatus::label( $to )
				),
				sprintf(
					/* translators: 1: previous status, 2: new status. */
					__( 'The order moved from “%1$s” to “%2$s”.', 'cafepresso' ),
					'' === $from ? __( 'new', 'cafepresso' ) : OrderStatus::label( $from ),
					OrderStatus::label( $to )
				),
				array( 'phone' => (string) $order['phone'] ),
				array(
					__( 'Open the order', 'cafepresso' ) => $this->admin_url( 'cafecore-orders', array( 'order' => (string) $order['id'] ) ),
				),
				array(
					'order_id' => (int) $order['id'],
					'status'   => $slug,
					'from'     => $from,
				)
			)
		);
	}

	/**
	 * Takes over the contact form's message.
	 *
	 * The filter contract is `(handled, name, email, message)`. Returning true means
	 * "the plugin took responsibility", so the form stops sending its own mail.
	 * The message still reaches the owner even when every channel is off: it is in
	 * the log, masked.
	 *
	 * @param bool   $handled Current answer.
	 * @param string $name    Sender.
	 * @param string $email   Sender email.
	 * @param string $message Message.
	 * @return bool
	 */
	public function contact_handled( $handled, $name = '', $email = '', $message = '' ): bool {
		$name    = (string) $name;
		$email   = (string) $email;
		$message = (string) $message;

		if ( '' === trim( $message ) ) {
			return (bool) $handled;
		}

		/*
		 * Claiming the message is unconditional — this method returning false would
		 * hand the guest's words back to `wp_mail()` — but a *silent* drop is not
		 * acceptable. Phase 8 shipped `contact_message` outside the default enabled
		 * events while claiming the message here, so on a fresh install every contact
		 * message went nowhere: no email, no log row, no trace. The default is fixed,
		 * and this guard keeps an owner who deliberately turns the event off from
		 * losing messages without a sign: one log row says so, and the site admin
		 * still gets the words by plain mail.
		 */
		if ( ! ( new Dispatcher() )->event_enabled( 'contact_message' ) ) {
			Log::record(
				new Event(
					'contact_message',
					Event::AUDIENCE_ADMIN,
					__( 'Contact form message (event disabled)', 'cafepresso' ),
					__( 'The contact message event is turned off in the notification settings, so it was mailed to the site admin directly instead.', 'cafepresso' ),
					array( 'name' => $name, 'email' => $email )
				),
				'email',
				Log::STATUS_SKIPPED,
				__( 'The contact message event is turned off; the message was sent by wp_mail() instead.', 'cafepresso' )
			);

			return false;
		}

		$this->dispatch(
			new Event(
				'contact_message',
				Event::AUDIENCE_ADMIN,
				sprintf(
					/* translators: %s: sender name. */
					__( 'Contact form message from %s', 'cafepresso' ),
					'' !== $name ? $name : __( 'a visitor', 'cafepresso' )
				),
				$message,
				array(
					'name'  => $name,
					'email' => $email,
				),
				array(),
				array( 'has_email' => '' !== $email )
			)
		);

		return true;
	}

	/**
	 * Sends an event unless a filter says otherwise.
	 *
	 * @param Event $event Event.
	 * @return void
	 */
	private function dispatch( Event $event ): void {
		( new Dispatcher() )->dispatch( $event );
	}

	/**
	 * "Friday 12 December at 20:00" for a stored row.
	 *
	 * @param array<string,mixed> $row Row.
	 * @return string
	 */
	private function reservation_when( array $row ): string {
		$date = (string) $row['date'];
		$time = (string) $row['time'];

		$stamp = strtotime( $date . ' ' . $time . ' UTC' );

		if ( false === $stamp ) {
			return $date . ' ' . $time;
		}

		// Formatted in the site's timezone; the stored value is UTC.
		$format = (string) apply_filters( 'cafecore/notifications/date_format', 'l j F, H:i' );

		return function_exists( 'wp_date' ) ? (string) wp_date( $format, $stamp ) : gmdate( $format, $stamp );
	}

	/**
	 * Table name for a booking, or ''.
	 *
	 * @param int $table_id Table id.
	 * @return string
	 */
	private function table_name( int $table_id ): string {
		if ( $table_id <= 0 || ! class_exists( 'CafePresso\\CafeCore\\Reservations\\TableRepository' ) ) {
			return '';
		}

		$table = \CafePresso\CafeCore\Reservations\TableRepository::find( $table_id );

		return is_array( $table ) ? (string) $table['name'] : '';
	}

	/**
	 * Normalises a WooCommerce order for the message, or null.
	 *
	 * @param int $order_id Order id.
	 * @return array<string,mixed>|null
	 */
	private function normalize_order( int $order_id ): ?array {
		if ( $order_id <= 0 ) {
			return null;
		}

		$order = function_exists( 'wc_get_order' ) ? wc_get_order( $order_id ) : null;
		$data  = OrderList::normalize( $order );

		if ( null === $data ) {
			return null;
		}

		$data['total_label'] = number_format_i18n( (float) $data['total'] );

		return $data;
	}

	/**
	 * An admin URL for a screen, with query args.
	 *
	 * @param string                $page Page slug.
	 * @param array<string,string>  $args Query args.
	 * @return string
	 */
	private function admin_url( string $page, array $args = array() ): string {
		return (string) add_query_arg( array_merge( array( 'page' => $page ), $args ), admin_url( 'admin.php' ) );
	}

	/**
	 * The shared instance, so the static guest helper can reach the private
	 * formatter without making every method public.
	 *
	 * @return Notifier
	 */
	private static function instance(): Notifier {
		static $instance = null;

		if ( null === $instance ) {
			$instance = new self();
		}

		return $instance;
	}
}
