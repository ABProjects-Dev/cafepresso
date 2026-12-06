<?php
/**
 * Template smoke tests.
 *
 * Renders the admin templates with representative data and asserts on the
 * markup. These catch the failure mode unit tests usually miss: an admin screen
 * that fatals because a variable was renamed or a template was patched to use a
 * `$groups` array the controller does not pass.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

use CafePresso\CafeCore\Admin\SettingsPage;
use CafePresso\CafeCore\Core\Schema;
use CafePresso\CafeCore\Core\Settings;
use CafePresso\CafeCore\Helpers\View;
use CafePresso\CafeCore\Options\OpeningHours;
use CafePresso\CafeCore\Options\SpecialHours;
use CafePresso\CafeCore\Products\OptionGroup;

test( 'Templates: the settings screen renders the tab bar and every section it is given', function () {
	$page = new SettingsPage( 'general', array( 'contact' ), true );

	$html = View::render(
		'admin/settings-page.php',
		array(
			'section'      => 'general',
			'sections'     => Schema::sections(),
			'groups'       => array(
				array( 'key' => 'general', 'label' => Schema::sections()['general']['label'], 'fields' => Schema::sections()['general']['fields'] ),
				array( 'key' => 'contact', 'label' => Schema::sections()['contact']['label'], 'fields' => Schema::sections()['contact']['fields'] ),
			),
			'show_tabs'    => true,
			'fields'       => Schema::sections()['general']['fields'],
			'values'       => Settings::all(),
			'group'        => SettingsPage::GROUP,
			'page_slug'    => 'cafecore-settings',
			'reset_url'    => 'https://example.test/reset',
			'tab_url'      => array( $page, 'tab_url' ),
			'field_render' => array( $page, 'render_field' ),
		)
	);

	Assert::contains( 'nav-tab-wrapper', $html );
	Assert::contains( 'cafecore_settings_group', $html );
	Assert::contains( 'name="cafecore_settings[general][business_name]"', $html );
	Assert::contains( 'name="cafecore_settings[contact][phone]"', $html, 'the extra section is rendered too' );
} );

test( 'Templates: the merged business screen hides the tab bar', function () {
	$page = new SettingsPage( 'general', array( 'contact' ), false );

	$html = View::render(
		'admin/settings-page.php',
		array(
			'section'      => 'general',
			'sections'     => Schema::sections(),
			'groups'       => array(
				array( 'key' => 'general', 'label' => Schema::sections()['general']['label'], 'fields' => Schema::sections()['general']['fields'] ),
			),
			'show_tabs'    => false,
			'fields'       => Schema::sections()['general']['fields'],
			'values'       => Settings::all(),
			'group'        => SettingsPage::GROUP,
			'page_slug'    => 'cafecore-settings',
			'reset_url'    => 'https://example.test/reset',
			'tab_url'      => array( $page, 'tab_url' ),
			'field_render' => array( $page, 'render_field' ),
		)
	);

	Assert::true( false === strpos( $html, 'nav-tab-wrapper' ) );
	Assert::contains( 'cafecore-form', $html );
} );

test( 'Templates: the hours screen renders seven days and the exception table', function () {
	SpecialHours::flush_cache();
	Settings::update(
		array(
			'hours' => array(
				'weekly'           => array( 'monday' => array( 'closed' => false, 'open' => '09:00', 'close' => '17:00' ) ),
				'slot_resolution'  => 30,
				'last_reservation' => 30,
			),
		)
	);

	SpecialHours::save( '2030-01-01', true, '', '', 'New Year' );

	$html = View::render(
		'admin/hours.php',
		array(
			'week'             => OpeningHours::week(),
			'weekdays'         => Schema::weekday_choices(),
			'exceptions'       => SpecialHours::upcoming( 5 ),
			'status'           => array( 'open' => true, 'open_at' => '09:00', 'close_at' => '17:00', 'reason' => 'open' ),
			'status_label'     => 'Open now',
			'action_url'       => 'https://example.test/wp-admin/admin-post.php',
			'slot_resolution'  => 30,
			'last_reservation' => 30,
		)
	);

	foreach ( array( 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday' ) as $day ) {
		Assert::contains( 'weekly[' . $day . '][closed]', $html );
	}

	Assert::contains( '09:00', $html );
	Assert::contains( '2030-01-01', $html );
	Assert::contains( 'cafecore_save_hours', $html, 'the nonce action is present' );
} );

test( 'Templates: the option group screen renders a new preset form', function () {
	$html = View::render(
		'admin/option-groups.php',
		array(
			'presets'    => array(),
			'preset'     => null,
			'edit_id'    => 0,
			'action_url' => 'https://example.test/wp-admin/admin-post.php',
			'selection'  => OptionGroup::selection_choices(),
			'saved'      => false,
			'error'      => '',
		)
	);

	Assert::contains( 'cafecore_save_group', $html );
	Assert::contains( 'name="group_title"', $html );
	Assert::contains( 'name="option_label[0]"', $html );
	Assert::contains( 'default_index', $html );
	Assert::true( false === strpos( $html, 'undefined' ) );
} );
