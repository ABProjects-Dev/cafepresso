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
 * Registers the public bundle and enqueues it only where it is needed, and
 * exposes a small config object to JavaScript. No jQuery dependency.
 *
 * Every handle is *registered* on every public request, but nothing is loaded
 * until something asks: the shared helpers and the stylesheet when the request
 * renders one of our pages, and each controller when the markup it enhances is
 * actually rendered (`Assets::controller()`). A booking page used to download
 * the menu and ordering controllers as well, and a menu page the booking one.
 */
final class Assets {

	const HANDLE = 'cafecore-frontend';

	const TOKENS_HANDLE = 'cafecore-tokens';

	const MENU_HANDLE = 'cafecore-menu';

	const ORDER_HANDLE = 'cafecore-order';

	const RESERVATION_HANDLE = 'cafecore-reservations';

	/**
	 * Whether the shared helpers and the stylesheet are already enqueued.
	 *
	 * @var bool
	 */
	private static $base_enqueued = false;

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
	 * Registers every handle, then loads the shared bundle when this request
	 * needs it.
	 *
	 * @return void
	 */
	public function enqueue(): void {
		self::register_handles();

		if ( ! $this->needed() && ! self::controller_requested() ) {
			return;
		}

		self::enqueue_base();
	}

	/**
	 * Loads one controller — and the shared helpers it depends on — for markup
	 * that is being rendered right now.
	 *
	 * Called from the renderer, which is after `wp_head`: WordPress prints the
	 * script in the footer, where a deferred controller belongs anyway.
	 *
	 * @param string $handle One of the handle constants.
	 * @return void
	 */
	public static function controller( string $handle ): void {
		if ( ! function_exists( 'wp_enqueue_script' ) ) {
			return;
		}

		self::register_handles();
		self::enqueue_base();

		wp_enqueue_script( $handle );
	}

	/**
	 * Whether something already asked for a controller this request — an
	 * Elementor widget through `get_script_depends()`, say.
	 *
	 * @return bool
	 */
	private static function controller_requested(): bool {
		if ( ! function_exists( 'wp_script_is' ) ) {
			return false;
		}

		foreach ( array( self::MENU_HANDLE, self::ORDER_HANDLE, self::RESERVATION_HANDLE ) as $handle ) {
			if ( wp_script_is( $handle, 'enqueued' ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Registers the stylesheet, the shared helpers and the three controllers.
	 *
	 * Registration is not loading: a handle nothing enqueues costs a row in an
	 * array. Registering all of them on every request is what lets an Elementor
	 * widget name `cafecore-reservations` as a dependency on a page that has no
	 * shortcode in its content.
	 *
	 * @return void
	 */
	private static function register_handles(): void {
		if ( ! function_exists( 'wp_register_script' ) ) {
			return;
		}

		wp_register_style(
			self::TOKENS_HANDLE,
			CAFECORE_URL . 'assets/css/tokens.css',
			array(),
			CAFECORE_VERSION
		);

		wp_register_style(
			self::HANDLE,
			CAFECORE_URL . 'assets/css/frontend.css',
			array( self::TOKENS_HANDLE ),
			CAFECORE_VERSION
		);

		$scripts = array(
			self::HANDLE             => 'assets/js/frontend.js',
			self::MENU_HANDLE        => 'assets/js/menu.js',
			self::ORDER_HANDLE       => 'assets/js/order.js',
			self::RESERVATION_HANDLE => 'assets/js/reservations.js',
		);

		foreach ( $scripts as $handle => $relative ) {
			wp_register_script(
				$handle,
				CAFECORE_URL . $relative,
				self::HANDLE === $handle ? array() : array( self::HANDLE ),
				CAFECORE_VERSION,
				true
			);

			wp_script_add_data( $handle, 'strategy', 'defer' );
		}
	}

	/**
	 * Loads the stylesheet and the shared helpers, once per request.
	 *
	 * @return void
	 */
	private static function enqueue_base(): void {
		if ( self::$base_enqueued || ! function_exists( 'wp_enqueue_script' ) ) {
			return;
		}

		self::$base_enqueued = true;

		wp_enqueue_style( self::TOKENS_HANDLE );
		wp_enqueue_style( self::HANDLE );
		wp_enqueue_script( self::HANDLE );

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
