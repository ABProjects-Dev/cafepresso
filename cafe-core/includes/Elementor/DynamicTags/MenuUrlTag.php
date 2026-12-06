<?php
/**
 * Menu page link dynamic tag.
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
 * The menu page's permalink, so a nav link keeps working after the owner changes the
 * page slug.
 */
final class MenuUrlTag extends UrlTag {

	/**
	 * @return string
	 */
	public function get_name() {
		return 'cafecore-menu-url';
	}

	/**
	 * @return string
	 */
	public function get_title() {
		return __( 'CafePress: menu page link', 'cafe-core' );
	}

	/**
	 * @return string
	 */
	protected function value(): string {
		return Pages::url( 'menu' );
	}
}
