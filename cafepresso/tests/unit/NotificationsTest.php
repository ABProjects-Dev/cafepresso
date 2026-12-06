<?php
/**
 * Notification layer.
 *
 * The tests that matter here are the ones about *not* sending: a channel that is
 * off, an event the owner turned off, a guest with no email address, the same
 * message twice in a minute. A notification system that spams is worse than one
 * that is quiet, and both are worse than one that fails silently — so every
 * refusal has a recorded reason.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

use CafePresso\CafeCore\Core\Settings;
use CafePresso\CafeCore\Notifications\Channels\AdminChannel;
use CafePresso\CafeCore\Notifications\Channels\Channel;
use CafePresso\CafeCore\Notifications\Channels\EmailChannel;
use CafePresso\CafeCore\Notifications\Channels\SmsChannel;
use CafePresso\CafeCore\Notifications\Dispatcher;
use CafePresso\CafeCore\Notifications\Event;
use CafePresso\CafeCore\Notifications\Log;
use CafePresso\CafeCore\Notifications\Notifier;
use CafePresso\CafeCore\Notifications\Retry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A site with the defaults a fresh install has.
 *
 * @param array<string,mixed> $notifications Settings overrides.
 * @return void
 */
function cafecore_phase8_site( array $notifications = array() ): void {
	cafecore_test_reset();

	Settings::update(
		array(
			'general'       => array( 'business_name' => 'Cafe Test' ),
			'contact'       => array(
				'email' => 'hello@example.test',
				'phone' => '09123456789',
			),
			'notifications' => array_merge(
				array(
					'channels' => array( 'admin', 'email' ),
					'events'   => array( 'order_new', 'order_status', 'reservation_new', 'reservation_confirmed', 'reservation_cancelled', 'contact_message' ),
				),
				$notifications
			),
		)
	);

	$GLOBALS['cafecore_test_options']['admin_email'] = 'admin@example.test';
}

/**
 * An event that the default channels can carry.
 *
 * @param string       $key    Event key.
 * @param string       $audience Audience.
 * @param array        $recipient Recipient.
 * @return Event
 */
function cafecore_phase8_event( string $key = 'order_new', string $audience = Event::AUDIENCE_ADMIN, array $recipient = array() ): Event {
	return new Event(
		$key,
		$audience,
		'Test subject',
		'Test body',
		$recipient ? $recipient : array( 'email' => 'guest@example.test', 'phone' => '09123456789', 'name' => 'Sara' ),
		array( 'Open' => 'https://example.test/open' )
	);
}

test( 'Notifications: an event carries the two audiences apart', function () {
	$admin = cafecore_phase8_event( 'order_new', Event::AUDIENCE_ADMIN );

	Assert::true( $admin->is_for_admin() );
	Assert::same( 'order_new', $admin->key() );
	Assert::same( 'https://example.test/open', $admin->links()['Open'] );

	$customer = cafecore_phase8_event( 'reservation_confirmed', Event::AUDIENCE_CUSTOMER );

	Assert::false( $customer->is_for_admin() );
	Assert::contains( 'Open: https://example.test/open', $customer->body_with_links() );
} );

test( 'Notifications: an unknown audience is treated as the admin, never as a guest', function () {
	$event = new Event( 'order_new', 'everyone', 'S', 'B' );

	Assert::same( Event::AUDIENCE_ADMIN, $event->audience() );
} );

test( 'Notifications: an SMS is cut at a word boundary and keeps the link', function () {
	$event = new Event(
		'order_new',
		Event::AUDIENCE_ADMIN,
		'S',
		str_repeat( 'very long text ', 40 ),
		array(),
		array( 'See' => 'https://example.test/x' )
	);

	$sms = $event->sms_text( 120 );

	Assert::true( strlen( $sms ) <= 160, 'the SMS fits one segment: ' . strlen( $sms ) );
	Assert::contains( 'https://example.test/x', $sms );
	Assert::contains( '…', $sms );
} );

test( 'Notifications: the fingerprint ignores the name but not the meaning', function () {
	$a = new Event( 'order_new', Event::AUDIENCE_ADMIN, 'Sub', 'Body', array( 'name' => 'A', 'email' => 'g@example.test' ) );
	$b = new Event( 'order_new', Event::AUDIENCE_ADMIN, 'Sub', 'Body', array( 'name' => 'B', 'email' => 'g@example.test' ) );
	$c = new Event( 'order_new', Event::AUDIENCE_ADMIN, 'Sub', 'Other body', array( 'email' => 'g@example.test' ) );

	Assert::same( $a->fingerprint(), $b->fingerprint(), 'a different person name is the same message' );
	Assert::true( $a->fingerprint() !== $c->fingerprint(), 'a different body is a different message' );
} );

