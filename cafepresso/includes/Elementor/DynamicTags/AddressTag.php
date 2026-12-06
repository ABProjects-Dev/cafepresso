<?php
/**
 * Address dynamic tag.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\Elementor\DynamicTags;

use CafePresso\CafeCore\Elementor\Data;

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
		return __( 'CafePresso: address', 'cafepresso' );
	}

	/**
	 * @return string
	 */
	protected function value(): string {
		$business = Data::business();

		return (string) $business['address'];
	}
}
