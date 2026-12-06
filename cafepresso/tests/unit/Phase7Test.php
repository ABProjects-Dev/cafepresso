<?php
/**
 * Phase 7: the pages and screens that complete the front end.
 *
 * Gallery, contact and tracking are new public pages, and each one has a failure
 * mode worth pinning: an empty gallery must not be a blank band, a contact form
 * must still show the phone number when mail is broken, and tracking must never
 * reveal an order to someone who only guessed the number.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

use CafePresso\CafeCore\Demo\Installer;
use CafePresso\CafeCore\Frontend\Contact;
use CafePresso\CafeCore\Frontend\Gallery;
use CafePresso\CafeCore\Frontend\Tracking;
use CafePresso\CafeCore\Helpers\Media;
use CafePresso\CafeCore\Helpers\Pages;
use CafePresso\CafeCore\Orders\OrderStatus;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

test( 'Phase 7: every provisioned page is now real', function () {
	$definitions = Pages::definitions();

	foreach ( array( 'menu', 'reservations', 'gallery', 'contact', 'tracking' ) as $key ) {
		Assert::true( ! empty( $definitions[ $key ]['ready'] ), $key . ' ships' );
		Assert::true( '' !== (string) $definitions[ $key ]['option'], $key . ' remembers its page id' );
	}

	Assert::same( '[cafecore_gallery]', $definitions['gallery']['content'] );
	Assert::same( '[cafecore_contact_form]', $definitions['contact']['content'] );
	Assert::same( '[cafecore_order_tracking]', $definitions['tracking']['content'] );
} );

test( 'Phase 7: the gallery reads ids from every shape the UI stores', function () {
	Assert::same( array( 5, 9 ), Media::ids( '5, 9' ), 'a comma-separated string' );
	Assert::same( array( 5, 9 ), Media::ids( array( 5, '9' ) ), 'an array of ids' );
	Assert::same( array( 5 ), Media::ids( array( array( 'id' => 5 ) ) ), 'the media picker object shape' );
	Assert::same( array(), Media::ids( '' ), 'an empty string' );
	Assert::same( array(), Media::ids( 'abc' ), 'junk' );
	Assert::same( array( 5 ), Media::ids( array( 5, 5, 0, -3 ) ), 'duplicates and non-positive ids are dropped' );
} );

test( 'Phase 7: the gallery drops an image that no longer exists', function () {
	$GLOBALS['cafecore_test_attachments'] = array( 11 => 'https://example.test/a.jpg' );

	$images = Media::images( array( 11, 12 ) );

	Assert::same( 1, count( $images ), 'the missing attachment is not rendered as a broken image' );
	Assert::same( 11, $images[0]['id'] );
	Assert::same( 'https://example.test/a.jpg', $images[0]['url'] );
	Assert::same( 'https://example.test/a.jpg', $images[0]['large'], 'the lightbox target falls back to the same file' );
} );

test( 'Phase 7: an empty gallery says where to add photos', function () {
	$html = ( new Gallery() )->render(
		array(
			'images'  => array(),
			'columns' => 3,
			'heading' => '',
		)
	);

	Assert::contains( 'cafecore-gallery-page', $html );
	Assert::contains( 'cafecore-gallery-page__empty', $html );
	Assert::false( \CafePresso\CafeCore\Helpers\Str::contains( $html, '<img' ), 'no empty image tags' );
} );

test( 'Phase 7: the gallery grid carries its column count', function () {
	$html = ( new Gallery() )->render(
		array(
			'images'  => array(
				array( 'id' => 1, 'url' => 'https://example.test/1.jpg', 'large' => 'https://example.test/1-big.jpg', 'alt' => '', 'caption' => '', 'width' => 10, 'height' => 10 ),
			),
			'columns' => 9,
			'heading' => 'Our place',
		)
	);

	Assert::contains( 'data-cafecore-lightbox', $html );
	Assert::contains( '--cp-gallery-columns: 4', $html );
	Assert::contains( 'Our place', $html );
	Assert::contains( 'loading="lazy"', $html );
} );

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

test( 'Phase 7: the installer and the wizard agree on the preset list', function () {
	$choices = \CafePresso\CafeCore\Demo\Presets::choices();

	Assert::same( Presets_keys_safe(), array_keys( $choices ) );

	foreach ( $choices as $key => $label ) {
		Assert::same( (string) \CafePresso\CafeCore\Demo\Presets::get( $key )['label'], $label );
	}
} );

test( 'Phase 7: the installed preset is remembered for the demo screen', function () {
	cafecore_test_reset();

	Assert::null( Installer::installed() );

	Installer::install( 'coffee-shop' );

	$installed = Installer::installed();

	Assert::same( 'coffee-shop', $installed['key'] );
	Assert::true( $installed['at'] > 0 );
} );

/**
 * Helper: preset keys, so the test above does not call the class twice.
 *
 * @return string[]
 */
function Presets_keys_safe(): array {
	return \CafePresso\CafeCore\Demo\Presets::keys();
}

test( 'Phase 7: the demo screen renders every preset with real counts', function () {
	cafecore_test_reset();

	// The admin screen renders through View, so this also proves the template's
	// variables are all provided — an undefined `$plan` would be the classic
	// "works until someone opens the page" bug.
	$presets = \CafePresso\CafeCore\Demo\Presets::all();

	foreach ( array_keys( $presets ) as $key ) {
		$plan = Installer::install( (string) $key, true );

		Assert::true( is_array( $plan ), $key . ' plans without writing' );
		$presets[ $key ]['plan'] = $plan;
	}

	$html = \CafePresso\CafeCore\Helpers\View::render(
		'admin/demo.php',
		array(
			'presets'    => $presets,
			'installed'  => null,
			'report'     => array(),
			'nonce'      => 'test',
			'action_url' => 'https://example.test/wp-admin/admin-post.php',
			'done'       => '',
			'error'      => '',
			'wizard_url' => 'https://example.test/wp-admin/admin.php?page=cafecore-wizard',
		)
	);

	foreach ( $presets as $key => $preset ) {
		Assert::contains( (string) $preset['label'], $html, $key . ' is listed' );
	}

	Assert::contains( 'cafecore_demo_install', $html );
	Assert::same(
		count( $presets ),
		substr_count( $html, 'class="cafecore-demo__card' ),
		'one card per preset, and no extra card markup from a nested element'
	);
	Assert::contains( 'products', $html, 'the card shows what would be created' );
} );
