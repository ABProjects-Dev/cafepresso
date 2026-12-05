<?php
/**
 * Theme setup.
 *
 * @package CafePress\Theme
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers theme supports, menus and image sizes.
 *
 * @return void
 */
function cafepress_setup(): void {
	load_theme_textdomain( 'cafepress', CAFEPRESS_DIR . '/languages' );

	add_theme_support( 'automatic-feed-links' );
	add_theme_support( 'title-tag' );
	add_theme_support( 'post-thumbnails' );
	add_theme_support( 'responsive-embeds' );
	add_theme_support( 'align-wide' );
	add_theme_support( 'custom-logo', array(
		'height'      => 96,
		'width'       => 320,
		'flex-height' => true,
		'flex-width'  => true,
	) );
	add_theme_support( 'html5', array( 'search-form', 'comment-form', 'comment-list', 'gallery', 'caption', 'style', 'script' ) );
	add_theme_support( 'customize-selective-refresh-widgets' );
	add_theme_support( 'editor-styles' );
	add_editor_style( 'assets/css/editor.css' );

	// WooCommerce: declared support only, the shop integration lives in inc/integrations.
	add_theme_support( 'woocommerce' );
	add_theme_support( 'wc-product-gallery-zoom' );
	add_theme_support( 'wc-product-gallery-lightbox' );
	add_theme_support( 'wc-product-gallery-slider' );

	register_nav_menus( array(
		'primary' => __( 'Primary menu', 'cafepress' ),
		'footer'  => __( 'Footer menu', 'cafepress' ),
		'social'  => __( 'Social links', 'cafepress' ),
	) );

	add_image_size( 'cafepress-card', 640, 640, true );
	add_image_size( 'cafepress-wide', 1280, 720, true );
	add_image_size( 'cafepress-thumb', 320, 320, true );
}
add_action( 'after_setup_theme', 'cafepress_setup' );

/**
 * Content width used by oEmbed and the block editor.
 *
 * @return void
 */
function cafepress_content_width(): void {
	$GLOBALS['content_width'] = (int) apply_filters( 'cafepress/content_width', 760 );
}
add_action( 'after_setup_theme', 'cafepress_content_width', 0 );

/**
 * Registers widget areas.
 *
 * @return void
 */
function cafepress_widgets_init(): void {
	register_sidebar( array(
		'name'          => __( 'Footer column', 'cafepress' ),
		'id'            => 'footer-1',
		'description'   => __( 'Shown in the footer next to the cafe information.', 'cafepress' ),
		'before_widget' => '<section id="%1$s" class="cp-widget %2$s">',
		'after_widget'  => '</section>',
		'before_title'  => '<h2 class="cp-widget__title">',
		'after_title'   => '</h2>',
	) );

	register_sidebar( array(
		'name'          => __( 'Sidebar', 'cafepress' ),
		'id'            => 'sidebar-1',
		'description'   => __( 'Appears beside blog posts.', 'cafepress' ),
		'before_widget' => '<section id="%1$s" class="cp-widget %2$s">',
		'after_widget'  => '</section>',
		'before_title'  => '<h2 class="cp-widget__title">',
		'after_title'   => '</h2>',
	) );
}
add_action( 'widgets_init', 'cafepress_widgets_init' );

/**
 * Body classes used by the CSS.
 *
 * @param string[] $classes Existing classes.
 * @return string[]
 */
function cafepress_body_classes( array $classes ): array {
	if ( ! is_singular() ) {
		$classes[] = 'hfeed';
	}

	$classes[] = 'cp-theme';

	if ( is_active_sidebar( 'sidebar-1' ) && is_singular( 'post' ) ) {
		$classes[] = 'has-sidebar';
	}

	return $classes;
}
add_filter( 'body_class', 'cafepress_body_classes' );

/**
 * Pingback header on singular posts.
 *
 * @return void
 */
function cafepress_pingback_header(): void {
	if ( is_singular() && pings_open() ) {
		printf( '<link rel="pingback" href="%s">' . "\n", esc_url( get_bloginfo( 'pingback_url' ) ) );
	}
}
add_action( 'wp_head', 'cafepress_pingback_header' );

/**
 * Removes the WordPress "generator" noise and emoji payload.
 *
 * @return void
 */
function cafepress_head_cleanup(): void {
	remove_action( 'wp_head', 'wp_generator' );
	remove_action( 'wp_head', 'wlwmanifest_link' );
	remove_action( 'wp_head', 'rsd_link' );
	remove_action( 'wp_head', 'wp_shortlink_wp_head' );

	// Emoji detection is 2 requests' worth of parsing for no café benefit.
	remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
	remove_action( 'wp_print_styles', 'print_emoji_styles' );
	remove_action( 'admin_print_scripts', 'print_emoji_detection_script' );
	remove_action( 'admin_print_styles', 'print_emoji_styles' );
}
add_action( 'init', 'cafepress_head_cleanup' );
