<?php
/**
 * The public reservation screen.
 *
 * A guest answers three things — how many, when, and who to call — and the page
 * never pretends to know more than it does: slots are filtered through the same
 * `Rules`/`Availability` pair the server uses when the form is submitted, so a
 * stale page cannot offer a slot that was taken while it sat open. If the owner
 * has turned reservations off, the page says so and offers the phone number; it
 * never renders a form that would only fail on submit.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\Frontend;

use CafePresso\CafeCore\Core\RedirectSignal;
use CafePresso\CafeCore\Core\Settings;
use CafePresso\CafeCore\Helpers\Input;
use CafePresso\CafeCore\Helpers\Jalali;
use CafePresso\CafeCore\Helpers\Pages;
use CafePresso\CafeCore\Helpers\Sanitizer;
use CafePresso\CafeCore\Helpers\View;
use CafePresso\CafeCore\Options\OpeningHours;
use CafePresso\CafeCore\Reservations\Availability;
use CafePresso\CafeCore\Reservations\Bookings;
use CafePresso\CafeCore\Reservations\ReservationRepository;
use CafePresso\CafeCore\Reservations\ReservationStatus;
use CafePresso\CafeCore\Reservations\Rules;
use CafePresso\CafeCore\Reservations\TableRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders `[cafecore_reservation_form]` and handles `cafecore_book_table`.
 */
final class Reservations {

	const SHORTCODE = 'cafecore_reservation_form';

	const ACTION = 'cafecore_book_table';

	const NONCE = 'cafecore_book_table';

	const CANCEL_ACTION = 'cafecore_cancel_reservation';

	const CANCEL_NONCE = 'cafecore_cancel_reservation';

	/** Query flag carrying the guest's booking token after a successful booking. */
	const LOOKUP_VAR = 'cafecore_booking';

	/**
	 * @return void
	 */
	public function register(): void {
		add_shortcode( self::SHORTCODE, array( $this, 'render_shortcode' ) );

		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle' ) ); // phpcs:ignore audit in handle().
		add_action( 'admin_post_nopriv_' . self::ACTION, array( $this, 'handle' ) ); // phpcs:ignore audit in handle().
		add_action( 'admin_post_' . self::CANCEL_ACTION, array( $this, 'handle_cancel' ) ); // phpcs:ignore audit in handle_cancel().
		add_action( 'admin_post_nopriv_' . self::CANCEL_ACTION, array( $this, 'handle_cancel' ) ); // phpcs:ignore audit in handle_cancel().

		add_filter( 'cafecore/frontend/assets/needed', array( $this, 'needs_assets' ) );
		add_filter( 'template_include', array( $this, 'template' ), 20 );
	}

	/**
	 * Uses the plugin's reservation template on the reservations page.
	 *
	 * @param string $template Theme's choice.
	 * @return string
	 */
	public function template( $template ): string {
		$template = (string) $template;
		$page_id  = (int) get_option( 'cafecore_page_reservations', 0 );

		if ( $page_id <= 0 || ! function_exists( 'is_page' ) || ! is_page( $page_id ) ) {
			return $template;
		}

		$own = CAFECORE_DIR . 'templates/page-reservations.php';

		return is_readable( $own ) ? $own : $template;
	}

	/**
	 * Whether the current page is the booking page — the calendar needs JS there.
	 *
	 * @param bool $needed Current decision.
	 * @return bool
	 */
	public function needs_assets( bool $needed ): bool {
		if ( $needed ) {
			return true;
		}

		$page_id = (int) get_option( 'cafecore_page_reservations', 0 );

		if ( $page_id > 0 && function_exists( 'is_page' ) && is_page( $page_id ) ) {
			return true;
		}

		$post = get_post();

		return $post instanceof \WP_Post && false !== strpos( (string) $post->post_content, '[' . self::SHORTCODE );
	}

	/**
	 * @param array<string,mixed>|string $atts Shortcode attributes.
	 * @return string
	 */
	public function render_shortcode( $atts = array() ): string {
		return $this->render();
	}

	/**
	 * URL of the reservations page, '' when the owner never created one.
	 *
	 * @return string
	 */
	public static function page_url(): string {
		return Pages::url( 'reservations' );
	}

	/**
	 * Markup for the booking screen.
	 *
	 * @return string
	 */
	public function render(): string {
		return View::render( 'reservations.php', $this->template_data() );
	}

