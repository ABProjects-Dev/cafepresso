<?php
/**
 * Asset loading.
 *
 * @package CafePress\Theme
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Version for cache busting: file mtime in development, theme version otherwise.
 *
 * @param string $relative Path relative to the theme root.
 * @return string
 */
function cafepress_asset_version( string $relative ): string {
	if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
		$path = CAFEPRESS_DIR . '/' . ltrim( $relative, '/' );
		if ( is_readable( $path ) ) {
			return (string) filemtime( $path );
		}
	}

	return CAFEPRESS_VERSION;
}

/**
 * Enqueues styles and scripts.
 *
 * One stylesheet chain, conditionally extended, so the initial CSS payload stays
 * small. No web font is loaded by default (privacy + performance); the stack is
 * configurable from the Customizer.
 *
 * @return void
 */
function cafepress_enqueue_assets(): void {
	$css = array(
		'cafepress-tokens'     => 'assets/css/tokens.css',
		'cafepress-base'       => 'assets/css/base.css',
		'cafepress-layout'     => 'assets/css/layout.css',
		'cafepress-components' => 'assets/css/components.css',
	);

	$deps = array();
	foreach ( $css as $handle => $file ) {
		wp_enqueue_style( $handle, CAFEPRESS_URI . '/' . $file, $deps, cafepress_asset_version( $file ) );
		$deps = array( $handle );
	}

	if ( is_rtl() ) {
		wp_enqueue_style(
			'cafepress-rtl',
			CAFEPRESS_URI . '/assets/css/rtl.css',
			array( 'cafepress-components' ),
			cafepress_asset_version( 'assets/css/rtl.css' )
		);
	}

	wp_enqueue_style(
		'cafepress-style',
		get_stylesheet_uri(),
		array( 'cafepress-components' ),
		cafepress_asset_version( 'style.css' )
	);

	// Shop styles only where they can apply: a site without WooCommerce should not
	// download 450 lines of product-grid CSS.
	if ( class_exists( 'WooCommerce' ) ) {
		wp_enqueue_style(
			'cafepress-shop',
			CAFEPRESS_URI . '/assets/css/shop.css',
			array( 'cafepress-components' ),
			cafepress_asset_version( 'assets/css/shop.css' )
		);
	}

	wp_add_inline_style( 'cafepress-tokens', cafepress_inline_tokens() );

	wp_enqueue_script(
		'cafepress-navigation',
		CAFEPRESS_URI . '/assets/js/navigation.js',
		array(),
		cafepress_asset_version( 'assets/js/navigation.js' ),
		true
	);

	wp_localize_script(
		'cafepress-navigation',
		'cafepressTheme',
		array(
			'i18n' => array(
				'openMenu'  => __( 'Open menu', 'cafepress' ),
				'closeMenu' => __( 'Close menu', 'cafepress' ),
				'expand'    => __( 'Expand submenu', 'cafepress' ),
			),
		)
	);

	if ( is_singular() && comments_open() && get_option( 'thread_comments' ) ) {
		wp_enqueue_script( 'comment-reply' );
	}
}
add_action( 'wp_enqueue_scripts', 'cafepress_enqueue_assets' );

/**
 * Design tokens overridden by the Customizer.
 *
 * The theme writes only semantic custom properties, never whole rules, so the
 * design system stays in one place and user choices are validated upstream
 * (sanitize_hex_color) before they reach this point.
 *
 * @return string
 */
function cafepress_inline_tokens(): string {
	$defaults = cafepress_default_tokens();

	// An empty Customizer value must not produce "color:" with no value, which
	// would invalidate the whole declaration block.
	$color = static function ( string $mod, string $fallback ): string {
		$value = sanitize_hex_color( (string) get_theme_mod( $mod, $fallback ) );
		return $value ? $value : $fallback;
	};

	$number = static function ( string $mod, int $fallback, int $min, int $max ): string {
		$value = (int) get_theme_mod( $mod, $fallback );
		return (string) max( $min, min( $max, $value > 0 ? $value : $fallback ) );
	};

	$map = array(
		'--cp-color-primary'   => $color( 'cafepress_color_primary', $defaults['primary'] ),
		'--cp-color-accent'    => $color( 'cafepress_color_accent', $defaults['accent'] ),
		'--cp-color-surface'   => $color( 'cafepress_color_surface', $defaults['surface'] ),
		'--cp-color-ink'       => $color( 'cafepress_color_ink', $defaults['ink'] ),
		'--cp-radius-card'     => $number( 'cafepress_radius', (int) $defaults['radius'], 0, 48 ) . 'px',
		'--cp-container-width' => $number( 'cafepress_container', (int) $defaults['container'], 640, 1920 ) . 'px',
	);

	// Sticky is the default; the Customizer can turn it off, in which case the
	// header scrolls away like a normal document header.
	if ( ! get_theme_mod( 'cafepress_header_sticky', true ) ) {
		$map['--cp-header-position'] = 'static';
	}

	$css = ':root{';
	foreach ( $map as $property => $value ) {
		$css .= $property . ':' . $value . ';';
	}
	$css .= '}';

	return $css;
}

/**
 * Default design tokens (mirrored in theme.json).
 *
 * @return array<string,string|int>
 */
function cafepress_default_tokens(): array {
	return array(
		'primary'   => '#C97B4A',
		'accent'    => '#7E8C6E',
		'surface'   => '#FBF8F3',
		'ink'       => '#2B211B',
		'radius'    => 14,
		'container' => 1180,
	);
}

/**
 * Preload the hero image when the page uses one (LCP hint).
 *
 * @return void
 */
function cafepress_preload_hero(): void {
	if ( ! is_front_page() || ! has_post_thumbnail() ) {
		return;
	}

	$image = wp_get_attachment_image_src( (int) get_post_thumbnail_id(), 'cafepress-wide' );

	if ( ! is_array( $image ) ) {
		return;
	}

	printf(
		'<link rel="preload" as="image" href="%s" fetchpriority="high">' . "\n",
		esc_url( $image[0] )
	);
}
add_action( 'wp_head', 'cafepress_preload_hero', 2 );