test( 'Notifications: the email channel uses the site domain when no sender is set', function () {
	cafecore_phase8_site();

	$result = ( new EmailChannel() )->send( cafecore_phase8_event() );

	Assert::true( $result['ok'] );
	Assert::same( 1, count( $GLOBALS['cafecore_test_mail'] ) );

	$mail = $GLOBALS['cafecore_test_mail'][0];

	Assert::same( 'admin@example.test', $mail['to'], 'the owner receives it' );

	$joined = implode( "\n", $mail['headers'] );

	Assert::contains( 'wordpress@', $joined, 'a From header is always set' );
	Assert::false( \CafePresso\CafeCore\Helpers\Str::contains( $joined, 'guest@example.test' ), 'an admin message does not carry the guest as Reply-To' );
} );

test( 'Notifications: a configured sender and a guest Reply-To are honoured', function () {
	cafecore_phase8_site(
		array(
			'from_name'  => 'Cafe Test',
			'from_email' => 'no-reply@example.test',
		)
	);

	( new EmailChannel() )->send( cafecore_phase8_event( 'reservation_confirmed', Event::AUDIENCE_CUSTOMER ) );

	$mail    = $GLOBALS['cafecore_test_mail'][0];
	$headers = implode( "\n", $mail['headers'] );

	Assert::same( 'guest@example.test', $mail['to'], 'the guest receives their own confirmation' );
	Assert::contains( 'From: Cafe Test <no-reply@example.test>', $headers );
	Assert::contains( 'Reply-To: Sara <guest@example.test>', $headers );
} );

test( 'Notifications: a guest with no email is skipped, not guessed', function () {
	cafecore_phase8_site();

	$channel = new EmailChannel();
	$event   = cafecore_phase8_event( 'reservation_confirmed', Event::AUDIENCE_CUSTOMER, array( 'phone' => '09123456789' ) );

	Assert::false( $channel->supports( $event ) );
	Assert::contains( 'did not give an email', $channel->skip_reason( $event ) );

	$result = $channel->send( $event );

	Assert::false( $result['ok'] );
	Assert::same( 0, count( $GLOBALS['cafecore_test_mail'] ), 'nothing was sent' );
} );

test( 'Notifications: several owner recipients are all addressed', function () {
	cafecore_phase8_site( array( 'admin_recipients' => 'one@example.test, not-an-email, two@example.test' ) );

	( new EmailChannel() )->send( cafecore_phase8_event() );

	Assert::same( 'one@example.test,two@example.test', $GLOBALS['cafecore_test_mail'][0]['to'] );
} );

test( 'Notifications: a mail server failure is reported, not hidden', function () {
	cafecore_phase8_site();

	$GLOBALS['cafecore_test_mail_fails'] = true;

	$result = ( new EmailChannel() )->send( cafecore_phase8_event() );

	Assert::false( $result['ok'] );
	Assert::true( '' !== $result['error'] );
} );

test( 'Notifications: the admin notice channel only speaks to the owner', function () {
	cafecore_test_reset();

	$channel = new AdminChannel();

	Assert::true( $channel->supports( cafecore_phase8_event( 'order_new', Event::AUDIENCE_ADMIN ) ) );
	Assert::false( $channel->supports( cafecore_phase8_event( 'reservation_confirmed', Event::AUDIENCE_CUSTOMER ) ) );

	$channel->send( cafecore_phase8_event( 'order_new', Event::AUDIENCE_ADMIN ) );

	$pending = AdminChannel::pending();

	Assert::same( 1, count( $pending ) );
	Assert::same( 'Test subject', $pending[0]['subject'] );
} );

test( 'Notifications: admin notices expire and can be dismissed', function () {
	cafecore_test_reset();

	update_option(
		AdminChannel::OPTION,
		array(
			array( 'id' => 'old', 'subject' => 'Yesterday', 'at' => time() - ( AdminChannel::TTL + 60 ) ),
			array( 'id' => 'fresh', 'subject' => 'Now', 'at' => time() ),
		),
		false
	);

	Assert::same( 1, count( AdminChannel::pending() ), 'the expired notice is not shown' );

	Assert::true( AdminChannel::dismiss( 'fresh' ) );
	Assert::same( 0, count( AdminChannel::pending() ) );
	Assert::false( AdminChannel::dismiss( 'fresh' ), 'dismissing twice is not an error, just not a change' );
} );

test( 'Notifications: SMS refuses to half-try without a provider', function () {
	cafecore_phase8_site();

	$channel = new SmsChannel();
	$event   = cafecore_phase8_event();

	Assert::false( $channel->supports( $event ) );
	Assert::contains( 'No SMS provider', $channel->skip_reason( $event ) );

	Settings::update( array( 'notifications' => array( 'sms_provider' => 'kavenegar' ) ) );

	Assert::contains( 'API key', $channel->skip_reason( $event ) );

	Settings::update(
		array(
			'notifications' => array(
				'sms_provider' => 'kavenegar',
				'sms_api_key'  => 'secret-key',
				'sms_sender'   => '10004346',
			),
		)
	);

	Assert::same( '', $channel->skip_reason( $event ) );
} );

