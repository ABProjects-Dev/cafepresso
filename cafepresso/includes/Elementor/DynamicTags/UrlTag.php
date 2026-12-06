<?php
/**
 * Base for the dynamic tags that resolve to a link.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\Elementor\DynamicTags;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( class_exists( '\Elementor\Modules\DynamicTags\Module' ) ) {
	/**
	 * A tag Elementor offers wherever a URL is expected.
	 */
	abstract class UrlTag extends BaseTag {

		/**
		 * @return string[]
		 */
		public function get_categories() {
			return array( \Elementor\Modules\DynamicTags\Module::URL_CATEGORY );
		}

		/**
		 * @return void
		 */
		protected function render() {
			echo esc_url( $this->value() );
		}
	}
} else {
	/**
	 * Inert stand-in, only used outside Elementor.
	 */
	abstract class UrlTag extends BaseTag {

		/**
		 * @return string[]
		 */
		public function get_categories() {
			return array( 'url' );
		}
	}
}
