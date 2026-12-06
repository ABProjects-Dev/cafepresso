<?php
/**
 * Checkout screen.
 *
 * What a guest sees: the lines they chose, priced again on the server, then one
 * question — dine in, pickup or delivery — then their name and phone. Nothing else
 * is required, because every extra field is a guest who gives up.
 *
 * The screen degrades honestly: without WooCommerce the form explains that
 * ordering is not available and points back at the menu, so the page is never a
 * dead end.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\Frontend;

use CafePresso\CafeCore\Core\Requirements;
use CafePresso\CafeCore\Core\Settings;
use CafePresso\CafeCore\Helpers\Input;
use CafePresso\CafeCore\Helpers\Sanitizer;
use CafePresso\CafeCore\Helpers\View;
use CafePresso\CafeCore\Orders\Cart;
use CafePresso\CafeCore\Orders\CheckoutRequest;
use CafePresso\CafeCore\Orders\OrderSummary;
use CafePresso\CafeCore\Orders\ServiceType;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders `[cafecore_checkout]`.
 */
final class Checkout {

	const SHORTCODE = 'cafecore_checkout';

	/**
	 * @return void
	 */
	public function register(): void {
		add_shortcode( self::SHORTCODE, array( $this, 'render_shortcode' ) );

		// The checkout is a form: it needs the styles even on a page with no menu.
		add_filter( 'cafecore/frontend/assets/needed', array( $this, 'needs_assets' ) );

		// The checkout page belongs to the plugin, not the theme: a theme without
		// our template (or a page template left empty by an older install) must
		// still render the wide checkout wrapper rather than a blog column.
		add_filter( 'template_include', array( $this, 'template' ), 20 );
	}

	/**
	 * Uses the plugin's checkout template on the checkout page.
	 *
	 * @param string $template Theme's choice.
	 * @return string
	 */
	public function template( $template ): string {
		$template = (string) $template;

		$page_id = (int) get_option( 'cafecore_page_checkout', 0 );

		if ( $page_id <= 0 || ! function_exists( 'is_page' ) || ! is_page( $page_id ) ) {
			return $template;
		}

		$own = CAFECORE_DIR . 'templates/page-checkout.php';

		return is_readable( $own ) ? $own : $template;
	}

	/**
	 * @param array<string,mixed>|string $atts Shortcode attributes.
	 * @return string
	 */
	public function render_shortcode( $atts = array() ): string {
		return $this->render();
	}

	/**
	 * URL of the page that renders the checkout, or the shop's cart when the owner
	 * never created one (so the "Your order" button is never a dead link).
	 *
	 * @return string
	 */
	public static function page_url(): string {
		$url = \CafePresso\CafeCore\Helpers\Pages::url( 'checkout' );

		if ( '' !== $url ) {
			return $url;
		}

		return function_exists( 'wc_get_cart_url' ) ? (string) wc_get_cart_url() : '';
	}

	/**
	 * @param bool $needed Current decision.
	 * @return bool
	 */
	public function needs_assets( bool $needed ): bool {
		if ( $needed ) {
			return true;
		}

		$post = get_post();

		return $post instanceof \WP_Post && false !== strpos( (string) $post->post_content, '[' . self::SHORTCODE );
	}

	/**
	 * Checkout markup.
	 *
	 * @return string
	 */
	public function render(): string {
		return View::render( 'checkout.php', $this->template_data() );
	}

	/**
	 * The table field's starting value: the code of the table the guest scanned,
	 * when the code fits the field.
	 *
	 * @return string
	 */
	private function scanned_table(): string {
		$code = ScannedTable::code();

		// The field is 20 characters and the order stores exactly what the field
		// would hold; a longer code is left for the guest to type rather than
		// shown in full and stored cut off.
		return strlen( $code ) <= 20 ? $code : '';
	}

	/**
	 * Data for templates/checkout.php. Public so the page template can render the
	 * checkout without going through the shortcode.
	 *
	 * @return array<string,mixed>
	 */
	public function template_data(): array {
		// The controller for this markup; the page template renders it through
		// here as well as the shortcode.
		Assets::controller( Assets::ORDER_HANDLE );

		$checkout = Cart::checkout();
		$totals   = (array) $checkout['totals'];
		$lines    = (array) $checkout['lines'];
		$service  = (string) $totals['service'];

		$data = array(
			'lines'         => $lines,
			'rows'          => OrderSummary::rows( $lines ),
			'totals'        => $totals,
			'totals_rows'   => OrderSummary::totals_rows( $totals ),
			'service'       => $service,
			'services'      => ServiceType::choices(),
			'enabled'       => ServiceType::enabled(),
			'fields'        => CheckoutRequest::fields(),
			'ready'         => (bool) $checkout['ok'],
			'message'       => (string) $checkout['message'],
			'woocommerce'   => Requirements::has_woocommerce(),
			'currency'      => (string) ( isset( $lines[0]['currency'] ) ? $lines[0]['currency'] : '' ),
			'order_action'  => admin_url( 'admin-post.php' ),
			'payment_url'   => $this->payment_url(),
			'menu_url'      => $this->menu_url(),
			'nonce_action'  => \CafePresso\CafeCore\Orders\PlaceOrder::NONCE,
			'thank_you'     => (string) Settings::get( 'orders.thank_you_note', '' ),
			'error'         => Sanitizer::text( Input::get_string( 'cafecore_error' ) ),
			'table'         => $this->scanned_table(),
		);

		/**
		 * Filters the checkout template data.
		 *
		 * @param array $data Template data.
		 */
		return (array) apply_filters( 'cafecore/frontend/checkout/data', $data );
	}

	/**
	 * @return string
	 */
	private function payment_url(): string {
		if ( ! function_exists( 'wc_get_checkout_url' ) ) {
			return '';
		}

		return (string) wc_get_checkout_url();
	}

	/**
	 * The menu page, so an empty cart can send the guest somewhere useful.
	 *
	 * @return string
	 */
	private function menu_url(): string {
		$page_id = (int) Settings::get( 'menu.page_id', 0 );

		if ( $page_id > 0 && function_exists( 'get_permalink' ) ) {
			$url = get_permalink( $page_id );

			return is_string( $url ) ? $url : '';
		}

		return function_exists( 'home_url' ) ? home_url( '/' ) : '';
	}
}
