<?php
/**
 * Demo presets and the installer.
 *
 * The presets are data, so the interesting tests are the invariants: every
 * product names a category that exists, no price is out of range, every day is a
 * valid day. The installer is the risky part — it writes dozens of rows — so it is
 * tested for the two promises it makes: running it twice changes nothing, and it
 * never touches a menu that already has items.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

use CafePresso\CafeCore\Demo\Installer;
use CafePresso\CafeCore\Demo\Presets;
use CafePresso\CafeCore\Products\OptionGroup;
use CafePresso\CafeCore\Products\ProductMeta;
use CafePresso\CafeCore\Products\ProductPostType;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

test( 'Demo: every preset is complete and self-consistent', function () {
	$keys = Presets::keys();

	Assert::same( 3, count( $keys ), 'three demo cafes ship' );

	foreach ( $keys as $key ) {
		$preset = Presets::get( $key );

		Assert::notNull( $preset, $key . ' loads' );

		foreach ( array( 'label', 'description', 'settings', 'hours', 'categories', 'products', 'option_groups', 'tables', 'pages' ) as $field ) {
			Assert::true( array_key_exists( $field, (array) $preset ), $key . ' has ' . $field );
		}

		// A translated label must never be empty, or the admin card has no title.
		Assert::true( '' !== (string) $preset['label'], $key . ' is labelled' );
		Assert::true( '' !== (string) $preset['description'], $key . ' explains itself' );

		$names = array();

		foreach ( (array) $preset['categories'] as $category ) {
			Assert::true( '' !== (string) $category['name'], $key . ': a category has a name' );
			$names[] = (string) $category['name'];
		}

		Assert::same( count( $names ), count( array_unique( $names ) ), $key . ': category names are unique' );

		foreach ( (array) $preset['products'] as $product ) {
			Assert::true( '' !== (string) $product['title'], $key . ': a product has a title' );
			Assert::true(
				in_array( (string) $product['category'], $names, true ),
				$key . ': product "' . $product['title'] . '" belongs to a category that exists'
			);

			$price = (float) $product['price'];

			Assert::true( $price > 0 && $price <= ProductMeta::MAX_PRICE, $key . ': ' . $product['title'] . ' has a sane price' );
		}

		foreach ( (array) $preset['option_groups'] as $group ) {
			Assert::true( '' !== (string) $group['name'], $key . ': an option group has a name' );
			Assert::true(
				in_array( (string) $group['type'], array( 'radio', 'checkbox' ), true ),
				$key . ': option group type is radio or checkbox'
			);
			Assert::true( ! empty( $group['options'] ), $key . ': option group "' . $group['name'] . '" has options' );
		}

		foreach ( (array) $preset['tables'] as $table ) {
			Assert::true( (int) $table['capacity'] >= 1, $key . ': a table seats at least one' );
		}

		foreach ( (array) $preset['pages'] as $page ) {
			Assert::true( '' !== (string) $page['slug'], $key . ': a preset page has a slug' );
			Assert::same( sanitize_title( (string) $page['slug'] ), (string) $page['slug'], $key . ': preset page slugs are already slugs' );
		}
	}
} );

test( 'Demo: hours expand to a full week', function () {
	foreach ( Presets::keys() as $key ) {
		$preset = Presets::get( $key );
		$week   = Installer::week( (array) $preset['hours'] );

		Assert::same(
			array( 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday' ),
			array_keys( $week ),
			$key . ': the week has seven named days'
		);

		foreach ( $week as $day => $hours ) {
			if ( ! empty( $hours['closed'] ) ) {
				continue;
			}

			Assert::true(
				(string) $hours['open'] < (string) $hours['close'],
				$key . ': ' . $day . ' opens before it closes'
			);
		}
	}
} );

test( 'Demo: an unknown preset is refused, not guessed', function () {
	cafecore_test_reset();

	$result = Installer::install( 'no-such-cafe' );

	Assert::true( is_wp_error( $result ), 'an unknown slug returns an error' );
	Assert::same( 'cafecore_unknown_preset', $result->get_error_code() );
	Assert::same( 0, count( get_posts( array( 'post_type' => ProductPostType::POST_TYPE ) ) ), 'nothing was created' );
} );

test( 'Demo: a dry run counts without writing', function () {
	cafecore_test_reset();

	$plan = Installer::install( Presets::DEFAULT_PRESET, true );
	$preset = Presets::get( Presets::DEFAULT_PRESET );

	Assert::same( count( (array) $preset['products'] ), $plan['products']['created'] );
	Assert::same( count( (array) $preset['categories'] ), $plan['categories']['created'] );
	Assert::same( count( (array) $preset['tables'] ), $plan['tables']['created'] );
	Assert::same( count( (array) $preset['pages'] ), $plan['pages']['created'] );
	Assert::false( $plan['settings'], 'a dry run does not save settings' );

	Assert::same( 0, count( get_posts( array( 'post_type' => ProductPostType::POST_TYPE ) ) ), 'no products were written' );
	Assert::same( 0, count( get_posts( array( 'post_type' => 'page' ) ) ), 'no pages were written' );
	Assert::null( Installer::installed(), 'nothing is recorded as installed' );
} );

test( 'Demo: installing creates the menu and records the choice', function () {
	cafecore_test_reset();

	$report = Installer::install( 'bakery' );
	$preset = Presets::get( 'bakery' );

	Assert::true( $report['settings'] );
	Assert::same( count( (array) $preset['products'] ), $report['products']['created'] );
	Assert::same( count( (array) $preset['products'] ), count( get_posts( array( 'post_type' => ProductPostType::POST_TYPE ) ) ) );

	$installed = Installer::installed();

	Assert::notNull( $installed, 'the install is remembered' );
	Assert::same( 'bakery', $installed['key'] );

	// The hours have to reach the real settings tree, not just the report.
	$week = \CafePresso\CafeCore\Core\Settings::get( 'hours.weekly', array() );

	Assert::true( isset( $week['monday']['open'] ), 'the week is stored' );
	Assert::same( (string) $preset['hours']['weekday']['open'], (string) $week['monday']['open'] );
} );

test( 'Demo: installing twice does not duplicate anything', function () {
	cafecore_test_reset();

	$table_key = \CafePresso\CafeCore\Database\Tables::name( \CafePresso\CafeCore\Database\Tables::TABLES );

	$first  = Installer::install( Presets::DEFAULT_PRESET );
	$pages  = count( get_posts( array( 'post_type' => 'page' ) ) );
	$tables = count( $GLOBALS['wpdb']->tables[ $table_key ] ?? array() );

	Assert::same( count( (array) Presets::get( Presets::DEFAULT_PRESET )['tables'] ), $first['tables']['created'], 'the first run creates the tables' );
	Assert::same( $first['tables']['created'], $tables, 'and they are really in the tables table' );

	$second = Installer::install( Presets::DEFAULT_PRESET );

	Assert::same( 0, $second['products']['created'], 'no second set of products' );
	Assert::same( 0, $second['pages']['created'], 'no second set of preset pages' );
	Assert::same( 0, $second['tables']['created'], 'no second set of tables' );
	Assert::same( $pages, count( get_posts( array( 'post_type' => 'page' ) ) ), 'the page count is unchanged' );
	Assert::same( $tables, count( $GLOBALS['wpdb']->tables[ $table_key ] ?? array() ), 'the table count is unchanged' );
	Assert::true( $second['categories']['created'] <= $first['categories']['created'], 'categories are reused, never doubled' );
} );

test( 'Demo: existing option-group presets are reused as WP_Post objects', function () {
	cafecore_test_reset();

	$existing_id = wp_insert_post(
		array(
			'post_type'   => OptionGroup::POST_TYPE,
			'post_status' => 'publish',
			'post_title'  => 'Milk',
		)
	);

	$report = Installer::install( 'coffee-shop', true );

	Assert::same( 1, $report['option_groups']['reused'], 'the existing Milk group is reused' );
	Assert::same( 1, $report['option_groups']['created'], 'the other demo group is planned for creation' );
	Assert::true( get_post( $existing_id ) instanceof WP_Post, 'the original group remains intact' );
	Assert::same( 'Milk', get_post( $existing_id )->post_title );
} );

test( 'Demo: a menu with real items is left alone', function () {
	cafecore_test_reset();

	$mine = cafecore_test_product( array( ProductMeta::PRICE => 48000 ), 'publish', 'Our own latte' );

	$report = Installer::install( Presets::DEFAULT_PRESET );

	Assert::same( 0, $report['products']['created'], 'no demo product was added' );
	Assert::same( 1, count( get_posts( array( 'post_type' => ProductPostType::POST_TYPE ) ) ), 'the owner menu is the only menu' );
	Assert::same( 'Our own latte', get_post( $mine )->post_title, 'the owner product is untouched' );
	Assert::true( ! empty( $report['skipped_reasons'] ), 'the report explains why' );
} );

test( 'Demo: the report is honest about what each step did', function () {
	cafecore_test_reset();

	$report = Installer::install( 'restaurant' );

	foreach ( array( 'settings', 'categories', 'products', 'option_groups', 'tables', 'pages', 'skipped_reasons', 'dry_run', 'key' ) as $field ) {
		Assert::true( array_key_exists( $field, $report ), 'the report has ' . $field );
	}

	Assert::same( 'restaurant', $report['key'] );
	Assert::false( $report['dry_run'] );

	foreach ( array( 'categories', 'products', 'option_groups', 'tables', 'pages' ) as $step ) {
		Assert::true( is_array( $report[ $step ] ), $step . ' is reported as a structure, not a boolean' );
	}
} );
