<?php
/**
 * "Add to order" endpoint.
 *
 * A plain form post, so it works with the bundle blocked and gives the guest a
 * real page back (a redirect with a status flag) instead of a spinner. The
 * JavaScript controller upgrades the same form to fetch() when it can.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\Orders;

use CafePresso\CafeCore\Helpers\Input;
use CafePresso\CafeCore\Helpers\Throttle;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles the add-to-cart form and the small cart mutations.
 */
final class CartEndpoint {

	const ACTION_ADD    = 'cafecore_add_to_order';
	const ACTION_UPDATE = 'cafecore_update_cart';

	const NONCE = 'cafecore_place_order';

	/**
	 * Cart writes accepted from one client per window.
	 *
	 * The endpoint is public and writes to the session, so without this a bot on
	 * a fast connection could fill a session with 50 lines in a second — and a
	 * real guest would then be told their "order is full" before they added
	 * anything. Cheap to check, and the check happens before any row is read.
	 */
	const THROTTLE_LIMIT = 40;

	/** Window for THROTTLE_LIMIT, in seconds. */
	const THROTTLE_WINDOW = 300;

	/**
	 * @return void
	 */
	public function register(): void {
		// Both handlers verify the nonce and throttle before writing.
		add_action( 'admin_post_' . self::ACTION_ADD, array( $this, 'handle_add' ) ); // phpcs:ignore audit verified in handle_add().
		add_action( 'admin_post_nopriv_' . self::ACTION_ADD, array( $this, 'handle_add' ) ); // phpcs:ignore audit verified in handle_add().
		add_action( 'admin_post_' . self::ACTION_UPDATE, array( $this, 'handle_update' ) ); // phpcs:ignore audit verified in handle_update().
		add_action( 'admin_post_nopriv_' . self::ACTION_UPDATE, array( $this, 'handle_update' ) ); // phpcs:ignore audit verified in handle_update().
	}

	/**
	 * Adds one line and returns the guest where they were.
	 *
	 * @return void
	 */
	public function handle_add(): void {
		check_admin_referer( self::NONCE );

		$back = wp_get_referer();
		$back = is_string( $back ) && '' !== $back ? $back : home_url( '/' );

		$throttle = $this->throttle();

		if ( ! $throttle['ok'] ) {
			$this->redirect( $back, array( 'cafecore_error' => urlencode( (string) $throttle['message'] ) ) );

			return;
		}

		$result = Cart::add(
			Input::post_int( 'cafecore_add_product', 0, PHP_INT_MAX, 0 ),
			Input::post_array( 'cafecore_options' ),
			Input::post_int( 'cafecore_quantity', 1, 99, 1 )
		);

		$this->redirect(
			$back,
			! empty( $result['ok'] ) ? array( 'cafecore_added' => (string) $result['count'] ) : array( 'cafecore_error' => urlencode( (string) $result['message'] ) )
		);
	}

	/**
	 * Updates or removes a line.
	 *
	 * @return void
	 */
	public function handle_update(): void {
		check_admin_referer( self::NONCE );

		$back = wp_get_referer();
		$back = is_string( $back ) && '' !== $back ? $back : home_url( '/' );

		// Same bucket as adding: both write to the session, so both are limited.
		$throttle = $this->throttle();

		if ( ! $throttle['ok'] ) {
			$this->redirect( $back, array( 'cafecore_error' => urlencode( (string) $throttle['message'] ) ) );

			return;
		}

		$signature = Input::post_key( 'cafecore_line' );

		if ( Input::post_bool( 'cafecore_remove' ) ) {
			$result = Cart::remove( $signature );
		} else {
			$result = Cart::update( $signature, Input::post_int( 'cafecore_quantity', 0, 99, 0 ) );
		}

		$this->redirect(
			$back,
			! empty( $result['ok'] ) ? array( 'cafecore_saved' => '1' ) : array( 'cafecore_error' => urlencode( (string) $result['message'] ) )
		);
	}

	/**
	 * Counts this request against the client's window.
	 *
	 * @return array{ok:bool,message:string}
	 */
	private function throttle(): array {
		$key = $this->throttle_key();

		if ( ! Throttle::allowed( $key, self::THROTTLE_LIMIT ) ) {
			return array(
				'ok'      => false,
				'message' => __( 'Too many changes at once. Please wait a moment and try again.', 'cafepresso' ),
			);
		}

		Throttle::hit( $key, self::THROTTLE_WINDOW );

		return array(
			'ok'      => true,
			'message' => '',
		);
	}

	/**
	 * Throttle bucket: a hash of the address and the shop session, never the raw
	 * values, so the transient table carries no personal data.
	 *
	 * @return string
	 */
	private function throttle_key(): string {
		return Throttle::key( 'cafecore_cart' );
	}

	/**
	 * @param string              $url    Base URL.
	 * @param array<string,string> $args  Query args.
	 * @return void
	 */
	private function redirect( string $url, array $args ): void {
		$target = add_query_arg( $args, $url );

		wp_safe_redirect( $target );

		if ( defined( 'CAFECORE_TESTS' ) && CAFECORE_TESTS ) {
			throw new \CafePresso\CafeCore\Core\RedirectSignal( $target );
		}

		exit;
	}
}