test( 'Notifications: the SMS request matches the provider', function () {
	cafecore_phase8_site(
		array(
			'sms_provider' => 'kavenegar',
			'sms_api_key'  => 'secret-key',
			'sms_sender'   => '10004346',
		)
	);

	$channel = new SmsChannel();
	$request = $channel->request( cafecore_phase8_event() );

	Assert::notNull( $request );
	Assert::contains( 'kavenegar.com', $request['url'] );
	Assert::same( 'POST', $request['method'] );
	Assert::same( '09123456789', $request['body']['receptor'] );
	Assert::same( '10004346', $request['body']['sender'] );

	Settings::update( array( 'notifications' => array( 'sms_provider' => 'ghasedak' ) ) );

	$ghasedak = ( new SmsChannel() )->request( cafecore_phase8_event() );

	Assert::contains( 'ghasedak.me', $ghasedak['url'] );
	Assert::same( 'secret-key', $ghasedak['body']['apikey'], 'the key travels in the body here' );
} );

test( 'Notifications: a 200 that reports a failure is a failure', function () {
	cafecore_phase8_site(
		array(
			'sms_provider' => 'mellipayamak',
			'sms_api_key'  => 'secret-key',
			'sms_sender'   => '1000',
		)
	);

	$channel = new SmsChannel();

	$ok = $channel->interpret(
		array(
			'response' => array( 'code' => 200 ),
			'body'     => '{"value":"123","status":"ok"}',
		)
	);

	Assert::true( $ok['ok'] );

	$error = $channel->interpret(
		array(
			'response' => array( 'code' => 200 ),
			'body'     => '{"status":"error","message":"invalid receptor"}',
		)
	);

	Assert::false( $error['ok'] );
	Assert::contains( 'invalid receptor', $error['error'] );

	$http = $channel->interpret(
		array(
			'response' => array( 'code' => 401 ),
			'body'     => 'Unauthorized',
		)
	);

	Assert::false( $http['ok'] );
	Assert::contains( '401', $http['error'] );
} );

test( 'Notifications: an API key never reaches an error message', function () {
	cafecore_phase8_site(
		array(
			'sms_provider' => 'kavenegar',
			'sms_api_key'  => 'super-secret-key',
			'sms_sender'   => '1000',
		)
	);

	$result = ( new SmsChannel() )->interpret(
		array(
			'response' => array( 'code' => 500 ),
			'body'     => 'upstream rejected super-secret-key',
		)
	);

	Assert::false( $result['ok'] );
	Assert::false( \CafePresso\CafeCore\Helpers\Str::contains( $result['error'], 'super-secret-key' ), 'the key is scrubbed' );
	Assert::contains( '[redacted]', $result['error'] );
} );

test( 'Notifications: a dispatch reaches every enabled channel once', function () {
	cafecore_phase8_site();

	$results = ( new Dispatcher() )->dispatch( cafecore_phase8_event() );

	$by_channel = array();

	foreach ( $results as $result ) {
		$by_channel[ $result['channel'] ] = $result['status'];
	}

	Assert::same( Log::STATUS_SENT, $by_channel['admin'] );
	Assert::same( Log::STATUS_SENT, $by_channel['email'] );
	Assert::same( Log::STATUS_SKIPPED, $by_channel['sms'], 'no provider, so SMS is not attempted' );
	Assert::same( 1, count( $GLOBALS['cafecore_test_mail'] ), 'one email, not one per channel' );
} );

test( 'Notifications: a disabled channel is not attempted', function () {
	cafecore_phase8_site( array( 'channels' => array( 'admin' ) ) );

	$results = ( new Dispatcher() )->dispatch( cafecore_phase8_event() );

	foreach ( $results as $result ) {
		if ( 'email' === $result['channel'] ) {
			Assert::same( Log::STATUS_SKIPPED, $result['status'] );
		}
	}

	Assert::same( 0, count( $GLOBALS['cafecore_test_mail'] ), 'the owner turned email off' );
} );

test( 'Notifications: a disabled event is not sent through any channel', function () {
	cafecore_phase8_site( array( 'events' => array( 'reservation_new' ) ) );

	$results = ( new Dispatcher() )->dispatch( cafecore_phase8_event( 'order_new' ) );

	foreach ( $results as $result ) {
		Assert::same( Log::STATUS_SKIPPED, $result['status'] );
	}

	Assert::same( 0, count( $GLOBALS['cafecore_test_mail'] ) );
} );

test( 'Notifications: the same message twice in a minute is sent once', function () {
	cafecore_phase8_site();

	$dispatcher = new Dispatcher();
	$event      = cafecore_phase8_event();

	$first  = $dispatcher->dispatch( $event );
	$second = $dispatcher->dispatch( $event );

	Assert::same( 1, count( $GLOBALS['cafecore_test_mail'] ), 'the guest is not emailed twice' );

	foreach ( $second as $result ) {
		if ( 'email' === $result['channel'] ) {
			Assert::same( Log::STATUS_SKIPPED, $result['status'] );
			Assert::contains( 'already sent', $result['error'] );
		}
	}

	// A different message still goes out.
	$other = new Event( 'order_new', Event::AUDIENCE_ADMIN, 'Another subject', 'Different body', array( 'email' => 'guest@example.test' ) );

	$dispatcher->dispatch( $other );

	Assert::same( 2, count( $GLOBALS['cafecore_test_mail'] ) );
} );

