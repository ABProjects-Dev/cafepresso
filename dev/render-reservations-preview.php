<?php
/**
 * Renders a static preview of the booking page and the two admin screens.
 *
 * Same idea as dev/render-checkout-preview.php: the real templates, sample data,
 * and a standalone HTML file with the real CSS, so the look can be reviewed (and
 * the markup inspected by jsdom) without WordPress.
 *
 * Usage:  php dev/render-reservations-preview.php [output-dir]
 *         (default: dev/reservations-preview)
 *
 * @package CafePresso\DevTools
 */

declare(strict_types=1);

$root = dirname( __DIR__ );

// `require_once`: tools/check-accessibility.php renders the previews in-process.
require_once $root . '/cafepresso/tests/bootstrap.php';

use CafePresso\CafeCore\Core\Settings;
use CafePresso\CafeCore\Frontend\Reservations as FrontendReservations;
use CafePresso\CafeCore\Helpers\View;
use CafePresso\CafeCore\Options\SpecialHours;
use CafePresso\CafeCore\Reservations\Calendar;
use CafePresso\CafeCore\Reservations\ReservationRepository;
use CafePresso\CafeCore\Reservations\ReservationStatus;
use CafePresso\CafeCore\Reservations\Rules;
use CafePresso\CafeCore\Reservations\TableRepository;

$output = $argv[1] ?? $root . '/dev/reservations-preview';

if ( ! is_dir( $output ) && ! mkdir( $output, 0755, true ) && ! is_dir( $output ) ) {
	fwrite( STDERR, "Could not create {$output}\n" );
	exit( 1 );
}

cafecore_test_reset();
SpecialHours::flush_cache();

$week = array();

