<?php
/**
 * Module wiring.
 *
 * These tests do not test behaviour — they test that the domain is actually
 * registered: post type, taxonomies, meta and the capability bridge. Without them
 * a refactor could silently drop a module from Plugin::$modules and everything
 * else would still pass.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

use CafePresso\CafeCore\Core\Capabilities;
use CafePresso\CafeCore\Core\PostTypeCaps;
use CafePresso\CafeCore\Menu\CategoryTaxonomy;
use CafePresso\CafeCore\Menu\MenuModule;
use CafePresso\CafeCore\Menu\MenuTagTaxonomy;
use CafePresso\CafeCore\Products\OptionGroup;
use CafePresso\CafeCore\Products\ProductMeta;
use CafePresso\CafeCore\Products\ProductPostType;
use CafePresso\CafeCore\Products\ProductsModule;

/**
 * @return array<string,mixed>
 */
function cafecore_registered(): array {
	return isset( $GLOBALS['cafecore_test_registered'] ) ? $GLOBALS['cafecore_test_registered'] : array();
}

/**
 * Module register() methods only queue hooks (init), so the callback has to be
 * invoked explicitly here — that is exactly what WordPress would do.
 *
 * @return void
 */
function cafecore_run_registered_hooks(): void {
	global $cafecore_test_hooks;

	foreach ( array( 'init', 'admin_init' ) as $hook ) {
		if ( empty( $cafecore_test_hooks[ $hook ] ) ) {
			continue;
		}

		foreach ( $cafecore_test_hooks[ $hook ] as $entry ) {
			call_user_func( $entry['callback'] );
		}
	}
}

test( 'Wiring: the menu and product modules boot', function () {
	$GLOBALS['cafecore_test_registered'] = array();

	( new MenuModule() )->register();
	( new ProductsModule() )->register();

	cafecore_run_registered_hooks();

	$registered = cafecore_registered();

	Assert::true( isset( $registered['post_types'][ ProductPostType::POST_TYPE ] ) );
	Assert::true( isset( $registered['post_types'][ OptionGroup::POST_TYPE ] ) );
	Assert::true( isset( $registered['taxonomies'][ CategoryTaxonomy::TAXONOMY ] ) );
	Assert::true( isset( $registered['taxonomies'][ MenuTagTaxonomy::TAXONOMY ] ) );
} );

test( 'Wiring: the product post type is registered with the expected contract', function () {
	$args = cafecore_registered()['post_types'][ ProductPostType::POST_TYPE ];

	Assert::true( $args['public'] );
	Assert::true( $args['show_in_rest'] );
	Assert::false( $args['show_in_menu'], 'the plugin menu is the entry point' );
	Assert::same( 'menu-items', $args['rest_base'] );
	Assert::same( array( 'cp_menu_item', 'cp_menu_items' ), $args['capability_type'] );
	Assert::true( $args['map_meta_cap'] );
	Assert::contains( 'thumbnail', implode( ',', $args['supports'] ) );
} );

test( 'Wiring: both taxonomies attach to the product post type', function () {
	$registered = cafecore_registered();

	foreach ( array( CategoryTaxonomy::TAXONOMY, MenuTagTaxonomy::TAXONOMY ) as $taxonomy ) {
		Assert::true(
			in_array( ProductPostType::POST_TYPE, $registered['taxonomies'][ $taxonomy ]['object_types'], true ),
			$taxonomy . ' must be attached to the product post type'
		);
	}
} );

test( 'Wiring: every product meta field is registered for the product post type', function () {
	$GLOBALS['cafecore_test_hooks'] = array();

	( new ProductsModule() )->register();

	cafecore_run_registered_hooks();

	$registered = cafecore_registered()['post_meta'][ ProductPostType::POST_TYPE ] ?? array();

	Assert::same( count( ProductMeta::fields() ), count( $registered ) );

	foreach ( array_keys( ProductMeta::fields() ) as $key ) {
		Assert::true( isset( $registered[ $key ] ), $key . ' must be registered' );
		Assert::false( $registered[ $key ]['show_in_rest'], 'REST is served by our own controller' );
	}
} );

test( 'Wiring: the capability bridge maps product caps onto cafecore_manage_menu', function () {
	$caps = PostTypeCaps::filter(
		array( 'edit_cp_menu_items' ),
		'edit_cp_menu_items',
		1,
		array()
	);

	Assert::same( array( Capabilities::MANAGE_MENU ), $caps );
} );

test( 'Wiring: read capabilities are never widened by the bridge', function () {
	Assert::same( array( 'read' ), PostTypeCaps::filter( array( 'read' ), 'read_cp_menu_items', 1, array() ) );
	Assert::same( array( 'read' ), PostTypeCaps::filter( array( 'read' ), 'read_private_cp_menu_items', 1, array() ) );
} );

test( 'Wiring: the post-id capabilities resolve through the post type', function () {
	$product = cafecore_test_product();

	$caps = PostTypeCaps::filter( array( 'edit_post' ), 'edit_post', 1, array( $product ) );

	Assert::same( array( Capabilities::MANAGE_MENU ), $caps );
} );

test( 'Wiring: capabilities for unknown post types are left untouched', function () {
	$input = array( 'edit_posts' );

	Assert::same( $input, PostTypeCaps::filter( $input, 'edit_posts', 1, array() ) );
	Assert::same( '', PostTypeCaps::detect_post_type( 'manage_options' ) );
} );

test( 'Wiring: the post type capability map is filterable', function () {
	$map = PostTypeCaps::map();

	Assert::same( Capabilities::MANAGE_MENU, $map['cp_menu_item'] );
	Assert::same( Capabilities::MANAGE_MENU, $map['cp_option_group'] );
	Assert::same( array( 'cp_menu_item', 'cp_option_group' ), array_keys( $map ), 'only registered post types are mapped' );
} );

