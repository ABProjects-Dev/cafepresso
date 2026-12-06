<?php
/**
 * Tagline dynamic tag.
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
 * The one-line description from Business info.
 */
final class TaglineTag extends BaseTag {

	/**
	 * @return string
	 */
	public function get_name() {
		return 'cafecore-tagline';
	}

	/**
	 * @return string
	 */
	public function get_title() {
		return __( 'CafePresso: tagline', 'cafepresso' );
	}

	/**
	 * @return string
	 */
	protected function value(): string {
		$business = Data::business();

		return (string) $business['tagline'];
	}
}
