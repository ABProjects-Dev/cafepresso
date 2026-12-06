<?php
/**
 * Phone dynamic tag.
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
		return __( 'CafePresso: phone', 'cafepresso' );
	}

	/**
	 * @return string
	 */
	protected function value(): string {
		$business = Data::business();

		return (string) $business['phone'];
	}
}
