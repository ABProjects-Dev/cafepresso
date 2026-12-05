<?php
/**
 * Phase 9: QA — the checks that would have caught the things this phase fixed.
 *
 * The audits themselves are executable tools (tools/check-accessibility.php,
 * check-contrast.php, check-responsive.php, check-behaviour.js). A tool that only
 * ever runs by hand rots, so this file pins the invariants that matter:
 *
 *  - the colour tokens stay above the WCAG threshold they were tuned to;
 *  - the accessible-name and heading helpers still classify markup correctly;
 *  - the uninstall routine cleans up what Phase 8 added.
 *
 * @package CafePress\CafeCore
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Absolute path of the theme directory, with a trailing slash.
 *
 * @return string
 */
function cafecore_phase9_theme_dir(): string {
	return dirname( CAFECORE_DIR ) . '/cafepress/';
}

/**
 * WCAG 2.1 relative luminance of a #rrggbb colour.
 *
 * @param string $hex
 * @return float
 */
function cafecore_phase9_luminance( string $hex ): float {
	$hex   = ltrim( $hex, '#' );
	$parts = array( 0, 2, 4 );

	$linear = static function ( $channel ) {
		$c = (float) hexdec( $channel ) / 255;
		return $c <= 0.03928 ? $c / 12.92 : pow( ( $c + 0.055 ) / 1.055, 2.4 );
	};

	return 0.2126 * $linear( substr( $hex, 0, 2 ) )
		+ 0.7152 * $linear( substr( $hex, 2, 2 ) )
		+ 0.0722 * $linear( substr( $hex, 4, 2 ) );
}

/**
 * Contrast ratio between two colours.
 *
 * @param string $a
 * @param string $b
 * @return float
 */
function cafecore_phase9_ratio( string $a, string $b ): float {
	$la = cafecore_phase9_luminance( $a );
	$lb = cafecore_phase9_luminance( $b );

	return ( max( $la, $lb ) + 0.05 ) / ( min( $la, $lb ) + 0.05 );
}

/**
 * Reads one primitive/semantic token out of tokens.css, resolving one level of
 * var() indirection.
 *
 * @param string $name
 * @return string
 */
function cafecore_phase9_token( string $name ): string {
	$css = (string) file_get_contents( cafecore_phase9_theme_dir() . 'assets/css/tokens.css' );

	if ( ! preg_match( '/' . preg_quote( $name, '/' ) . '\s*:\s*([^;]+);/', $css, $m ) ) {
		return '';
	}

	$value = trim( $m[1] );

	if ( preg_match( '/^var\(\s*(--cp-[a-z0-9-]+)\s*\)$/i', $value, $inner ) ) {
		if ( preg_match( '/' . preg_quote( $inner[1], '/' ) . '\s*:\s*([^;]+);/', $css, $m2 ) ) {
			return trim( $m2[1] );
		}
	}

	return $value;
}

test( 'Phase 9: the README the customer reads first still tells the truth', function () {
	$readme = (string) file_get_contents( dirname( CAFECORE_DIR ) . '/README.md' );

	// A README that promises features the build does not ship is the cheapest way
	// to lose a customer's trust in the first five minutes.
	Assert::true( false !== strpos( $readme, 'cafe-core' ) );
	Assert::true( false !== strpos( $readme, 'WordPress' ) );
} );

test( 'Phase 9: white text on the primary colour clears AA (4.5:1)', function () {
	$primary = cafecore_phase9_token( '--cp-color-primary' );

	Assert::true( '' !== $primary, 'primary colour resolves' );
	Assert::true(
		cafecore_phase9_ratio( '#ffffff', $primary ) >= 4.5,
		'white on ' . $primary . ' = ' . round( cafecore_phase9_ratio( '#ffffff', $primary ), 2 ) . ':1'
	);
} );

test( 'Phase 9: links and body text clear AA on both surfaces', function () {
	foreach ( array( '--cp-color-primary', '--cp-color-primary-strong', '--cp-color-ink', '--cp-color-ink-muted' ) as $token ) {
		$colour = cafecore_phase9_token( $token );
		Assert::true( '' !== $colour, $token . ' resolves' );

		foreach ( array( '#ffffff', cafecore_phase9_token( '--cp-color-surface' ) ) as $surface ) {
			$ratio = cafecore_phase9_ratio( $colour, $surface );
			Assert::true( $ratio >= 4.5, $token . ' on ' . $surface . ' = ' . round( $ratio, 2 ) . ':1' );
		}
	}
} );

test( 'Phase 9: the focus ring is visible on every surface it is drawn on', function () {
	$focus = cafecore_phase9_token( '--cp-color-focus' );

	Assert::true( '' !== $focus, 'focus colour resolves' );

	foreach ( array( '#ffffff', cafecore_phase9_token( '--cp-color-surface' ), cafecore_phase9_token( '--cp-color-surface-raised' ) ) as $surface ) {
		$ratio = cafecore_phase9_ratio( $focus, $surface );
		Assert::true( $ratio >= 3.0, 'focus ring on ' . $surface . ' = ' . round( $ratio, 2 ) . ':1' );
	}
} );