test( 'Notifications: the log records what happened and masks who it went to', function () {
	cafecore_phase8_site();

	( new Dispatcher() )->dispatch( cafecore_phase8_event() );

	$rows = Log::recent();

	Assert::true( count( $rows ) >= 2, 'at least the admin and email channels are recorded' );

	$email_rows = array_values(
		array_filter(
			$rows,
			static function ( array $row ): bool {
				return 'email' === $row['channel'];
			}
		)
	);

	Assert::same( 1, count( $email_rows ) );
	Assert::same( Log::STATUS_SENT, $email_rows[0]['status'] );
	Assert::contains( '@example.test', $email_rows[0]['recipient'] );
	Assert::contains( '*', $email_rows[0]['recipient'], 'the local part is masked' );
	Assert::true( ! \CafePresso\CafeCore\Helpers\Str::contains( $email_rows[0]['recipient'], 'admin@' ), 'the full address is not in the log' );
} );

test( 'Notifications: masking keeps the shape of an address and a phone', function () {
	Assert::same( 'a****@example.test', Log::mask( 'admin@example.test' ) );
	Assert::same( '', Log::mask( '' ) );
	Assert::contains( '*', Log::mask( '09123456789' ) );
	Assert::false( \CafePresso\CafeCore\Helpers\Str::contains( Log::mask( '09123456789' ), '12345' ) );
} );

test( 'Notifications: a failed send is queued for one retry', function () {
	cafecore_phase8_site();

	$GLOBALS['cafecore_test_mail_fails'] = true;

	( new Dispatcher() )->dispatch( cafecore_phase8_event() );

	$queue = Retry::queue();

	Assert::true( count( $queue ) >= 1, 'the failed email is waiting' );

	// The mail server comes back, and the retry delivers it.
	$GLOBALS['cafecore_test_mail_fails'] = false;

	$summary = Retry::run();

	Assert::same( 1, $summary['sent'] );
	Assert::same( 0, count( Retry::queue() ), 'a delivered retry leaves the queue' );
} );

test( 'Notifications: a retry gives up after the last attempt', function () {
	cafecore_phase8_site();

	$id = Log::record( cafecore_phase8_event(), 'email', Log::STATUS_QUEUED, 'boom' );

	$row = Log::find( $id );

	Assert::notNull( $row );
	Assert::same( Log::STATUS_QUEUED, $row['status'] );

	Log::finish( $id, false, 'boom again' );

	$row = Log::find( $id );

	Assert::same( 1, $row['attempts'] );
	Assert::same( Log::STATUS_QUEUED, $row['status'], 'still has attempts left' );

	Log::finish( $id, false, 'boom' );
	Log::finish( $id, false, 'boom' );

	$row = Log::find( $id );

	Assert::same( Log::STATUS_FAILED, $row['status'], 'given up, so it stops looking retryable' );
} );

test( 'Notifications: the queue expires rather than sending yesterday news', function () {
	cafecore_test_reset();

	update_option(
		Retry::OPTION,
		array(
			1 => array(
				'log_id'   => 1,
				'channel'  => 'email',
				'event'    => array( 'key' => 'order_new' ),
				'added_at' => time() - ( Retry::TTL + 60 ),
			),
		),
		false
	);

	Assert::same( array(), Retry::queue() );
} );

test( 'Notifications: the log pages past the first screen and counts the whole log', function () {
	cafecore_phase8_site();

	$event = cafecore_phase8_event();
	$ids   = array();

	// 260 rows, so the "newest 200" window is smaller than the log.
	for ( $i = 0; $i < 260; $i++ ) {
		$ids[] = Log::record( $event, 'email', 0 === $i % 2 ? Log::STATUS_SENT : Log::STATUS_QUEUED, '' );
	}

	$first = Log::recent( 50, 0 );
	$third = Log::recent( 50, 100 );

	Assert::same( 50, count( $first ) );
	Assert::same( 50, count( $third ), 'a page after the first one is not empty' );
	Assert::same( $ids[259], (int) $first[0]['id'], 'newest first' );
	Assert::same( $ids[159], (int) $third[0]['id'], 'and the offset is applied by the query' );
	Assert::same( 10, count( Log::recent( 50, 250 ) ), 'the last page holds what is left' );
	Assert::same( array(), Log::recent( 50, 260 ) );

	// Counts are for the whole log, not for the newest screenful.
	$counts = Log::counts();

	Assert::same( 130, $counts['sent'] );
	Assert::same( 130, $counts['queued'] );
	Assert::same( 0, $counts['failed'] );

	// A queued row older than the newest 200 is still retried.
	$oldest = Log::retryable( 200 );

	Assert::same( 130, count( $oldest ) );
	Assert::same( $ids[1], (int) $oldest[0]['id'], 'oldest first, so the oldest failure goes first' );
} );

