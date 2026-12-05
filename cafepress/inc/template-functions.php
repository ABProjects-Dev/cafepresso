<?php
/**
 * Template helpers used by multiple templates.
 *
 * @package CafePress\Theme
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders a template part with data, escaping is the part's responsibility.
 *
 * @param string              $slug Template part slug relative to template-parts/.
 * @param string              $name Optional specialised name.
 * @param array<string,mixed> $args Data for the part.
 * @return void
 */
function cafepress_part( string $slug, string $name = '', array $args = array() ): void {
	get_template_part( 'template-parts/' . $slug, $name, $args );
}

/**
 * Whether the current page is built with Elementor.
 *
 * @return bool
 */
function cafepress_is_elementor_page(): bool {
	if ( ! did_action( 'elementor/loaded' ) || ! class_exists( '\\Elementor\\Plugin' ) ) {
		return false;
	}

	$plugin = \Elementor\Plugin::$instance;

	if ( ! isset( $plugin->documents ) ) {
		return false;
	}

	$document = $plugin->documents->get( get_the_ID() );

	return $document && method_exists( $document, 'is_built_with_elementor' ) && $document->is_built_with_elementor();
}

/**
 * Whether the current template should render the page title.
 *
 * Elementor pages and the front page usually supply their own hero.
 *
 * @return bool
 */
function cafepress_show_page_title(): bool {
	if ( cafepress_is_elementor_page() ) {
		return false;
	}

	return (bool) apply_filters( 'cafepress/show_page_title', ! is_front_page() );
}

/**
 * Page header block (title + optional subtitle) shared by templates.
 *
 * @param string $subtitle Optional subtitle.
 * @return void
 */
function cafepress_page_header( string $subtitle = '' ): void {
	if ( is_front_page() ) {
		return;
	}

	printf(
		'<header class="cp-page-header"><div class="cp-container"><h1 class="cp-page-title">%s</h1>',
		esc_html( (string) get_the_title() )
	);

	if ( '' !== $subtitle ) {
		printf( '<p class="cp-page-subtitle">%s</p>', esc_html( $subtitle ) );
	}

	echo '</div></header>';
}

/**
 * Breadcrumbs (kept deliberately tiny and Schema-compatible).
 *
 * @return void
 */
function cafepress_breadcrumbs(): void {
	if ( is_front_page() ) {
		return;
	}

	$items = array(
		array(
			'name' => __( 'Home', 'cafepress' ),
			'url'  => home_url( '/' ),
		),
	);

	if ( is_singular() ) {
		$items[] = array(
			'name' => (string) get_the_title(),
			'url'  => '',
		);
	} elseif ( is_archive() ) {
		$items[] = array(
			'name' => (string) get_the_archive_title(),
			'url'  => '',
		);
	}

	echo '<nav class="cp-breadcrumbs" aria-label="' . esc_attr__( 'Breadcrumb', 'cafepress' ) . '"><ol>';
	foreach ( $items as $item ) {
		if ( '' !== $item['url'] ) {
			printf( '<li><a href="%s">%s</a></li>', esc_url( $item['url'] ), esc_html( $item['name'] ) );
		} else {
			printf( '<li aria-current="page">%s</li>', esc_html( $item['name'] ) );
		}
	}
	echo '</ol></nav>';
}

/**
 * Notice shown to admins when Cafe Core is missing (the theme alone shows a
 * skeleton site, but the menu/reservations need the plugin).
 *
 * @return void
 */
function cafepress_missing_core_notice(): void {
	if ( cafepress_has_core() || ! current_user_can( 'install_plugins' ) ) {
		return;
	}

	printf(
		'<div class="notice notice-warning"><p><strong>%1$s</strong> %2$s</p><p><a class="button" href="%3$s">%4$s</a></p></div>',
		esc_html__( 'Cafe Core is not active.', 'cafepress' ),
		esc_html__( 'The digital menu, QR codes, reservations and business settings live in the Cafe Core plugin. The theme keeps working without it, but those features stay hidden.', 'cafepress' ),
		esc_url( admin_url( 'plugin-install.php?s=cafe+core&tab=search&type=term' ) ),
		esc_html__( 'Install Cafe Core', 'cafepress' )
	);
}
add_action( 'admin_notices', 'cafepress_missing_core_notice' );

/**
 * Page templates that ship with Cafe Core rather than with this theme.
 *
 * The menu page is provisioned with `templates/page-menu.php` and the template is
 * written by the plugin, so the page keeps its layout when the visitor switches to
 * a default theme — the menu is business data, not a theme detail. WordPress only
 * lists templates it finds in the theme, so this filter adds Cafe Core's own.
 *
 * @param array<string,string> $templates Registered page templates.
 * @return array<string,string>
 */
function cafepress_core_page_templates( array $templates ): array {
	if ( ! cafepress_has_core() ) {
		return $templates;
	}

	$core = defined( 'CAFECORE_DIR' ) ? CAFECORE_DIR . 'templates/page-menu.php' : '';

	if ( '' === $core || ! is_readable( $core ) ) {
		return $templates;
	}

	$templates['templates/page-menu.php'] = __( 'Menu (Cafe Core)', 'cafepress' );

	// The checkout page reuses the same wide wrapper: it is the same kind of
	// full-bleed business screen and must not inherit a blog's narrow column.
	$templates['templates/page-checkout.php'] = __( 'Order page (Cafe Core)', 'cafepress' );

	return $templates;
}
add_filter( 'theme_page_templates', 'cafepress_core_page_templates' );

