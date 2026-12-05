<?php
/**
 * Map link dynamic tag.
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
		return __( 'CafePress: map link', 'cafe-core' );
	}

	/**
	 * @return string
	 */
	protected function value(): string {
		return Data::map_link();
	}
}