test( 'Notifications: a retry that has used its attempts is not offered again', function () {
	cafecore_phase8_site();

	$event = cafecore_phase8_event();
	$fresh = Log::record( $event, 'email', Log::STATUS_QUEUED, '' );
	$spent = Log::record( $event, 'email', Log::STATUS_QUEUED, '' );
	$done  = Log::record( $event, 'email', Log::STATUS_SENT, '' );

	Log::finish( $spent, false, 'boom' );
	Log::finish( $spent, false, 'boom' );
	Log::finish( $spent, false, 'boom' );

	$retryable = Log::retryable( 10 );

	Assert::same( 1, count( $retryable ) );
	Assert::same( $fresh, (int) $retryable[0]['id'] );
	Assert::true( $done > 0 );
} );

test( 'Notifications: an expired retry is removed from the stored queue, not just hidden', function () {
	cafecore_test_reset();

	$event = cafecore_phase8_event();
	$id    = Log::record( $event, 'email', Log::STATUS_QUEUED, 'fail' );

	Retry::add( $id, $event, 'email' );

	// Time passes; nothing else touches the queue.
	$stored = get_option( Retry::OPTION, array() );
	$stored[ $id ]['added_at'] = time() - ( Retry::TTL + 60 );
	update_option( Retry::OPTION, $stored, false );

	Assert::same( array(), Retry::queue() );
	Assert::same( array(), get_option( Retry::OPTION, array() ), 'the guest\'s message is gone from the option too' );

	// The write lock is released again.
	Assert::false( array_key_exists( Retry::OPTION . '_lock', $GLOBALS['cafecore_test_options'] ) );

	// And a stale lock does not wedge the queue.
	$GLOBALS['cafecore_test_options'][ Retry::OPTION . '_lock' ] = time() - ( Retry::LOCK_TTL + 5 );

	Retry::add( $id, $event, 'email' );

	Assert::same( 1, count( Retry::queue() ) );
	Assert::false( array_key_exists( Retry::OPTION . '_lock', $GLOBALS['cafecore_test_options'] ) );
} );

test( 'Notifications: a stored event survives the round trip', function () {
	cafecore_test_reset();

	$event = cafecore_phase8_event( 'reservation_confirmed', Event::AUDIENCE_CUSTOMER );
	$id    = Log::record( $event, 'email', Log::STATUS_QUEUED, 'fail' );

	Retry::add( $id, $event, 'email' );

	$queue = Retry::queue();
	$entry = reset( $queue );
	$again = Retry::event( $entry );

	Assert::notNull( $again );
	Assert::same( $event->key(), $again->key() );
	Assert::same( $event->audience(), $again->audience() );
	Assert::same( $event->subject(), $again->subject() );
	Assert::same( $event->email(), $again->email() );
	Assert::same( $event->links(), $again->links() );
} );

test( 'Notifications: a booking reaches the owner and the guest', function () {
	cafecore_phase8_site();

	$notifier = new Notifier();

	$notifier->reservation_created(
		7,
		array(
			'id'             => 7,
			'customer_name'  => 'Sara',
			'customer_phone' => '09123456789',
			'customer_email' => 'sara@example.test',
			'party_size'     => 4,
			'date'           => '2026-12-12',
			'time'           => '20:00',
			'table_id'       => 0,
			'status'         => 'pending',
			'notes'          => 'window seat',
			'token'          => 'abcdefabcdefabcdefabcdefabcdef12',
			'created_at'     => '',
		),
		false
	);

	$subjects = array_map(
		static function ( array $mail ): string {
			return (string) $mail['subject'];
		},
		$GLOBALS['cafecore_test_mail']
	);

	Assert::same( 2, count( $subjects ), 'one message to the owner, one to the guest' );

	$owner = $GLOBALS['cafecore_test_mail'][0];

	Assert::same( 'admin@example.test', $owner['to'] );
	Assert::contains( 'Sara', $owner['subject'] );
	Assert::contains( 'window seat', $owner['message'] );
	Assert::contains( '2026', $owner['message'], 'the date is formatted' );

	$guest = $GLOBALS['cafecore_test_mail'][1];

	Assert::same( 'sara@example.test', $guest['to'] );
	Assert::contains( 'Sara', $guest['message'] );
	Assert::contains( 'received your reservation request', $guest['subject'], 'a pending booking is not announced as confirmed' );
	Assert::contains( 'confirm shortly', $guest['message'] );
} );