	/**
	 * Data for templates/reservations.php.
	 *
	 * @return array<string,mixed>
	 */
	public function template_data(): array {
		// The controller for this markup; the page template renders it through
		// here as well as the shortcode.
		Assets::controller( Assets::RESERVATION_HANDLE );

		$now      = time();
		$date     = $this->requested_date( $now );
		$party    = $this->requested_party();
		$tables   = TableRepository::all( true );
		$booked   = ReservationRepository::for_date( $date );
		$slots    = $this->slot_data( $date, $party, $booked, $tables, $now );
		$open     = Rules::enabled() && OpeningHours::is_open_on( $date ) && Rules::weekday_allowed( $date );
		$lookup   = $this->lookup();

		$data = array(
			'enabled'        => Rules::enabled(),
			'date'           => $date,
			'party'          => $party,
			'parties'        => range( 1, Rules::max_party() ),
			'slots'          => $slots,
			'open'           => $open,
			'tables'         => $tables,
			'table_choice'   => Rules::allows_table_choice() && count( $tables ) > 1,
			// A guest who scanned the sticker on a table starts with that table
			// picked — but only when the owner lets guests choose one at all.
			'table_id'       => $this->scanned_table_id( $tables ),
			// The script re-filters slots when the party size changes. It needs the
			// seat count of every table to do that, and the table picker is not
			// rendered when the owner switched table choice off — so the capacities
			// travel with the markup instead of being scraped from a select that
			// may not exist.
			'capacities'     => $this->capacities( $tables ),
			'days'           => $this->days( $now ),
			'max_party'      => Rules::max_party(),
			'min_notice'     => Rules::min_notice(),
			'max_days'       => Rules::max_days_ahead(),
			'requires_approval' => Rules::requires_approval(),
			'action'         => admin_url( 'admin-post.php' ),
			'nonce_action'   => self::NONCE,
			'phone'          => (string) Settings::get( 'contact.phone', '' ),
			'lookup'         => $lookup,
			'error'          => Sanitizer::text( Input::get_string( 'cafecore_error' ) ),
			'notice'         => $this->notice(),
			'cancel_action'  => admin_url( 'admin-post.php' ),
			'cancel_nonce'   => self::CANCEL_NONCE,
			'terms'          => __( 'We hold your table for 15 minutes after the booking time. For larger groups, please call us.', 'cafepresso' ),
		);

		/**
		 * Filters the reservation template data.
		 *
		 * @param array<string,mixed> $data Template data.
		 */
		return (array) apply_filters( 'cafecore/frontend/reservations/data', $data );
	}

	/**
	 * The scanned table's id, 0 when there is none to pick.
	 *
	 * @param array<int,array<string,mixed>> $tables Active tables.
	 * @return int
	 */
	private function scanned_table_id( array $tables ): int {
		if ( ! Rules::allows_table_choice() || count( $tables ) < 2 ) {
			return 0;
		}

		$table = ScannedTable::current();

		if ( null === $table ) {
			return 0;
		}

		foreach ( $tables as $candidate ) {
			if ( (int) $candidate['id'] === (int) $table['id'] ) {
				return (int) $table['id'];
			}
		}

		return 0;
	}

	/**
	 * Table id => seats, for the script.
	 *
	 * @param array<int,array<string,mixed>> $tables Active tables.
	 * @return array<int,int>
	 */
	private function capacities( array $tables ): array {
		$out = array();

		foreach ( $tables as $table ) {
			$out[ (int) $table['id'] ] = (int) $table['capacity'];
		}

		return $out;
	}

