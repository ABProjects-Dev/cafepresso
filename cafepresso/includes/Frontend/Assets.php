<?php
/**
 * Front-end assets.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\Frontend;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Enqueues the public bundle only where it is needed and exposes a small config
 * object to JavaScript. No jQuery dependency.
 */
final class Assets {

	const HANDLE = 'cafecore-frontend';

	const TOKENS_HANDLE = 'cafecore-tokens';

	const MENU_HANDLE = 'cafecore-menu';

	const ORDER_HANDLE = 'cafecore-order';

	const RESERVATION_HANDLE = 'cafecore-reservations';

	/**
	 * Registers hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue' ), 20 );
	}

	/**
	 * Whether the current request renders one of our shortcodes or templates.
	 *
	 * @return bool
	 */
	private function needed(): bool {
		if ( is_singular() ) {
			$post = get_post();
			if ( $post instanceof \WP_Post ) {
				foreach ( array( '[cafecore_', 'cafecore/' ) as $needle ) {
					if ( false !== strpos( (string) $post->post_content, $needle ) ) {
						return true;
					}
				}

				$template = get_page_template_slug( $post->ID );
				if ( is_string( $template ) && false !== strpos( $template, 'cafecore' ) ) {
					return true;
				}
			}
		}

		/**
		 * Filters whether the front-end bundle should load.
		 *
		 * @param bool $needed Detected automatically.
		 */
		return (bool) apply_filters( 'cafecore/frontend/assets/needed', false );
	}

	/**
	 * Enqueues CSS/JS.
	 *
	 * @return void
	 */
	public function enqueue(): void {
		if ( ! $this->needed() ) {
			return;
		}

		wp_enqueue_style(
			self::TOKENS_HANDLE,
			CAFECORE_URL . 'assets/css/tokens.css',
			array(),
			CAFECORE_VERSION
		);

		wp_enqueue_style(
			self::HANDLE,
			CAFECORE_URL . 'assets/css/frontend.css',
			array( self::TOKENS_HANDLE ),
			CAFECORE_VERSION
		);

		wp_enqueue_script(
			self::HANDLE,
			CAFECORE_URL . 'assets/js/frontend.js',
			array(),
			CAFECORE_VERSION,
			true
		);

		wp_script_add_data( self::HANDLE, 'strategy', 'defer' );

		// The menu controller lives in its own file and depends on the helpers
		// above; other phases add their own controllers the same way.
		wp_enqueue_script(
			self::MENU_HANDLE,
			CAFECORE_URL . 'assets/js/menu.js',
			array( self::HANDLE ),
			CAFECORE_VERSION,
			true
		);

		wp_script_add_data( self::MENU_HANDLE, 'strategy', 'defer' );

		// Ordering controller: only parsed where an add-to-order form exists.
		wp_enqueue_script(
			self::ORDER_HANDLE,
			CAFECORE_URL . 'assets/js/order.js',
			array( self::HANDLE ),
			CAFECORE_VERSION,
			true
		);

		wp_script_add_data( self::ORDER_HANDLE, 'strategy', 'defer' );

		// Booking controller: re-filters slots when the party size changes.
		wp_enqueue_script(
			self::RESERVATION_HANDLE,
			CAFECORE_URL . 'assets/js/reservations.js',
			array( self::HANDLE ),
			CAFECORE_VERSION,
			true
		);

		wp_script_add_data( self::RESERVATION_HANDLE, 'strategy', 'defer' );

		wp_localize_script(
			self::HANDLE,
			'cafecoreData',
			array(
				// No REST namespace is advertised: every public write is a real
				// form post to admin-post.php with a nonce, which works with the
				// script blocked as well. An empty `restUrl` here once told the JS
				// helper to call a route the plugin never registered.
				'homeUrl' => home_url( '/' ),
				'i18n'    => array(
					'loading'   => __( 'Loading…', 'cafepresso' ),
					'error'     => __( 'Something went wrong. Please try again.', 'cafepresso' ),
					'close'     => __( 'Close', 'cafepresso' ),
					'added'     => __( 'Added to the order', 'cafepresso' ),
					'required'  => __( 'Please choose the required options.', 'cafepresso' ),
					'noResults' => __( 'No items found.', 'cafepresso' ),
					'previous'  => __( 'Previous page', 'cafepresso' ),
					'next'      => __( 'Next page', 'cafepresso' ),
					'items'     => __( 'items', 'cafepresso' ),
					'adding'    => __( 'Adding…', 'cafepresso' ),
					'addFailed' => __( 'That item could not be added. Please try again.', 'cafepresso' ),
					'tooSmall'  => __( 'Too small', 'cafepresso' ),
					'pickTime'  => __( 'Please choose a time.', 'cafepresso' ),
				),
			)
		);
	}
}