test( 'Notifications: a confirmation says exactly that, and a cancellation says so too', function () {
	cafecore_phase8_site();

	$row = array(
		'id'             => 9,
		'customer_name'  => 'Reza',
		'customer_phone' => '09120000000',
		'customer_email' => 'reza@example.test',
		'party_size'     => 2,
		'date'           => '2026-12-13',
		'time'           => '18:30',
		'table_id'       => 0,
		'status'         => 'confirmed',
		'notes'          => '',
		'token'          => 'toooooooooooooooooooooooooooooooo',
		'created_at'     => '',
	);

	// The guest's "change or cancel" link comes from the provisioned page, so the
	// page has to exist for the message to contain one.
	\CafePresso\CafeCore\Helpers\Pages::install();

	Notifier::reservation_customer_message( $row, 'reservation_confirmed' );

	Assert::contains( 'confirmed', $GLOBALS['cafecore_test_mail'][0]['subject'] );
	Assert::contains( 'Change or cancel', $GLOBALS['cafecore_test_mail'][0]['message'] );

	$row['status'] = 'cancelled';

	Notifier::reservation_customer_message( $row, 'reservation_cancelled' );

	$cancelled = $GLOBALS['cafecore_test_mail'][1];

	Assert::contains( 'cancelled', $cancelled['subject'] );
	Assert::false( \CafePresso\CafeCore\Helpers\Str::contains( $cancelled['message'], 'Change or cancel' ), 'a cancelled booking offers no cancel link' );
} );

test( 'Notifications: a channel that throws is contained, recorded and explained in the log', function () {
	cafecore_phase8_site();

	$broken = new class() implements Channel {
		/** @return string */
		public function slug(): string {
			return 'email';
		}

		/** @return string */
		public function label(): string {
			return 'Broken email';
		}

		/**
		 * @param Event $event Event.
		 * @return bool
		 */
		public function supports( Event $event ): bool {
			return true;
		}

		/**
		 * @param Event $event Event.
		 * @return string
		 */
		public function skip_reason( Event $event ): string {
			return '';
		}

		/**
		 * @param Event $event Event.
		 * @return array{ok:bool,error:string}
		 */
		public function send( Event $event ): array {
			throw new RuntimeException( 'SMTP said: password=hunter2' );
		}
	};

	add_filter(
		'cafecore/notifications/channels',
		static function ( $channels ) use ( $broken ) {
			return array_merge( (array) $channels, array( $broken ) );
		}
	);

	$lines = array();

	add_filter(
		'cafecore/diagnostics/log',
		static function ( $line ) use ( &$lines ) {
			$lines[] = $line;

			return '';
		}
	);

	( new Dispatcher() )->dispatch( cafecore_phase8_event() );

	Assert::same( array(), $lines, 'a contained failure is not logged while debug mode is off' );

	Settings::update( array( 'general' => array( 'debug_mode' => true ) ) );

	( new Dispatcher() )->dispatch( cafecore_phase8_event( 'order_status' ) );

	Assert::same( 1, count( $lines ) );
	Assert::contains( 'email', $lines[0] );
	Assert::contains( 'RuntimeException', $lines[0] );
	Assert::contains( 'password=[redacted]', $lines[0] );
	Assert::false( strpos( $lines[0], 'hunter2' ) !== false, 'the password never reaches the log' );

	// The booking flow is not broken by it: the row is queued for a retry.
	$queued = Log::retryable( 10 );

	Assert::true( count( $queued ) >= 1 );
} );

test( 'Notifications: a booking is announced in the calendar the site chose', function () {
	cafecore_phase8_site();

	$row = array(
		'id'             => 9,
		'customer_name'  => 'Reza',
		'customer_phone' => '09120000000',
		'customer_email' => 'reza@example.test',
		'party_size'     => 2,
		'date'           => '2026-12-13',
		'time'           => '18:30',
		'table_id'       => 0,
		'status'         => 'confirmed',
		'notes'          => '',
		'token'          => 'toooooooooooooooooooooooooooooooo',
		'created_at'     => '',
	);

	\CafePresso\CafeCore\Helpers\Pages::install();

	Notifier::reservation_customer_message( $row, 'reservation_confirmed' );

	Assert::contains( 'Sunday 22 Azar, 18:30', $GLOBALS['cafecore_test_mail'][0]['message'], 'Jalali by default' );

	\CafePresso\CafeCore\Core\Settings::update( array( 'general' => array( 'date_format' => 'gregorian' ) ) );

	Notifier::reservation_customer_message( $row, 'reservation_confirmed' );

	Assert::contains( 'Sunday 13 December, 18:30', $GLOBALS['cafecore_test_mail'][1]['message'] );
} );

test( 'Notifications: a contact message is taken over rather than silently mailed', function () {
	cafecore_phase8_site();

	$handled = ( new Notifier() )->contact_handled( false, 'Ali', 'ali@example.test', 'Do you have decaf?' );

	Assert::true( $handled, 'the notifier claims the message' );
	Assert::same( 1, count( $GLOBALS['cafecore_test_mail'] ) );
	Assert::contains( 'Do you have decaf?', $GLOBALS['cafecore_test_mail'][0]['message'] );
	Assert::contains( 'Ali', $GLOBALS['cafecore_test_mail'][0]['subject'] );

	$empty = ( new Notifier() )->contact_handled( false, 'Ali', 'ali@example.test', '   ' );

	Assert::false( $empty, 'an empty message is not "handled" by anyone' );
} );

