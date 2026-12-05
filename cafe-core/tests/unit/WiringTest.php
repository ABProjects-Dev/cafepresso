<?php
/**
 * Module wiring.
 *
 * These tests do not test behaviour — they test that the domain is actually
 * registered: post type, taxonomies, meta and the capability bridge. Without them
 * a refactor could silently drop a module from Plugin::$modules and everything
 * else would still pass.
 *
 * @package CafePress\CafeCore
 */

declare(strict_types=1);

use CafePress\CafeCore\Core\Capabilities;
use CafePress\CafeCore\Core\PostTypeCaps;
use CafePress\CafeCore\Menu\CategoryTaxonomy;
use CafePress\CafeCore\Menu\MenuModule;
use CafePress\CafeCore\Menu\MenuTagTaxonomy;
use CafePress\CafeCore\Products\OptionGroup;
use CafePress\CafeCore\Products\ProductMeta;
use CafePress\CafeCore\Products\ProductPostType;
use CafePress\CafeCore\Products\ProductsModule;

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
	Assert::same( Capabilities::MANAGE_SETTINGS, $map['cp_message'] );
} );
