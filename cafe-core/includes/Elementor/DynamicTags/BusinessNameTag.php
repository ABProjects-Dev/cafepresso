<?php
/**
 * Business name dynamic tag.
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
 * The cafe's name, so a header built in Elementor says it once.
 */
final class BusinessNameTag extends BaseTag {

	/**
	 * @return string
	 */
	public function get_name() {
		return 'cafecore-business-name';
	}

	/**
	 * @return string
	 */
	public function get_title() {
		return __( 'CafePress: business name', 'cafe-core' );
	}

	/**
	 * @return string
	 */
	protected function value(): string {
		$business = Data::business();

		return (string) $business['name'];
	}
}
