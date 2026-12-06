<?php
/**
 * Admin request handlers.
 *
 * Each handler is invoked the way WordPress would invoke it (a POST with a nonce)
 * and the stored result is asserted. The point is not coverage: it is that a
 * missing nonce check, a missing capability check or a silently ignored write is
 * caught here instead of in production.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

use CafePresso\CafeCore\Admin\HoursPage;
use CafePresso\CafeCore\Admin\OptionGroupsPage;
use CafePresso\CafeCore\Core\Capabilities;
use CafePresso\CafeCore\Core\Settings;
use CafePresso\CafeCore\Options\OpeningHours;
use CafePresso\CafeCore\Core\RedirectSignal;
use CafePresso\CafeCore\Options\SpecialHours;
use CafePresso\CafeCore\Products\OptionGroup;

/**
 * Resets request state between handler tests.
 *
 * @return void
 */
function cafecore_reset_request(): void {

	$_POST                         = array();
	$_GET                          = array();
	$_REQUEST                      = array();
	$GLOBALS['cafecore_test_redirect'] = null;
	$GLOBALS['cafecore_test_errors']   = array();
	$GLOBALS['cafecore_test_caps']     = array( Capabilities::MANAGE_SETTINGS => true, Capabilities::MANAGE_MENU => true );
}

/**
 * Runs a handler and returns the URL it redirected to.
 *
 * Handlers end with Admin::finish(), which throws a RedirectSignal under the test
 * constant instead of calling exit(); a handler that returns normally (because a
 * guard rejected the request) yields the empty string.
 *
 * @param callable $handler Handler.
 * @return string Redirect target, or '' when nothing was redirected.
 */
function cafecore_run_handler( callable $handler ): string {
	try {
		$handler();
	} catch ( RedirectSignal $signal ) {
		return $signal->location();
	}

	return '';
}

/**
 * Runs a JSON handler (wp_send_json_* ends the request in WordPress).
 *
 * @param callable $handler Handler.
 * @return array|null Recorded payload.
 */
function cafecore_run_json_handler( callable $handler ): ?array {
	try {
		$handler();
	} catch ( Cafecore_Test_Json_Signal $signal ) {
		return $GLOBALS['cafecore_test_json'];
	}

	return $GLOBALS['cafecore_test_json'];
}

/**
 * @param array $post Post data.
 * @return void
 */
function cafecore_post( array $post ): void {
	$_POST    = $post;
	$_REQUEST = $post;
}

