<?php
/**
 * Phone dynamic tag.
 *
 * @package CafePress\CafeCore
 */

declare(strict_types=1);

namespace CafePress\CafeCore\Elementor\DynamicTags;

use CafePress\CafeCore\Elementor\Data;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The phone number as text, exactly as the owner typed it.
 */
final class PhoneTag extends BaseTag {

	/**
	 * @return string
	 */
	public function get_name() {
		return 'cafecore-phone';
	}

	/**
	 * @return string
	 */
	public function get_title() {
		return __( 'CafePress: phone', 'cafe-core' );
	}

	/**
	 * @return string
	 */
	protected function value(): string {
		$business = Data::business();

		return (string) $business['phone'];
	}
}
