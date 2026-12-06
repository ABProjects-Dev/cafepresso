<?php
/**
 * Phase 7: the pages and screens that complete the front end.
 *
 * Contact and tracking are public pages, and each one has a failure mode worth
 * pinning: a contact form must still show the phone number when mail is broken,
 * and tracking must never reveal an order to someone who only guessed the number.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

use CafePresso\CafeCore\Core\Settings;
use CafePresso\CafeCore\Frontend\Contact;
use CafePresso\CafeCore\Helpers\Throttle;
use CafePresso\CafeCore\Frontend\Tracking;
use CafePresso\CafeCore\Orders\OrderStatus;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

test( 'Phase 7: the contact page shows the phone number whatever the form does', function () {
	\CafePresso\CafeCore\Core\Settings::update(
		array(
			'general' => array( 'business_name' => 'Cafe Test' ),
			'contact' => array(
				'phone'   => '09123456789',
				'email'   => 'hello@example.test',
				'address' => 'Valiasr St, Tehran',
			),
		)
	);

	$html = ( new Contact() )->render(
		array(
			'heading' => '',
			'action'  => 'https://example.test/contact/',
			'nonce'   => Contact::NONCE,
			'sent'    => false,
			'error'   => '',
		)
	);

	Assert::contains( '09123456789', $html );
	Assert::contains( 'valiasr', strtolower( $html ) );
	Assert::contains( 'cafecore_website', $html, 'the honeypot is present' );
	Assert::contains( Contact::ACTION, $html, 'the form posts to the right action' );
	Assert::false( \CafePresso\CafeCore\Helpers\Str::contains( $html, 'cafecore-alert--success' ), 'no success message before a send' );
} );

test( 'Phase 7: a sent message is confirmed and an error is explained', function () {
	$sent = ( new Contact() )->render(
		array(
			'heading' => '',
			'action'  => '/contact/',
			'nonce'   => 'x',
			'sent'    => true,
			'error'   => '',
		)
	);

	Assert::contains( 'cafecore-alert--success', $sent );

	$missing = ( new Contact() )->render(
		array(
			'heading' => '',
			'action'  => '/contact/',
			'nonce'   => 'x',
			'sent'    => false,
			'error'   => 'fields',
		)
	);

	Assert::contains( 'cafecore-alert--error', $missing );
	Assert::contains( 'name and a message', $missing );
} );

/**
 * Posts the contact form the way a browser would.
 *
 * @param array<string,string> $fields Field values.
 * @return string Redirect target.
 */
function cafecore_phase7_post_contact( array $fields = array() ): string {
	$_POST    = array_merge(
		array(
			'_wpnonce'         => 'test-nonce',
			'action'           => Contact::ACTION,
			'cafecore_name'    => 'Sara',
			'cafecore_email'   => 'sara@example.test',
			'cafecore_message' => 'Do you have decaf?',
			'cafecore_website' => '',
		),
		$fields
	);
	$_REQUEST = $_POST;

	$GLOBALS['cafecore_test_referer'] = 'https://example.test/contact/';
	$GLOBALS['cafecore_test_redirect'] = null;

	( new Contact() )->handle();

	return (string) $GLOBALS['cafecore_test_redirect'];
}

test( 'Phase 7: a message is mailed, and the form is rate limited like a send', function () {
	cafecore_test_reset();

	Settings::update(
		array(
			'general'  => array( 'business_name' => 'Cafe Test' ),
			'contact'  => array( 'email' => 'hello@example.test', 'phone' => '09123456789' ),
			'advanced' => array( 'contact_rate_limit' => 2 ),
		)
	);

	$GLOBALS['cafecore_test_options']['admin_email'] = 'admin@example.test';

	// A guest who forgot their name is told so, and is not charged for the try.
	$missing = cafecore_phase7_post_contact( array( 'cafecore_name' => '' ) );

	Assert::contains( 'cafecore_error=fields', $missing );
	Assert::same( 0, Throttle::count( Throttle::key( 'cafecore_contact' ) ) );

	$first = cafecore_phase7_post_contact();

	Assert::contains( 'cafecore_sent=1', $first );
	Assert::same( 1, count( $GLOBALS['cafecore_test_mail'] ) );

	$second = cafecore_phase7_post_contact();

	Assert::contains( 'cafecore_sent=1', $second );
	Assert::same( 2, count( $GLOBALS['cafecore_test_mail'] ) );

	// Over the limit: thanked exactly like a send, and nothing is mailed. A bot
	// that is told "slow down" paces itself; one that is thanked does not.
	$third = cafecore_phase7_post_contact();

	Assert::contains( 'cafecore_sent=1', $third );
	Assert::same( 2, count( $GLOBALS['cafecore_test_mail'] ) );

	// The honeypot answers the same way, for the same reason.
	cafecore_test_reset();
	Settings::update( array( 'contact' => array( 'email' => 'hello@example.test' ) ) );

	$trap = cafecore_phase7_post_contact( array( 'cafecore_website' => 'http://spam.example' ) );

	Assert::contains( 'cafecore_sent=1', $trap );
	Assert::same( 0, count( $GLOBALS['cafecore_test_mail'] ) );

	// A missing nonce is the one thing that is refused plainly.
	$forged = cafecore_phase7_post_contact( array( '_wpnonce' => 'nope' ) );

	Assert::contains( 'cafecore_error=nonce', $forged );
	Assert::same( 0, count( $GLOBALS['cafecore_test_mail'] ) );
} );

test( 'Phase 7: tracking needs both the number and the phone', function () {
	cafecore_test_reset();

	$tracking = new Tracking();

	$blank = $tracking->lookup( '', '' );
	Assert::null( $blank['order'] );
	Assert::same( 'fields', $blank['error'] );

	// Without WooCommerce the page must say so rather than pretend the order is missing.
	$unavailable = $tracking->lookup( '1234', '09123456789' );
	Assert::null( $unavailable['order'] );
	Assert::same( 'unavailable', $unavailable['error'] );
} );

test( 'Phase 7: the tracking timeline knows where an order is', function () {
	$tracking = new Tracking();

	$received = $tracking->steps( 'received' );
	Assert::same( 4, count( $received ) );
	Assert::same( 'current', $received[0]['state'] );
	Assert::same( 'upcoming', $received[1]['state'] );

	$ready = $tracking->steps( 'ready' );
	Assert::same( 'done', $ready[0]['state'] );
	Assert::same( 'done', $ready[1]['state'] );
	Assert::same( 'current', $ready[2]['state'] );

	$completed = $tracking->steps( 'completed' );
	Assert::same( 'done', $completed[3]['state'], 'a completed order shows every step as done' );

	// Cancelling is not progress: nothing may look finished.
	$cancelled = $tracking->steps( 'cancelled' );
	foreach ( $cancelled as $step ) {
		Assert::same( 'upcoming', $step['state'], 'a cancelled order is not half-delivered' );
	}

	Assert::same( OrderStatus::label( 'cp-ready' ), $ready[2]['label'] );
} );

test( 'Phase 7: the tracking page renders the form before it renders a result', function () {
	$html = ( new Tracking() )->render(
		array(
			'heading' => 'Track',
			'action'  => '/order-tracking/',
			'order'   => '',
			'phone'   => '',
			'found'   => null,
			'error'   => '',
			'steps'   => array(),
			'shop'    => false,
		)
	);

	Assert::contains( 'cafecore-order', $html );
	Assert::contains( 'cafecore-phone', $html );
	Assert::contains( 'Track', $html );
	Assert::false( \CafePresso\CafeCore\Helpers\Str::contains( $html, 'cafecore-timeline' ), 'no timeline without an order' );
} );