foreach ( array( 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday' ) as $day ) {
	$week[ $day ] = array(
		'closed' => 'friday' === $day,
		'open'   => '09:00',
		'close'  => '23:00',
	);
}

Settings::update(
	array(
		'hours'        => array(
			'weekly'           => $week,
			'slot_resolution'  => 30,
			'last_reservation' => 30,
		),
		'reservations' => array(
			'enabled'            => true,
			'max_party_size'     => 8,
			'min_notice_minutes' => 60,
			'max_days_ahead'     => 14,
			'require_approval'   => true,
			'allow_table_choice' => true,
			'daily_capacity'     => 20,
			'turn_minutes'       => 90,
			'closed_weekdays'    => array( 'friday' ),
			'form_rate_limit'    => 5,
		),
		'general'      => array(
			'business_name'  => 'Kafé Neshiman',
			'numeral_system' => 'latin',
		),
		'contact'      => array( 'phone' => '021 8877 6655' ),
	)
);

$tables = array();

foreach ( array( array( 'Window 1', 'w1', 2 ), array( 'Window 2', 'w2', 2 ), array( 'Terrace', 't1', 4 ), array( 'Long table', 'l1', 6 ) ) as $spec ) {
	$tables[] = TableRepository::save(
		array(
			'name'      => $spec[0],
			'code'      => $spec[1],
			'capacity'  => $spec[2],
			'zone'      => 'terrace' === $spec[1][0] ? 'Terrace' : 'Inside',
			'is_active' => true,
		)
	);
}

$date = (string) wp_date( 'Y-m-d', time() + DAY_IN_SECONDS );

ReservationRepository::create(
	array(
		'name'       => 'Neda Ahmadi',
		'phone'      => '0912 111 2233',
		'party_size' => 2,
		'date'       => $date,
		'minute'     => 1080,
		'table_id'   => (int) $tables[0],
		'status'     => ReservationStatus::CONFIRMED,
		'notes'      => 'Window seat, please.',
	)
);

ReservationRepository::create(
	array(
		'name'       => 'Reza Karimi',
		'phone'      => '0912 444 5566',
		'party_size' => 5,
		'date'       => $date,
		'minute'     => 1200,
		'table_id'   => (int) $tables[3],
		'status'     => ReservationStatus::PENDING,
	)
);

ReservationRepository::create(
	array(
		'name'       => 'Canceled Guest',
		'phone'      => '0912 777 8899',
		'party_size' => 3,
		'date'       => $date,
		'minute'     => 1140,
		'table_id'   => (int) $tables[2],
		'status'     => ReservationStatus::CANCELLED,
	)
);

$booked = ReservationRepository::for_date( $date );
$grid   = Calendar::day( $date, $booked, TableRepository::all( true ) );

$template = static function ( string $title, string $body, string $css ): string {
	return '<!doctype html><html lang="en"><head><meta charset="utf-8">'
		. '<meta name="viewport" content="width=device-width, initial-scale=1">'
		. '<title>' . htmlspecialchars( $title, ENT_QUOTES ) . '</title>'
		. '<style>' . $css . '</style></head><body>' . $body . '</body></html>';
};

file_put_contents( $output . '/frontend.css', (string) file_get_contents( $root . '/cafepresso/assets/css/frontend.css' ) );
file_put_contents( $output . '/admin.css', (string) file_get_contents( $root . '/cafepresso/assets/css/admin.css' ) );

$frontend = ( new FrontendReservations() )->render();

file_put_contents(
	$output . '/booking.html',
	$template(
		'Booking',
		'<div style="max-width:900px;margin:0 auto;padding:24px">' . $frontend . '</div>',
		(string) file_get_contents( $root . '/cafepresso/assets/css/frontend.css' )
	)
);

$admin_css = (string) file_get_contents( $root . '/cafepresso/assets/css/admin.css' );

$rows = array();

foreach ( $booked as $row ) {
	$row['time_label']   = Rules::time_label( (int) $row['slot_minute'] );
	$row['status_label'] = ReservationStatus::label( (string) $row['status'] );
	$row['table_name']   = '';
	$row['next']         = ReservationStatus::next_choices( (string) $row['status'] );
	$row['tel']          = (string) preg_replace( '/[^0-9+]/', '', (string) $row['customer_phone'] );

	foreach ( $tables as $table ) {
		if ( (int) $table === (int) $row['table_id'] ) {
			$found = TableRepository::find( (int) $table );
			$row['table_name'] = null !== $found ? (string) $found['name'] : '';
		}
	}

	$rows[] = $row;
}

file_put_contents(
	$output . '/admin-reservations.html',
	$template(
		'Reservations admin',
		View::render(
			'admin/reservations.php',
			array(
				'date'         => $date,
				'calendar'     => $grid,
				'strip'        => Calendar::strip( $date ),
				'reservations' => $rows,
				'tables'       => TableRepository::all( true ),
				'statuses'     => ReservationStatus::definitions(),
				'filters'      => array( '' => 'All', 'open' => 'Open' ) + array_column( ReservationStatus::definitions(), 'label', null ),
				'filter'       => '',
				'enabled'      => true,
				'max_party'    => Rules::max_party(),
				'action_url'   => '/wp-admin/admin-post.php',
				'nonce'        => 'cafecore_save_reservation',
				'book_url'     => '/reservations/',
				'saved'        => false,
				'error'        => '',
			)
		),
		$admin_css
	)
);

file_put_contents(
	$output . '/admin-tables.html',
	$template(
		'Tables admin',
		View::render(
			'admin/tables.php',
			array(
				'tables'           => TableRepository::all( false ),
				'zones'            => array( 'Inside', 'Terrace' ),
				'max_seats'        => TableRepository::MAX_CAPACITY,
				'action_url'       => '/wp-admin/admin-post.php',
				'nonce'            => 'cafecore_save_tables',
				'saved'            => false,
				'error'            => '',
				'reservations_url' => '/wp-admin/admin.php?page=cafecore-reservations',
			)
		),
		$admin_css
	)
);

fwrite( STDOUT, "Wrote booking.html, admin-reservations.html, admin-tables.html to {$output}\n" );
fwrite( STDOUT, 'Slots offered: ' . count( Availability_slots( $date ) ) . "\n" );

/**
 * @param string $date Date.
 * @return array<int,array<string,mixed>>
 */
function Availability_slots( string $date ): array {
	return Rules::slots( $date );
}
