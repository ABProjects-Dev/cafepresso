<?php
/**
 * Menu page link dynamic tag.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\Elementor\DynamicTags;

use CafePresso\CafeCore\Helpers\Pages;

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
		return __( 'CafePresso: menu page link', 'cafepresso' );
	}

	/**
	 * @return string
	 */
	protected function value(): string {
		return Pages::url( 'menu' );
	}
}