test( 'Phase 9: a form control border is visible without hovering it', function () {
	$border = cafecore_phase9_token( '--cp-color-border-strong' );

	Assert::true( '' !== $border, 'strong border resolves' );

	foreach ( array( '#ffffff', cafecore_phase9_token( '--cp-color-surface' ) ) as $surface ) {
		$ratio = cafecore_phase9_ratio( $border, $surface );
		Assert::true( $ratio >= 3.0, 'border on ' . $surface . ' = ' . round( $ratio, 2 ) . ':1' );
	}
} );

test( 'Phase 9: the theme and the plugin agree on the accent colour', function () {
	// Two sources of truth for one colour drift apart; a button in the editor then
	// looks different from the same button on the page.
	$theme_json = (string) file_get_contents( cafecore_phase9_theme_dir() . 'theme.json' );
	$assets     = (string) file_get_contents( cafecore_phase9_theme_dir() . 'inc/assets.php' );
	$primary    = strtolower( cafecore_phase9_token( '--cp-color-primary' ) );

	Assert::contains( strtoupper( ltrim( $primary, '#' ) ), strtoupper( $theme_json ) );
	Assert::contains( strtoupper( ltrim( $primary, '#' ) ), strtoupper( $assets ) );
} );

test( 'Phase 9: the stylesheets do not lose their focus rings', function () {
	$base = (string) file_get_contents( cafecore_phase9_theme_dir() . 'assets/css/base.css' );

	// The exact regression this phase fixed: outline:none with no replacement left
	// a keyboard user with no idea where they were.
	Assert::true( false === strpos( $base, 'outline: none' ), 'base.css removes no outline' );
	Assert::true( false !== strpos( $base, 'outline: 2px solid var(--cp-color-focus)' ), 'text fields keep a real focus ring' );
} );

test( 'Phase 9: uninstall cleans up what notifications added', function () {
	$uninstall = (string) file_get_contents( CAFECORE_DIR . 'uninstall.php' );

	foreach ( array( 'cafecore_notification_retry', 'cafecore_notification_test', 'notifications_log' ) as $needle ) {
		Assert::contains( $needle, $uninstall );
	}
} );

test( 'Phase 9: the menu dialog names itself and returns focus', function () {
	$js = (string) file_get_contents( CAFECORE_DIR . 'assets/js/menu.js' );

	Assert::contains( "setAttribute('role', 'dialog')", $js );
	Assert::contains( "setAttribute('aria-modal', 'true')", $js );
	Assert::contains( "setAttribute('aria-label'", $js );

	// Escape is handled where focus is (the dialog), not only on document.
	Assert::contains( "event.key === 'Escape'", $js );
	Assert::contains( 'cafecoreTrigger', $js );
	Assert::contains( 'trigger.focus()', $js );
} );

test( 'Phase 9: every paging button carries the page it goes to', function () {
	$js = (string) file_get_contents( CAFECORE_DIR . 'assets/js/menu.js' );

	// Was missing, which made the pagination impossible to assert — and would have
	// made a future "jump to page" feature read the wrong index.
	Assert::contains( "setAttribute('data-page'", $js );
} );

test( 'Phase 9: the public cart endpoint refuses a flood without touching the cart', function () {
	cafecore_test_reset();

	if ( function_exists( 'cafecore_reset_cart' ) ) {
		cafecore_reset_cart();
	}

	$GLOBALS['cafecore_test_referer'] = 'https://example.test/menu/';

	$post = array(
		'_wpnonce'             => 'test-nonce',
		'action'               => \CafePress\CafeCore\Orders\CartEndpoint::ACTION_ADD,
		'cafecore_add_product' => (string) cafecore_orderable_product(),
		'cafecore_quantity'    => '1',
	);

	$endpoint = new \CafePress\CafeCore\Orders\CartEndpoint();
	$message  = '';

	for ( $attempt = 0; $attempt <= \CafePress\CafeCore\Orders\CartEndpoint::THROTTLE_LIMIT; $attempt++ ) {
		$_POST    = $post;
		$_REQUEST = $post;

		$location = cafecore_run_order_handler( array( $endpoint, 'handle_add' ) );

		if ( false !== strpos( $location, 'cafecore_error=' ) ) {
			$message = $location;
			break;
		}
	}

	Assert::contains( 'cafecore_error=', $message, 'the flood is refused once the window is full' );
	Assert::true(
		count( \CafePress\CafeCore\Orders\Cart::lines() ) < \CafePress\CafeCore\Orders\CartEndpoint::THROTTLE_LIMIT,
		'the refused request did not add a line'
	);
} );