	/**
	 * Slots with what is still free, for the template and for JS.
	 *
	 * @param string                         $date   Y-m-d.
	 * @param int                            $party  Guests.
	 * @param array<int,array<string,mixed>> $booked Bookings for the date.
	 * @param array<int,array<string,mixed>> $tables Tables.
	 * @param int                            $now    Time reference.
	 * @return array<int,array{time:string,minute:int,left:int,tables:int[],label:string,disabled:bool}>
	 */
	private function slot_data( string $date, int $party, array $booked, array $tables, int $now ): array {
		$out = array();

		foreach ( Availability::slots( $date, $party, $booked, $tables, $now ) as $slot ) {
			$left = (int) $slot['left'];

			$out[] = array(
				'time'     => $slot['time'],
				'minute'   => (int) $slot['minute'],
				'left'     => $left,
				// "20 seats left" on every slot is noise; a number only helps when it
				// is nearly gone. `left` stays exact for the script, which needs it.
				'show_left' => $left > 4 ? 0 : $left,
				'tables'   => array_values( array_map( 'intval', (array) $slot['tables'] ) ),
				'label'    => Rules::time_label( (int) $slot['minute'] ),
				'disabled' => false,
			);
		}

		// When the requested party has no table, show the times anyway but disabled
		// with the reason: hiding them makes the page look broken.
		if ( ! $out && $date !== '' ) {
			foreach ( Rules::slots( $date, $now ) as $slot ) {
				$reason = Availability::evaluate( $date, (int) $slot['minute'], max( 1, $party ), $booked, $tables );

				$out[] = array(
					'time'     => $slot['time'],
					'minute'   => (int) $slot['minute'],
					'left'     => 0,
					'tables'   => array(),
					'label'    => Rules::time_label( (int) $slot['minute'] ),
					'disabled' => true,
					'reason'   => (string) $reason['message'],
				);
			}
		}

		return $out;
	}

	/**
	 * The dates the picker offers, with a cheap "has any room" flag.
	 *
	 * @param int $now Time reference.
	 * @return array<int,array{date:string,label:string,weekday:string,closed:bool,today:bool}>
	 */
	private function days( int $now ): array {
		$out   = array();
		$today = (string) wp_date( 'Y-m-d', $now );

		for ( $offset = 0; $offset <= Rules::max_days_ahead(); $offset++ ) {
			// Whole days in the site's timezone. `strtotime()` reads the date in
			// PHP's own timezone (UTC under WordPress), which put the picker a
			// day out for every site west of Greenwich, and lost or repeated a
			// day across a daylight-saving change.
			$stamp = OpeningHours::shift_date( $today, $offset );
			$date  = null === $stamp ? '' : (string) wp_date( 'Y-m-d', $stamp );

			if ( '' === $date ) {
				continue;
			}

			$out[] = array(
				'date'    => $date,
				'label'   => Rules::short_date( $date ),
				'weekday' => Jalali::display( (int) $stamp, 'D' ),
				'closed'  => ! Rules::weekday_allowed( $date ) || ! OpeningHours::is_open_on( $date ) || ! Rules::date_allowed( $date, $now ),
				'today'   => 0 === $offset,
			);
		}

		return $out;
	}

	/**
	 * The date the guest asked for, clamped to the booking window.
	 *
	 * @param int $now Time reference.
	 * @return string
	 */
	private function requested_date( int $now ): string {
		$date = Input::get_key( 'cafecore_date', '' );

		if ( '' === $date || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) || ! Rules::date_allowed( $date, $now ) ) {
			$date = (string) wp_date( 'Y-m-d', $now );
		}