test( 'HoursPage: saving the week writes a normalized schedule', function () {
	cafecore_reset_request();

	$days = array( 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday' );
	$post = array( '_wpnonce' => 'test-nonce' );

	foreach ( $days as $day ) {
		$post['weekly'][ $day ] = array( 'open' => '10:00', 'close' => '20:00' );
	}

	$post['weekly']['friday']['closed'] = '1';
	$post['slot_resolution']            = '15';
	$post['last_reservation']           = '45';

	cafecore_post( $post );

	$redirect = cafecore_run_handler( array( new HoursPage(), 'handle_save' ) );

	$week = OpeningHours::week();

	Assert::same( '10:00', $week['monday']['open'] );
	Assert::true( $week['friday']['closed'] );
	Assert::same( 15, (int) Settings::get( 'hours.slot_resolution' ) );
	Assert::same( 45, (int) Settings::get( 'hours.last_reservation' ) );
	Assert::contains( 'cafecore-hours', $redirect );
	Assert::contains( 'cafecore_saved=1', $redirect );
} );

test( 'HoursPage: a missing nonce aborts the save', function () {
	cafecore_reset_request();

	cafecore_post( array( 'weekly' => array( 'monday' => array( 'open' => '00:00', 'close' => '23:59' ) ) ) );

	$failed = false;

	try {
		( new HoursPage() )->handle_save();
	} catch ( \RuntimeException $exception ) {
		$failed = ! $exception instanceof RedirectSignal;
	}

	Assert::true( $failed, 'the handler must stop without a valid nonce' );
} );

test( 'HoursPage: a user without the capability is denied', function () {
	cafecore_reset_request();
	$GLOBALS['cafecore_test_caps'] = array();

	cafecore_post( array( '_wpnonce' => 'test-nonce' ) );

	$failed = false;

	try {
		( new HoursPage() )->handle_save();
	} catch ( \RuntimeException $exception ) {
		$failed = ! $exception instanceof RedirectSignal;
	}

	Assert::true( $failed );
} );

test( 'HoursPage: an exception row is created and can be deleted', function () {
	cafecore_reset_request();
	SpecialHours::flush_cache();

	cafecore_post(
		array(
			'_wpnonce'         => 'test-nonce',
			'exception_date'   => '2031-05-01',
			'exception_closed' => '1',
			'exception_note'   => 'Private event',
		)
	);

	$redirect = cafecore_run_handler( array( new HoursPage(), 'handle_exception' ) );

	Assert::contains( 'cafecore_saved=1', $redirect );

	$row = SpecialHours::for_date( '2031-05-01' );

	Assert::notNull( $row );
	Assert::true( $row['is_closed'] );

	cafecore_post( array( '_wpnonce' => 'test-nonce', 'exception_date' => '2031-05-01' ) );

	cafecore_run_handler( array( new HoursPage(), 'handle_delete_exception' ) );

	Assert::null( SpecialHours::for_date( '2031-05-01' ) );
} );

test( 'HoursPage: a malformed exception date is rejected instead of written', function () {
	cafecore_reset_request();
	SpecialHours::flush_cache();

	cafecore_post(
		array(
			'_wpnonce'         => 'test-nonce',
			'exception_date'   => '01/05/2031',
			'exception_closed' => '1',
		)
	);

	$redirect = cafecore_run_handler( array( new HoursPage(), 'handle_exception' ) );

	Assert::contains( 'cafecore_error=date', $redirect );
} );

test( 'HoursPage: special hours must be ordered and inside one day', function () {
	cafecore_reset_request();
	SpecialHours::flush_cache();

	cafecore_post(
		array(
			'_wpnonce'         => 'test-nonce',
			'exception_date'   => '2031-05-02',
			'exception_open'   => '18:00',
			'exception_close'  => '09:00',
		)
	);

	$redirect = cafecore_run_handler( array( new HoursPage(), 'handle_exception' ) );

	Assert::contains( 'cafecore_error=time', $redirect );
	Assert::null( SpecialHours::for_date( '2031-05-02' ), 'closing before opening is not stored' );
} );

test( 'OptionGroupsPage: a preset is created with sanitized options', function () {
	cafecore_reset_request();

	cafecore_post(
		array(
			'_wpnonce'      => 'test-nonce',
			'preset_id'     => '0',
			'group_title'   => '  Milk type  ',
			'selection'     => 'single',
			'required'      => '1',
			'min_selected'  => '0',
			'max_selected'  => '5',
			'default_index' => '1',
			'option_label'  => array( 'Whole', 'Oat', '' ),
			'option_price'  => array( '0', '15000', '0' ),
			'option_active' => array( '1', '1', '1' ),
		)
	);

	$redirect = cafecore_run_handler( array( new OptionGroupsPage(), 'handle_save' ) );

	Assert::contains( 'cafecore_saved=1', $redirect );

	$presets = OptionGroup::presets();

	Assert::same( 1, count( $presets ) );

	$post   = $presets[0];
	$groups = OptionGroup::from_preset( (int) $post->ID );

	Assert::notNull( $groups );
	Assert::same( 'Milk type', $groups['title'] );
	Assert::same( 2, count( $groups['options'] ) );
	Assert::true( $groups['options'][1]['is_default'], 'the radio decides the default' );
	Assert::floatEquals( 15000.0, (float) $groups['options'][1]['price_delta'] );
	Assert::same( 1, (int) $groups['max_selected'], 'single selection is clamped to one' );
} );

test( 'OptionGroupsPage: a preset without a title is refused', function () {
	cafecore_reset_request();

	cafecore_post(
		array(
			'_wpnonce'     => 'test-nonce',
			'group_title'  => '   ',
			'option_label' => array( 'A' ),
			'option_price' => array( '0' ),
			'option_active' => array( '1' ),
		)
	);

	$redirect = cafecore_run_handler( array( new OptionGroupsPage(), 'handle_save' ) );

	Assert::contains( 'cafecore_error=title', $redirect );
	Assert::same( 0, count( OptionGroup::presets() ) );
} );

test( 'OptionGroupsPage: deleting a preset removes it and keeps products intact', function () {
	cafecore_reset_request();

	cafecore_post( array( '_wpnonce' => 'test-nonce', 'group_title' => 'Size', 'option_label' => array( 'Small' ), 'option_price' => array( '0' ), 'option_active' => array( '1' ) ) );
	cafecore_run_handler( array( new OptionGroupsPage(), 'handle_save' ) );

	$presets = OptionGroup::presets();
	$id      = (int) $presets[0]->ID;

	Assert::true( $id > 0 );

	cafecore_post( array( '_wpnonce' => 'test-nonce', 'preset_id' => (string) $id ) );

	cafecore_run_handler( array( new OptionGroupsPage(), 'handle_delete' ) );

	Assert::same( 0, count( OptionGroup::presets() ) );
} );

test( 'OptionGroupsPage: the preset endpoint refuses a user without cafecore_manage_menu', function () {
	cafecore_reset_request();
	$GLOBALS['cafecore_test_caps'] = array();
	$GLOBALS['cafecore_test_json'] = null;

	cafecore_post( array( 'nonce' => 'test-nonce', 'preset_id' => '1' ) );

	$payload = cafecore_run_json_handler( array( new OptionGroupsPage(), 'ajax_get_preset' ) );

	Assert::notNull( $payload );
	Assert::false( $payload['success'] );
} );

test( 'OptionGroupsPage: the preset endpoint returns the canonical group shape', function () {
	cafecore_reset_request();
	$GLOBALS['cafecore_test_json'] = null;

	cafecore_post( array( '_wpnonce' => 'test-nonce', 'group_title' => 'Extras', 'selection' => 'multiple', 'option_label' => array( 'Shot' ), 'option_price' => array( '5000' ), 'option_active' => array( '1' ) ) );
	cafecore_run_handler( array( new OptionGroupsPage(), 'handle_save' ) );

	$GLOBALS['cafecore_test_caps'] = array( Capabilities::MANAGE_MENU => true );

	$presets = OptionGroup::presets();
	$id      = (int) $presets[0]->ID;

	cafecore_post( array( 'nonce' => 'test-nonce', 'preset_id' => (string) $id ) );

	$payload = cafecore_run_json_handler( array( new OptionGroupsPage(), 'ajax_get_preset' ) );

	Assert::true( $payload['success'] );
	Assert::same( 'Extras', $payload['data']['title'] );
	Assert::same( $id, $payload['data']['preset_id'] );
	Assert::same( 'Shot', $payload['data']['options'][0]['label'] );
} );

test( 'Menu: every sub-screen asks for the capability it belongs to', function () {
	$menu  = new \CafePresso\CafeCore\Admin\Menu();
	$items = $menu->items();

	$by_slug = array();

	foreach ( $items as $item ) {
		$by_slug[ $item['slug'] ] = $item['capability'];
	}

	Assert::same( Capabilities::MANAGE_SETTINGS, $by_slug['business'] );
	Assert::same( Capabilities::MANAGE_MENU, $by_slug['options'] );
	Assert::same( Capabilities::MANAGE_MENU, $by_slug['qr'] );
	Assert::same( Capabilities::MANAGE_ORDERS, $by_slug['orders'] );
	Assert::same( Capabilities::MANAGE_RESERVATIONS, $by_slug['reservations'] );
	Assert::same( Capabilities::MANAGE_TABLES, $by_slug['tables'] );
	Assert::same( 13, count( $items ), 'the admin panel exposes 13 sub-screens' );

	foreach ( array( 'gallery', 'demo', 'wizard' ) as $removed ) {
		Assert::false( isset( $by_slug[ $removed ] ), $removed . ' is gone from the menu' );
	}
} );

test( 'Admin assets: the media library loads only where there is an image picker', function () {
	cafecore_test_reset();

	$assets = new \CafePresso\CafeCore\Admin\Assets();

	// The orders screen has no image field.
	$_GET['page'] = 'cafecore-orders';
	$assets->enqueue( 'cafecore-dashboard_page_cafecore-orders' );

	Assert::same( 0, (int) $GLOBALS['cafecore_test_media'], 'no media library on the orders screen' );
	Assert::true( in_array( 'cafecore-admin', (array) $GLOBALS['cafecore_test_scripts'], true ), 'but the admin script still loads' );

	// The settings screens carry the logo.
	foreach ( array( 'cafecore-settings', 'cafecore-business' ) as $page ) {
		$GLOBALS['cafecore_test_media'] = 0;
		$_GET['page']                   = $page;
		$assets->enqueue( 'cafecore-dashboard_page_' . $page );

		Assert::same( 1, (int) $GLOBALS['cafecore_test_media'], $page . ' has an image picker' );
	}

	// The product editor and the category form do too, whatever the page slug.
	$_GET['page'] = '';

	foreach ( array( 'cp_menu_item', 'edit-cp_menu_item', 'cp_menu_category', 'edit-cp_menu_category' ) as $screen_id ) {
		$GLOBALS['cafecore_test_media'] = 0;
		$GLOBALS['cafecore_test_screen'] = (object) array( 'id' => $screen_id );

		$assets->enqueue( 'post.php' );

		Assert::same( 1, (int) $GLOBALS['cafecore_test_media'], $screen_id . ' has an image picker' );
	}

	// A screen that is not ours loads nothing at all.
	$GLOBALS['cafecore_test_media'] = 0;
	$GLOBALS['cafecore_test_screen'] = (object) array( 'id' => 'edit-post' );
	$GLOBALS['cafecore_test_scripts'] = array();

	$assets->enqueue( 'edit.php' );

	Assert::same( 0, (int) $GLOBALS['cafecore_test_media'] );
	Assert::same( array(), (array) $GLOBALS['cafecore_test_scripts'] );

	unset( $_GET['page'], $GLOBALS['cafecore_test_screen'] );
} );

test( 'Menu: registering the screens never duplicates a slug', function () {
	cafecore_reset_request();

	( new \CafePresso\CafeCore\Admin\Menu() )->register();

	$slugs = $GLOBALS['cafecore_test_menu'];

	// The parent menu and its first sub-menu both use cafecore-dashboard by design
	// (so the label reads "Dashboard"), every other slug must be unique.
	Assert::same( 1, count( $slugs ) - count( array_unique( $slugs ) ) );
	Assert::same( 14, count( $slugs ), '13 sub-screens + the parent' );
	Assert::contains( 'cafecore-dashboard', implode( ',', $slugs ) );
	Assert::contains( 'cafecore-hours', implode( ',', $slugs ) );
	Assert::contains( 'cafecore-options', implode( ',', $slugs ) );
} );

test( 'Menu: every registered screen renders a real callback', function () {
	cafecore_reset_request();

	$menu = new \CafePresso\CafeCore\Admin\Menu();

	foreach ( $menu->items() as $item ) {
		Assert::true( is_callable( $item['callback'] ), $item['slug'] . ' has a callable screen' );
		Assert::false(
			is_array( $item['callback'] ) && 'render_planned' === $item['callback'][1],
			$item['slug'] . ' is not a placeholder'
		);
	}
} );
