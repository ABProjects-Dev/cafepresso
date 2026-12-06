<?php
/**
 * Map link dynamic tag.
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
 * The "open in maps" link: coordinates if the owner set them, a search otherwise.
 */
final class MapUrlTag extends UrlTag {

	/**
	 * @return string
	 */
	public function get_name() {
		return 'cafecore-map-url';
	}

	/**
	 * @return string
	 */
	public function get_title() {
		return __( 'CafePresso: map link', 'cafepresso' );
	}

	/**
	 * @return string
	 */
	protected function value(): string {
		return Data::map_link();
	}
}
