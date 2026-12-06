<?php
/**
 * Platform and plugin dependency checks.
 *
 * @package CafePress\CafeCore
 */

declare(strict_types=1);

use CafePress\CafeCore\Core\Requirements;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

test( 'Requirements: WooCommerce is mandatory and its active record works before its class loads', function () {
	$original = get_option( 'active_plugins', array() );

	$GLOBALS['cafecore_test_options']['active_plugins'] = array();
	Assert::false( Requirements::has_woocommerce(), 'not installed or active means unavailable' );
	Assert::true(
		in_array( 'WooCommerce must be installed and active to use CafePress.', Requirements::problems(), true ),
		'the activation problem explains the requirement'
	);

	$GLOBALS['cafecore_test_options']['active_plugins'] = array( 'woocommerce/woocommerce.php' );
	Assert::true( Requirements::has_woocommerce(), 'the active plugin record is available before WooCommerce classes load' );

	$GLOBALS['cafecore_test_options']['active_plugins'] = $original;
} );
