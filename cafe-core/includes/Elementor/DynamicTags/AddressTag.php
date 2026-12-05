<?php
/**
 * Address dynamic tag.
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
 * The address, one line, as the owner typed it.
 */
final class AddressTag extends BaseTag {

	/**
	 * @return string
	 */
	public function get_name() {
		return 'cafecore-address';
	}

	/**
	 * @return string
	 */
	public function get_title() {
		return __( 'CafePress: address', 'cafe-core' );
	}

	/**
	 * @return string
	 */
	protected function value(): string {
		$business = Data::business();

		return (string) $business['address'];
	}
}