test( 'Notifications: the admin screen refuses without the capability', function () {
	cafecore_test_reset();

	$GLOBALS['cafecore_test_caps'] = array();

	$thrown = null;

	try {
		( new \CafePresso\CafeCore\Admin\NotificationsPage() )->render();
	} catch ( \Throwable $error ) {
		$thrown = $error;
	}

	Assert::notNull( $thrown, 'a user without the capability is stopped before any query' );
	Assert::contains( 'not allowed', $thrown->getMessage() );
} );

test( 'Notifications: the admin screen renders the log and the channel states', function () {
	cafecore_phase8_site();

	$GLOBALS['cafecore_test_caps'] = array( \CafePresso\CafeCore\Core\Capabilities::MANAGE_SETTINGS => true );

	Log::record( cafecore_phase8_event(), 'email', Log::STATUS_SENT );

	ob_start();
	( new \CafePresso\CafeCore\Admin\NotificationsPage() )->render();
	$html = (string) ob_get_clean();

	Assert::contains( 'cafecore-notifications', $html );
	Assert::contains( 'cafecore_notification_test', $html, 'the test form is there' );
	Assert::contains( 'cafecore-notify-log', $html );
	Assert::contains( 'Ready', $html, 'the admin channel reports itself ready' );
} );

/**
 * Makes `wc_get_order()` resolve to the fake order used elsewhere in the suite.
 *
 * The notifier reads orders through WooCommerce exactly like the rest of the
 * plugin does, so the stub goes in at the same seam — swapping the notifier's own
 * code instead would test a copy of the logic, not the logic.
 *
 * @return void
 */
function cafecore_phase8_woocommerce(): void {
	// wc_get_order() is stubbed in tests/bootstrap.php and reads this global.
	$GLOBALS['cafecore_test_orders'] = array(
		11 => cafecore_fake_wc_order(),
	);
}

test( 'Notifications: a new order tells the owner what to make', function () {
	cafecore_phase8_site();
	cafecore_phase8_woocommerce();

	( new Notifier() )->order_created( 11, 'pickup' );

	Assert::same( 1, count( $GLOBALS['cafecore_test_mail'] ), 'an order has no guest email, so only the owner is told' );

	$mail = $GLOBALS['cafecore_test_mail'][0];

	Assert::contains( '#11', $mail['subject'] );
	Assert::contains( '2 × Espresso (Double)', $mail['message'] );
	Assert::contains( 'Extra hot', $mail['message'] );
	Assert::contains( '86,000', $mail['message'], 'the total is formatted for a human' );
} );

test( 'Notifications: an unknown order is ignored rather than announced empty', function () {
	cafecore_phase8_site();
	cafecore_phase8_woocommerce();

	( new Notifier() )->order_created( 999 );

	Assert::same( 0, count( $GLOBALS['cafecore_test_mail'] ) );
} );

test( 'Notifications: a status change is announced once, and not for "received"', function () {
	cafecore_phase8_site();
	cafecore_phase8_woocommerce();

	$notifier = new Notifier();

	$notifier->order_status( 11, 'cp-received', '' );

	Assert::same( 0, count( $GLOBALS['cafecore_test_mail'] ), 'received is where an order starts' );

	$notifier->order_status( 11, 'cp-ready', 'cp-preparing' );

	Assert::same( 1, count( $GLOBALS['cafecore_test_mail'] ), 'ready is announced' );
	Assert::contains( 'Ready', $GLOBALS['cafecore_test_mail'][0]['subject'] );
	Assert::contains( 'Preparing', $GLOBALS['cafecore_test_mail'][0]['message'] );

	$notifier->order_status( 11, 'cp-ready', 'cp-ready' );

	Assert::same( 1, count( $GLOBALS['cafecore_test_mail'] ), 'a no-op transition says nothing' );
} );

test( 'Notifications: retries are scheduled five-minutely, not daily', function () {
	$registry = \CafePresso\CafeCore\Core\Cron::registry();

	Assert::true( isset( $registry[ \CafePresso\CafeCore\Core\Cron::RETRY_NOTIFICATIONS ] ) );
	Assert::same( 'cafecore_five_minutes', $registry[ \CafePresso\CafeCore\Core\Cron::RETRY_NOTIFICATIONS ][0] );
	Assert::true( in_array( \CafePresso\CafeCore\Core\Cron::RETRY_NOTIFICATIONS, \CafePresso\CafeCore\Core\Cron::events(), true ) );

	$schedules = array();

	// The custom interval is registered by Cron::register_hooks(); call the filter
	// the way WordPress would, so a typo in the schedule name fails here.
	$GLOBALS['cafecore_test_filters']['cron_schedules'] = array();

	\CafePresso\CafeCore\Core\Cron::register_hooks();

	$schedules = apply_filters( 'cron_schedules', array() );

	Assert::true( isset( $schedules['cafecore_five_minutes'] ), 'the interval the retry job asks for exists' );
	Assert::same( 300, $schedules['cafecore_five_minutes']['interval'] );
} );