/*
 * Phase 9 regression — the bug that only a real site could show.
 *
 * `Plugin::boot_modules()` listed the first six modules with fully qualified
 * names but wrote the last two as `Admin\Admin::class` and `Frontend\Frontend::class`.
 * Inside `namespace CafePresso\CafeCore\Core` those resolve to
 * `CafePresso\CafeCore\Core\Admin\Admin` and `CafePresso\CafeCore\Core\Frontend\Frontend`,
 * which do not exist, so both modules were skipped by the `class_exists()` guard:
 * no admin screens, and every front-end shortcode dead — a visitor saw the literal
 * text `[cafecore_contact_form]` instead of a form.
 *
 * The suite stayed green for six phases because each test instantiates the class
 * it needs by hand. These tests read the module list the way boot does.
 */
test( 'Phase 9: every module named in the boot list is a real class', function () {
	$list = apply_filters(
		'cafecore/modules',
		array(
			\CafePresso\CafeCore\Menu\MenuModule::class,
			\CafePresso\CafeCore\Products\ProductsModule::class,
			\CafePresso\CafeCore\Orders\OrdersModule::class,
			\CafePresso\CafeCore\Reservations\ReservationsModule::class,
			\CafePresso\CafeCore\Elementor\ElementorModule::class,
			\CafePresso\CafeCore\Notifications\NotificationsModule::class,
			\CafePresso\CafeCore\Admin\Admin::class,
			\CafePresso\CafeCore\Frontend\Frontend::class,
		)
	);

	$missing = array();

	foreach ( (array) $list as $module ) {
		if ( ! is_string( $module ) || ! class_exists( $module ) ) {
			$missing[] = (string) $module;
		}
	}

	Assert::same( array(), $missing, 'no module in the boot list is a typo' );
} );

test( 'Phase 9: the source of the module list uses fully qualified class names', function () {
	// A behavioural test cannot catch this on its own: class_exists('') is quiet and
	// the string is built at compile time, so the only honest check is the source.
	$source = (string) file_get_contents( CAFECORE_DIR . 'includes/Core/Plugin.php' );

	Assert::true( '' !== $source, 'the boot file is readable' );

	// Inside `namespace CafePresso\CafeCore\Core`, a relative `Admin\Admin::class`
	// resolves one directory deeper than intended. Absolute names cannot.
	Assert::false(
		(bool) preg_match( '/^\s*(Admin|Frontend|Menu|Products|Orders|Reservations|Elementor|Notifications)\\\\[A-Za-z]+::class,/m', $source ),
		'no module name in the boot list is written relative to the current namespace'
	);

	Assert::contains( '\\CafePresso\\CafeCore\\Admin\\Admin::class', $source );
	Assert::contains( '\\CafePresso\\CafeCore\\Frontend\\Frontend::class', $source );
} );

test( 'Phase 9: a module that cannot be resolved is reported, not swallowed', function () {
	\CafePresso\CafeCore\Core\Diagnostics::clear();

	Assert::false( \CafePresso\CafeCore\Core\Diagnostics::has_problems(), 'a clean boot has no problems' );

	\CafePresso\CafeCore\Core\Diagnostics::missing_module( 'CafePresso\\CafeCore\\Core\\Frontend\\Frontend' );

	Assert::true( \CafePresso\CafeCore\Core\Diagnostics::has_problems(), 'the skip is recorded' );
	Assert::contains( 'Frontend', \CafePresso\CafeCore\Core\Diagnostics::summary() );

	$before = \CafePresso\CafeCore\Core\Diagnostics::problems();

	\CafePresso\CafeCore\Core\Diagnostics::missing_module( 'CafePresso\\CafeCore\\Core\\Frontend\\Frontend' );

	Assert::same( $before, \CafePresso\CafeCore\Core\Diagnostics::problems(), 'the same module is recorded once' );

	\CafePresso\CafeCore\Core\Diagnostics::clear();

	Assert::false( \CafePresso\CafeCore\Core\Diagnostics::has_problems(), 'clearing forgets it' );
} );

test( 'Diagnostics: debug mode writes one redacted line, and nothing when it is off', function () {
	cafecore_test_reset();

	$lines = array();

	// Returning '' drops the line, so the test itself writes no error log.
	add_filter(
		'cafecore/diagnostics/log',
		static function ( $line ) use ( &$lines ) {
			$lines[] = $line;

			return '';
		}
	);

	$error = new RuntimeException( 'gateway said: api_key=sk_live_12345' );

	Assert::false( \CafePresso\CafeCore\Core\Diagnostics::debug_enabled(), 'off unless the site asks' );

	\CafePresso\CafeCore\Core\Diagnostics::log( 'off', $error );

	Assert::same( array(), $lines, 'nothing is written when debug mode is off' );

	\CafePresso\CafeCore\Core\Settings::update( array( 'general' => array( 'debug_mode' => true ) ) );

	Assert::true( \CafePresso\CafeCore\Core\Diagnostics::debug_enabled() );

	\CafePresso\CafeCore\Core\Diagnostics::log( "two\nlines", $error );

	Assert::same( 1, count( $lines ) );
	Assert::contains( 'two lines', $lines[0], 'a line break cannot forge a second log line' );
	Assert::contains( 'RuntimeException', $lines[0] );
	Assert::contains( 'api_key=[redacted]', $lines[0] );
	Assert::false( strpos( $lines[0], 'sk_live_12345' ) !== false, 'a key never reaches the log' );
} );
