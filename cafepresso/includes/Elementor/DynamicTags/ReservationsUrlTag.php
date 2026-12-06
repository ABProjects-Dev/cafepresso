<?php
/**
 * Booking page link dynamic tag.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\Elementor\DynamicTags;

use CafePresso\CafeCore\Helpers\Pages;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The booking page's permalink.
 */
final class ReservationsUrlTag extends UrlTag {

	/**
	 * @return string
	 */
	public function get_name() {
		return 'cafecore-reservations-url';
	}

	/**
	 * @return string
	 */
	public function get_title() {
		return __( 'CafePresso: booking page link', 'cafepresso' );
	}

	/**
	 * @return string
	 */
	protected function value(): string {
		return Pages::url( 'reservations' );
	}
}
