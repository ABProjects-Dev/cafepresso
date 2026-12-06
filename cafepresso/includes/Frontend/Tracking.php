<?php
/**
 * Order tracking page.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\Frontend;

use CafePresso\CafeCore\Core\Requirements;
use CafePresso\CafeCore\Core\Settings;
use CafePresso\CafeCore\Helpers\Input;
use CafePresso\CafeCore\Helpers\Numbers;
use CafePresso\CafeCore\Helpers\Sanitizer;
use CafePresso\CafeCore\Helpers\View;
use CafePresso\CafeCore\Orders\OrderList;
use CafePresso\CafeCore\Orders\OrderStatus;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders `[cafecore_order_tracking]`.
 *
 * The guest types the order number from their receipt and the phone they used.
 * Both must match: an order id alone is guessable, and "here is a stranger's
 * address" is not a bug that gets forgiven. Nothing is stored between visits and
 * the query never goes into the page cache differently for a wrong guess, so the
 * page cannot be used to enumerate orders.
 */
final class Tracking {

	const SHORTCODE = 'cafecore_order_tracking';

	/** Query args the form submits. */
	const ARG_ORDER = 'cafecore_order';
	const ARG_PHONE = 'cafecore_phone';

	/**
	 * @return void
	 */
	public function register(): void {
		add_shortcode( self::SHORTCODE, array( $this, 'render_shortcode' ) );

		add_filter( 'cafecore/frontend/assets/needed', array( $this, 'needs_assets' ) );
	}

	/**
	 * @param array<string,mixed>|string $atts Attributes.
	 * @return string
	 */
	public function render_shortcode( $atts = array() ): string {
		$atts = shortcode_atts(
			array( 'heading' => '' ),
			is_array( $atts ) ? $atts : array(),
			self::SHORTCODE
		);

		$order  = $this->requested( self::ARG_ORDER );
		$phone  = $this->requested( self::ARG_PHONE );
		$result = null;
		$error  = '';

		if ( '' !== $order || '' !== $phone ) {
			$result = $this->lookup( $order, $phone );

			if ( null === $result['order'] ) {
				$error = $result['error'];
			}
		}

		return $this->render(
			array(
				'heading' => (string) $atts['heading'],
				'action'  => get_permalink(),
				'order'   => $order,
				'phone'   => $phone,
				'found'   => $result['order'] ?? null,
				'error'   => $error,
				'steps'   => $this->steps( $result['order']['status_slug'] ?? '' ),
				'shop'    => Requirements::has_woocommerce(),
			)
		);
	}

	/**
	 * @param array<string,mixed> $data Template data.
	 * @return string
	 */
	public function render( array $data ): string {
		return View::render( 'tracking.php', $data );
	}

	/**
	 * The progress timeline for a status.
	 *
	 * Cancelled is not a step on the line: it branches off, so the template shows
	 * it as its own state rather than pretending the coffee is still coming.
	 *
	 * @param string $slug Short status slug.
	 * @return array<int,array{slug:string,label:string,state:string}>
	 */
	public function steps( string $slug ): array {
		$journey = array( 'received', 'preparing', 'ready', 'completed' );
		$defs    = OrderStatus::definitions();
		$current = OrderStatus::normalize( $slug );
		$out     = array();
		$reached = array_search( $current, $journey, true );
		$done_all = 'completed' === $current;

		foreach ( $journey as $position => $step ) {
			$state = 'upcoming';

			if ( $done_all || ( false !== $reached && $position < $reached ) ) {
				$state = 'done';
			} elseif ( $current === $step ) {
				$state = 'current';
			}

			$out[] = array(
				'slug'  => $step,
				'label' => (string) ( $defs[ $step ]['label'] ?? $step ),
				'state' => $state,
			);
		}

		return $out;
	}

	/**
	 * Finds an order the caller is allowed to see.
	 *
	 * @param string $order_number Typed order number.
	 * @param string $phone        Typed phone number.
	 * @return array{order:array<string,mixed>|null,error:string}
	 */
	public function lookup( string $order_number, string $phone ): array {
		$empty = array(
			'order' => null,
			'error' => '',
		);

		// Persian and Arabic-Indic digits are typed all the time; the id is Latin.
		$order_id = (int) preg_replace( '/[^0-9]/', '', Numbers::to_latin_digits( $order_number ) );
		$wanted   = Sanitizer::phone( $phone );

		// A half-filled form is the guest's mistake, not a missing shop: say so
		// before checking whether ordering exists at all.
		if ( $order_id <= 0 || '' === $wanted ) {
			return array( 'order' => null, 'error' => 'fields' );
		}

		if ( ! Requirements::has_woocommerce() ) {
			return array( 'order' => null, 'error' => 'unavailable' );
		}

		$order = function_exists( 'wc_get_order' ) ? wc_get_order( $order_id ) : null;
		$data  = OrderList::normalize( $order );

		if ( null === $data ) {
			return array( 'order' => null, 'error' => 'notfound' );
		}

		// Compare normalised digits: the guest may have typed 0912… where the order
		// stored +98912…, and that is the same person.
		if ( '' === $wanted || Sanitizer::phone( (string) $data['phone'] ) !== $wanted ) {
			return array( 'order' => null, 'error' => 'notfound' );
		}

		return array( 'order' => $data, 'error' => '' );
	}

	/**
	 * Reads a query arg without trusting it.
	 *
	 * @param string $key Arg name.
	 * @return string
	 */
	private function requested( string $key ): string {
		// Read-only: these args only filter a public lookup, they change no state.
		return Input::get_string( $key );
	}

	/**
	 * @param bool $needed Current answer.
	 * @return bool
	 */
	public function needs_assets( bool $needed ): bool {
		if ( $needed || ! is_singular() ) {
			return $needed;
		}

		$post = get_post();

		return $post instanceof \WP_Post && has_shortcode( (string) $post->post_content, self::SHORTCODE );
	}
}
