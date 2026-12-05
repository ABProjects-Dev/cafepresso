<?php
/**
 * Booking page link dynamic tag.
 *
 * @package CafePress\CafeCore
 */

declare(strict_types=1);

namespace CafePress\CafeCore\Elementor\DynamicTags;

use CafePress\CafeCore\Helpers\Pages;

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
		return __( 'CafePress: booking page link', 'cafe-core' );
	}

	/**
	 * @return string
	 */
	protected function value(): string {
		return Pages::url( 'reservations' );
	}
}
