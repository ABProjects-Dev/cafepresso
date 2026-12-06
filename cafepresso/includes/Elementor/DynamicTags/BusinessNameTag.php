<?php
/**
 * Business name dynamic tag.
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
		return __( 'CafePresso: business name', 'cafepresso' );
	}

	/**
	 * @return string
	 */
	protected function value(): string {
		$business = Data::business();

		return (string) $business['name'];
	}
}