test( 'Notifications: a pending notice is drawn where the owner is working', function () {
	cafecore_phase8_site();

	$GLOBALS['cafecore_test_caps'] = array(
		\CafePresso\CafeCore\Core\Capabilities::MANAGE_ORDERS => true,
	);

	( new AdminChannel() )->send( cafecore_phase8_event( 'order_new', Event::AUDIENCE_ADMIN ) );

	ob_start();
	( new \CafePresso\CafeCore\Notifications\AdminNotices() )->render();
	$html = (string) ob_get_clean();

	Assert::contains( 'cafecore-live-notice', $html );
	Assert::contains( 'Test subject', $html );
	Assert::contains( 'cafecore-notifications', $html, 'the notice links to the full list' );
} );

test( 'Notifications: the notice is suppressed on its own screen', function () {
	cafecore_phase8_site();

	$GLOBALS['cafecore_test_caps'] = array( \CafePresso\CafeCore\Core\Capabilities::MANAGE_ORDERS => true );

	( new AdminChannel() )->send( cafecore_phase8_event( 'order_new', Event::AUDIENCE_ADMIN ) );

	$_GET['page'] = 'cafecore-notifications';

	ob_start();
	( new \CafePresso\CafeCore\Notifications\AdminNotices() )->render();
	$html = (string) ob_get_clean();

	Assert::same( '', $html, 'no duplicate banners on the screen that already lists them' );

	$_GET['page'] = '';
} );

test( 'Notifications: a user who cannot act is not shown the notices', function () {
	cafecore_phase8_site();

	$GLOBALS['cafecore_test_caps'] = array();

	( new AdminChannel() )->send( cafecore_phase8_event( 'order_new', Event::AUDIENCE_ADMIN ) );

	ob_start();
	( new \CafePresso\CafeCore\Notifications\AdminNotices() )->render();
	$html = (string) ob_get_clean();

	Assert::same( '', $html );
} );

test( 'Notifications: an editor or an administrator is not shown a guest\'s order', function () {
	cafecore_phase8_site();

	( new AdminChannel() )->send( cafecore_phase8_event( 'order_new', Event::AUDIENCE_ADMIN ) );

	// A notice carries the guest's name, phone number and order. Someone who
	// can edit posts or manage options but has nothing to do with the cafe is
	// not the person it is for.
	foreach ( array( array( 'edit_posts' => true ), array( 'manage_options' => true ), array( 'edit_posts' => true, 'manage_options' => true ) ) as $caps ) {
		$GLOBALS['cafecore_test_caps'] = $caps;

		ob_start();
		( new \CafePresso\CafeCore\Notifications\AdminNotices() )->render();
		$html = (string) ob_get_clean();

		Assert::same( '', $html, wp_json_encode( $caps ) . ' must see nothing' );
	}

	// Whoever books tables can act on a booking notice, so they do see it.
	$GLOBALS['cafecore_test_caps'] = array( \CafePresso\CafeCore\Core\Capabilities::MANAGE_RESERVATIONS => true );

	ob_start();
	( new \CafePresso\CafeCore\Notifications\AdminNotices() )->render();
	$html = (string) ob_get_clean();

	Assert::contains( 'cafecore-live-notice', $html );
} );

/*
 * Phase 9 regression: a real WordPress 6.7 install showed that with the shipped
 * defaults a guest's contact message reached nobody — `contact_message` was not
 * in the default event list, so the dispatcher refused it and logged nothing,
 * while `contact_handled()` claimed the message and suppressed `wp_mail()`.
 * Both halves are pinned here, at the defaults, not at a hand-written list.
 */
test( 'Phase 9: the default settings deliver a contact message', function () {
	cafecore_test_reset();

	// No notifications settings are written at all: this is the fresh-install state.
	$GLOBALS['cafecore_test_options']['admin_email'] = 'admin@example.test';

	Assert::true(
		in_array( 'contact_message', (array) \CafePresso\CafeCore\Core\Schema::tree()['notifications']['fields']['events']['default'], true ),
		'contact_message is an enabled event out of the box'
	);

	$handled = ( new Notifier() )->contact_handled( false, 'Ali', 'ali@example.test', 'Do you have decaf?' );

	Assert::true( $handled, 'the notifier claims the message' );
	Assert::true( count( $GLOBALS['cafecore_test_mail'] ) > 0, 'the message is actually sent to the site admin' );
} );

test( 'Phase 9: a disabled contact event falls back to wp_mail and says so in the log', function () {
	cafecore_phase8_site( array( 'events' => array( 'order_new' ) ) );

	$handled = ( new Notifier() )->contact_handled( false, 'Ali', 'ali@example.test', 'Do you have decaf?' );

	Assert::false( $handled, 'a turned-off event hands the message back to the form wp_mail() fallback' );

	$log = \CafePresso\CafeCore\Notifications\Log::recent( 5 );

	Assert::same( 1, count( $log ), 'the silence is explained by exactly one log row' );
	Assert::same( 'contact_message', $log[0]['event'] ?? $log[0]->event );
	Assert::same( 'skipped', $log[0]['status'] ?? $log[0]->status );
} );