		return $date;
	}

	/**
	 * @return int
	 */
	private function requested_party(): int {
		$party = Input::get_int( 'cafecore_party', 1, Rules::max_party(), 2 );

		return max( 1, $party );
	}

	/**
	 * A booking found from the token in the URL — the guest's own confirmation.
	 *
	 * @return array<string,mixed>|null
	 */
	private function lookup(): ?array {
		$token = Input::get_string( self::LOOKUP_VAR, '' );

		if ( '' === $token ) {
			return null;
		}

		$row = ReservationRepository::by_token( $token );

		if ( null === $row ) {
			return null;
		}

		$row['status_label'] = ReservationStatus::label( (string) $row['status'] );
		$row['date_label']   = Rules::date_label( (string) $row['date'] );
		$row['time_label']   = Rules::time_label( (int) $row['slot_minute'] );
		$row['table_name']   = '';

		if ( (int) $row['table_id'] > 0 ) {
			$table = TableRepository::find( (int) $row['table_id'] );

			if ( null !== $table ) {
				$row['table_name'] = (string) $table['name'];
			}
		}

		$row['can_cancel'] = ReservationStatus::can_transition( (string) $row['status'], ReservationStatus::CANCELLED );

		return $row;
	}

	/**
	 * Success / cancellation banner from the query string.
	 *
	 * @return array{type:string,text:string}|null
	 */
	private function notice(): ?array {
		// Read-only flags our own redirects append; nothing is written on their word.
		$booked    = '1' === Input::get_key( 'cafecore_booked' );
		$cancelled = '1' === Input::get_key( 'cafecore_cancelled' );

		if ( $booked ) {
			return array(
				'type' => 'success',
				'text' => Rules::requires_approval()
					? __( 'Your request is in. We will call you to confirm.', 'cafepresso' )
					: __( 'Your table is booked. See you soon!', 'cafepresso' ),
			);
		}

		if ( $cancelled ) {
			return array(
				'type' => 'info',
				'text' => __( 'Your reservation has been cancelled.', 'cafepresso' ),
			);
		}

		return null;
	}

	/**
	 * Handles a submitted booking form.
	 *
	 * @return void
	 */
	public function handle(): void {
		check_admin_referer( self::NONCE );

		$result = Bookings::create(
			array(
				'name'       => Input::post_string( 'cafecore_name' ),
				'phone'      => Input::post_string( 'cafecore_phone' ),
				'email'      => Input::post_string( 'cafecore_email' ),
				'party_size' => Input::post_int( 'cafecore_party_size', 1, Rules::max_party(), 0 ),
				'date'       => Input::post_key( 'cafecore_date', '' ),
				'time'       => Input::post_string( 'cafecore_time' ),
				'table_id'   => Input::post_int( 'cafecore_table_id', 0, PHP_INT_MAX, 0 ),
				'notes'      => Input::post_textarea( 'cafecore_notes' ),
				'source'     => 'web',
			),
			false
		);

		if ( empty( $result['ok'] ) ) {
			$this->back( (string) $result['message'], (string) Input::post_key( 'cafecore_date', '' ) );
		}

		$url = add_query_arg(
			array(
				'cafecore_booked' => '1',
				self::LOOKUP_VAR  => urlencode( (string) $result['token'] ),
			),
			$this->page_url_or_home()
		);

		wp_safe_redirect( $url );

		if ( defined( 'CAFECORE_TESTS' ) && CAFECORE_TESTS ) {
			throw new RedirectSignal( $url );
		}

		exit;
	}

	/**
	 * Handles a guest cancelling their own booking from the token link.
	 *
	 * The token is the credential: it is 32 random characters, only the guest and
	 * the owner ever see it, and it authorises exactly one action — cancelling the
	 * booking it belongs to.
	 *
	 * @return void
	 */
	public function handle_cancel(): void {
		check_admin_referer( self::CANCEL_NONCE );

		$token = Input::post_string( 'cafecore_token' );
		$row   = ReservationRepository::by_token( $token );

		if ( null === $row || ! ReservationStatus::can_transition( (string) $row['status'], ReservationStatus::CANCELLED ) ) {
			$this->back( __( 'That reservation cannot be cancelled here. Please call us.', 'cafepresso' ), '' );
		}

		$result = Bookings::set_status( (int) $row['id'], ReservationStatus::CANCELLED );

		if ( empty( $result['ok'] ) ) {
			$this->back( (string) $result['message'], '' );
		}

		$url = add_query_arg(
			array(
				'cafecore_cancelled' => '1',
				self::LOOKUP_VAR     => urlencode( (string) $row['token'] ),
			),
			$this->page_url_or_home()
		);

		wp_safe_redirect( $url );

		if ( defined( 'CAFECORE_TESTS' ) && CAFECORE_TESTS ) {
			throw new RedirectSignal( $url );
		}

		exit;
	}

	/**
	 * @return string
	 */
	private function page_url_or_home(): string {
		$url = self::page_url();

		if ( '' !== $url ) {
			return $url;
		}

		return function_exists( 'home_url' ) ? home_url( '/' ) : '';
	}

	/**
	 * Sends the guest back to the form with the message and their choices kept.
	 *
	 * @param string $message Error text.
	 * @param string $date    Date they picked.
	 * @return void
	 */
	private function back( string $message, string $date ): void {
		$args = array( 'cafecore_error' => urlencode( $message ) );

		if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
			$args['cafecore_date'] = $date;
		}

		$target = add_query_arg( $args, $this->page_url_or_home() );

		wp_safe_redirect( $target );

		if ( defined( 'CAFECORE_TESTS' ) && CAFECORE_TESTS ) {
			throw new RedirectSignal( $target );
		}

		exit;
	}
}
