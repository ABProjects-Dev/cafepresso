<?php
/**
 * Template tags.
 *
 * Every function here echoes or returns already-escaped markup. Templates must
 * not build HTML themselves; they call these.
 *
 * @package CafePress\Theme
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether Cafe Core is available.
 *
 * @return bool
 */
function cafepress_has_core(): bool {
	return function_exists( 'cafecore' ) || class_exists( 'CafePress\\CafeCore\\Core\\Settings' );
}

/**
 * Site business information with a safe fallback map.
 *
 * @return array<string,string>
 */
function cafepress_business(): array {
	if ( cafepress_has_core() && class_exists( 'CafePress\\CafeCore\\Core\\Settings' ) ) {
		$business = \CafePress\CafeCore\Core\Settings::business();

		if ( '' === $business['name'] ) {
			$business['name'] = (string) get_bloginfo( 'name' );
		}

		return $business;
	}

	return array(
		'name'     => (string) get_bloginfo( 'name' ),
		'tagline'  => (string) get_bloginfo( 'description' ),
		'phone'    => '',
		'whatsapp' => '',
		'email'    => '',
		'address'  => '',
	);
}

/**
 * Renders the site branding: logo, name, tagline.
 *
 * @return void
 */
function cafepress_site_branding(): void {
	$business = cafepress_business();

	echo '<div class="cp-branding">';

	if ( has_custom_logo() ) {
		the_custom_logo();
	} else {
		printf(
			'<a class="cp-branding__name" href="%1$s" rel="home">%2$s</a>',
			esc_url( home_url( '/' ) ),
			esc_html( $business['name'] )
		);
	}

	if ( '' !== $business['tagline'] && is_front_page() ) {
		printf( '<p class="cp-branding__tagline">%s</p>', esc_html( $business['tagline'] ) );
	}

	echo '</div>';
}

/**
 * Primary navigation with a keyboard-accessible fallback.
 *
 * @return void
 */
function cafepress_primary_nav(): void {
	echo '<nav class="cp-nav" id="cp-primary-nav" aria-label="' . esc_attr__( 'Primary', 'cafepress' ) . '">';

	if ( has_nav_menu( 'primary' ) ) {
		wp_nav_menu( array(
			'theme_location' => 'primary',
			'container'      => false,
			'menu_class'     => 'cp-menu',
			'depth'          => 2,
			'fallback_cb'    => false,
		) );
	} else {
		wp_page_menu( array(
			'menu_class' => 'cp-menu',
			'before'     => '',
			'after'      => '',
		) );
	}

	echo '</nav>';
}

/**
 * Button that toggles the mobile navigation.
 *
 * @return void
 */
function cafepress_nav_toggle(): void {
	printf(
		'<button type="button" class="cp-nav-toggle" aria-controls="cp-primary-nav" aria-expanded="false">
			<span class="cp-nav-toggle__bars" aria-hidden="true"></span>
			<span class="screen-reader-text">%s</span>
		</button>',
		esc_html__( 'Menu', 'cafepress' )
	);
}

/**
 * Prints the meta line for a post (date + reading time).
 *
 * @return void
 */
function cafepress_post_meta(): void {
	if ( 'post' !== get_post_type() ) {
		return;
	}

	$date = get_the_date();

	echo '<div class="cp-entry-meta">';
	printf(
		'<time datetime="%1$s" class="cp-entry-meta__date">%2$s</time>',
		esc_attr( get_the_date( DATE_W3C ) ),
		esc_html( (string) $date )
	);
	echo '</div>';
}

/**
 * Post thumbnail with responsive attributes and a graceful fallback.
 *
 * @param string $size Image size.
 * @return void
 */
function cafepress_post_thumbnail( string $size = 'cafepress-card' ): void {
	if ( ! has_post_thumbnail() ) {
		return;
	}

	echo '<figure class="cp-entry-media">';
	the_post_thumbnail(
		$size,
		array(
			'class'    => 'cp-entry-media__img',
			'loading'  => is_singular() && ! is_front_page() ? 'eager' : 'lazy',
			'decoding' => 'async',
		)
	);
	echo '</figure>';
}

/**
 * Pagination wrapper with proper accessibility labels.
 *
 * @return void
 */
function cafepress_pagination(): void {
	the_posts_pagination( array(
		'mid_size'           => 1,
		'prev_text'          => esc_html__( 'Previous', 'cafepress' ),
		'next_text'          => esc_html__( 'Next', 'cafepress' ),
		'screen_reader_text' => esc_html__( 'Posts navigation', 'cafepress' ),
		'class'              => 'cp-pagination',
	) );
}

/**
 * WhatsApp call-to-action link, only when a number is configured.
 *
 * @param string $message Pre-filled message.
 * @return string Escaped URL or '' when unavailable.
 */
function cafepress_whatsapp_url( string $message = '' ): string {
	$business = cafepress_business();

	if ( '' === $business['whatsapp'] ) {
		return '';
	}

	$number = preg_replace( '/\D+/', '', $business['whatsapp'] );

	if ( '' === $number ) {
		return '';
	}

	$url = 'https://wa.me/' . $number;

	if ( '' !== $message ) {
		$url .= '?text=' . rawurlencode( $message );
	}

	return esc_url( $url );
}

/**
 * The "open now / closed" badge for the header.
 *
 * @return void
 */
function cafepress_open_status(): void {
	if ( ! cafepress_has_core() || ! class_exists( 'CafePress\\CafeCore\\Core\\Settings' ) ) {
		return;
	}

	$week = (array) \CafePress\CafeCore\Core\Settings::get( 'hours.weekly', array() );

	if ( ! $week ) {
		return;
	}

	// wp_date() applies the site timezone, which is what the opening hours refer to.
	$weekday = strtolower( (string) wp_date( 'l' ) );
	$day     = isset( $week[ $weekday ] ) ? (array) $week[ $weekday ] : array();

	if ( empty( $day ) || ! empty( $day['closed'] ) ) {
		printf(
			'<span class="cp-status cp-status--closed">%s</span>',
			esc_html__( 'Closed today', 'cafepress' )
		);
		return;
	}

	$now   = current_time( 'H:i' );
	$open  = isset( $day['open'] ) ? (string) $day['open'] : '';
	$close = isset( $day['close'] ) ? (string) $day['close'] : '';
	$is_on = ( '' !== $open && '' !== $close && $now >= $open && $now <= $close );

	printf(
		'<span class="cp-status %1$s">%2$s</span>',
		$is_on ? 'cp-status--open' : 'cp-status--closed',
		$is_on
			? esc_html( sprintf( /* translators: %s: closing time. */ __( 'Open until %s', 'cafepress' ), $close ) )
			: esc_html( sprintf( /* translators: %s: opening time. */ __( 'Opens at %s', 'cafepress' ), $open ) )
	);
}
