<?php
/**
 * `?cafecore_qr={token}` → 302 to the current target.
 *
 * Runs on `template_redirect`, before any theme output, so no page is rendered
 * for a scan. An unknown token is a 404 rather than a redirect to the home page:
 * a silently redirected dead QR hides a broken print run from the owner.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\QR;

use CafePresso\CafeCore\Helpers\Input;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles the stable printed URL.
 */
final class Redirect {

	/**
	 * Status code of a scan. 302, not 301: the owner must be able to repoint a
	 * code without fighting a browser-cached permanent redirect.
	 */
	const STATUS = 302;

	/**
	 * @return void
	 */
	public function register(): void {
		add_action( 'template_redirect', array( $this, 'maybe_redirect' ), 1 );
	}

	/**
	 * Redirects when the query argument is present.
	 *
	 * @return void
	 */
	public function maybe_redirect(): void {
		$token = Input::get_key( QrCode::QUERY_VAR );

		if ( '' === $token ) {
			return;
		}

		$resolved = QrCode::resolve_row( $token );

		if ( null === $resolved ) {
			$this->not_found();

			return;
		}

		$target = $resolved['url'];

		// A code that resolves is a scan, whatever it points at. This is the
		// number the QR screen shows the owner; the download counter beside it
		// only says how often they fetched the image.
		QrCode::count_scan( (int) $resolved['row']['id'] );

		/**
		 * Fires before the browser is sent to the scanned target.
		 *
		 * @param string $target Destination URL.
		 * @param string $token  Scanned token.
		 */
		do_action( 'cafecore/qr/scanned', $target, $token );

		wp_safe_redirect( $target, self::STATUS );

		if ( defined( 'CAFECORE_TESTS' ) && CAFECORE_TESTS ) {
			throw new \CafePresso\CafeCore\Core\RedirectSignal( $target );
		}

		exit;
	}

	/**
	 * Honest 404 for an unknown or retired token.
	 *
	 * @return void
	 */
	private function not_found(): void {
		global $wp_query;

		if ( isset( $wp_query ) && is_object( $wp_query ) && method_exists( $wp_query, 'set_404' ) ) {
			$wp_query->set_404();
		}

		if ( function_exists( 'status_header' ) ) {
			status_header( 404 );
		}

		if ( function_exists( 'nocache_headers' ) ) {
			nocache_headers();
		}

		/**
		 * Fires when a printed code points at nothing.
		 *
		 * @param string $token Scanned token.
		 */
		do_action( 'cafecore/qr/unknown', Input::get_key( QrCode::QUERY_VAR ) );

		if ( defined( 'CAFECORE_TESTS' ) && CAFECORE_TESTS ) {
			throw new \CafePresso\CafeCore\Core\RedirectSignal( '' );
		}
	}
}
