<?php
/**
 * Settings schema tests – the whitelist that protects the options table.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

use CafePresso\CafeCore\Core\Schema;
use CafePresso\CafeCore\Core\Settings;
use CafePresso\CafeCore\Helpers\Arr;

test( 'Schema: defaults cover every declared field', function () {
	$defaults = Schema::defaults();
	$sections = Schema::sections();

	if ( ! $sections ) {
		throw new RuntimeException( 'Schema has no sections' );
	}

	foreach ( $sections as $section_key => $section ) {
		Assert::true( array_key_exists( $section_key, $defaults ), 'missing defaults for section ' . $section_key );

		foreach ( $section['fields'] as $field ) {
			$path = (string) $field['path'];
			Assert::true( Arr::has( $defaults, $path ), 'missing default for ' . $path );
		}
	}
} );

test( 'Schema: unknown keys are dropped on save', function () {
	$clean = Schema::sanitize(
		array(
			'general' => array(
				'business_name' => 'Cafe Neshiman',
				'evil_key'      => 'pwned',
			),
			'not_a_section' => array( 'x' => 1 ),
		)
	);

	Assert::same( 'Cafe Neshiman', $clean['general']['business_name'] );
	Assert::false( array_key_exists( 'evil_key', $clean['general'] ) );
	Assert::false( array_key_exists( 'not_a_section', $clean ) );
} );

test( 'Schema: wrong types fall back to defaults', function () {
	$clean = Schema::sanitize(
		array(
			'menu'         => array( 'per_page' => 'twenty', 'layout' => 'diagonal' ),
			'reservations' => array( 'enabled' => 'maybe' ),
		)
	);

	Assert::same( 24, $clean['menu']['per_page'] );
	Assert::same( 'grid', $clean['menu']['layout'] );
	Assert::false( $clean['reservations']['enabled'] );
} );

test( 'Schema: numeric settings are bounded by min and max', function () {
	$clean = Schema::sanitize(
		array(
			'menu'         => array( 'per_page' => 100000 ),
			'reservations' => array( 'max_party_size' => 0 ),
		)
	);

	Assert::same( 24, $clean['menu']['per_page'], 'out-of-range value must fall back to the default' );
	Assert::same( 10, $clean['reservations']['max_party_size'] );
} );

test( 'Schema: contact details are sanitised end to end', function () {
	$clean = Schema::sanitize(
		array(
			'contact' => array(
				'phone'    => '۰۹۱۲ ۱۲۳ ۴۵۶۷',
				'whatsapp' => '+98 912 123 4567',
				'email'    => 'hello@cafe.example',
				'map_url'  => 'javascript:alert(1)',
			),
		)
	);

	Assert::same( '09121234567', $clean['contact']['phone'] );
	Assert::same( '989121234567', $clean['contact']['whatsapp'] );
	Assert::same( 'hello@cafe.example', $clean['contact']['email'] );
	Assert::same( '', $clean['contact']['map_url'] );
} );

test( 'Schema: weekly hours are complete and never open-to-before-open', function () {
	$clean = Schema::sanitize(
		array(
			'hours' => array(
				'weekly' => array(
					'monday' => array( 'closed' => '', 'open' => '22:00', 'close' => '08:00' ),
					'friday' => array( 'closed' => '1', 'open' => '08:00', 'close' => '22:00' ),
				),
			),
		)
	);

	$week = $clean['hours']['weekly'];

	Assert::same( 7, count( $week ) );
	Assert::false( $week['monday']['closed'] );

	// Inverted range is replaced by the default open/close pair.
	Assert::true( $week['monday']['close'] > $week['monday']['open'] );
	Assert::true( $week['friday']['closed'] );
} );

test( 'Schema: secrets are trimmed but never HTML-escaped', function () {
	$clean = Schema::sanitize(
		array(
			'notifications' => array(
				'sms_api_key' => '  abc123+def/ghi=  ',
			),
		)
	);

	Assert::same( 'abc123+def/ghi=', $clean['notifications']['sms_api_key'] );
} );

test( 'Schema: completeness counts configured essentials only', function () {
	Settings::reset();

	$empty = Schema::completeness();
	Assert::same( 0, $empty['configured'] );

	Settings::update(
		array(
			'general' => array( 'business_name' => 'Cafe' ),
			'contact' => array( 'phone' => '09121234567' ),
		)
	);

	$partial = Schema::completeness();
	Assert::same( 2, $partial['configured'] );
	Assert::same( 40, $partial['percent'] );

	Settings::reset();
} );

test( 'Settings: partial updates keep other sections intact', function () {
	Settings::reset();

	Settings::update( array( 'menu' => array( 'per_page' => 12 ) ) );
	Settings::update( array( 'general' => array( 'business_name' => 'Kafesho' ) ) );

	Assert::same( 12, Settings::get( 'menu.per_page' ) );
	Assert::same( 'Kafesho', Settings::get( 'general.business_name' ) );
	Assert::same( true, Settings::get( 'menu.enable_ordering' ) );

	Settings::reset();
} );

test( 'Settings: submitting one tab does not wipe another tab', function () {
	Settings::reset();

	Settings::update(
		array(
			'general' => array( 'business_name' => 'Cafe A' ),
			'contact' => array( 'phone' => '09120000000' ),
		)
	);

	// Simulates the contact tab being submitted: only contact fields present.
	$merged = Settings::merge_submitted(
		array(
			'contact' => array( 'phone' => '09121111111' ),
		)
	);

	Assert::same( '09121111111', $merged['contact']['phone'] );
	Assert::same( 'Cafe A', $merged['general']['business_name'] );

	Settings::reset();
} );

test( 'Settings: an empty secret field keeps the stored key', function () {
	Settings::reset();

	Settings::update( array( 'notifications' => array( 'sms_api_key' => 'super-secret' ) ) );

	// A masked password field posts nothing when untouched.
	Settings::flush_cache();
	$merged = Settings::merge_submitted(
		array(
			'notifications' => array( 'sms_provider' => 'kavenegar', 'sms_api_key' => '' ),
		)
	);

	Assert::same( 'super-secret', $merged['notifications']['sms_api_key'] );
	Assert::same( 'kavenegar', $merged['notifications']['sms_provider'] );

	Settings::reset();
} );

test( 'Settings: reset_section only touches one section', function () {
	Settings::reset();

	Settings::update(
		array(
			'general' => array( 'business_name' => 'Keep me' ),
			'menu'    => array( 'per_page' => 48 ),
		)
	);

	Assert::true( Settings::reset_section( 'menu' ) );
	Assert::false( Settings::reset_section( 'nope' ) );

	Assert::same( 24, Settings::get( 'menu.per_page' ) );
	Assert::same( 'Keep me', Settings::get( 'general.business_name' ) );

	Settings::reset();
} );

test( 'Settings: secret paths are discovered from the schema', function () {
	$paths = Settings::secret_paths();

	Assert::true( in_array( 'notifications.sms_api_key', $paths, true ) );
	Assert::true( in_array( 'notifications.whatsapp_token', $paths, true ) );
	Assert::true( in_array( 'advanced.recaptcha_secret', $paths, true ) );
	Assert::false( in_array( 'general.business_name', $paths, true ) );
} );
