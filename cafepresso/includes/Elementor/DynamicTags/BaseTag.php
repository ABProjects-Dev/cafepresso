<?php
/**
 * What every CafePresso dynamic tag shares.
 *
 * Same trick as `BaseWidget`: the class is declared inside a `class_exists` guard so
 * this file is harmless on a site without Elementor, and every tag extends this local
 * class rather than `\Elementor\Core\DynamicTags\Tag` directly.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\Elementor\DynamicTags;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( class_exists( '\Elementor\Core\DynamicTags\Tag' ) ) {
	/**
	 * Common base for the CafePresso dynamic tags.
	 */
	abstract class BaseTag extends \Elementor\Core\DynamicTags\Tag {

		/** Group the tags appear in, in the dynamic-tag picker. */
		const GROUP = 'cafecore';

		/**
		 * @return string[]
		 */
		public function get_group() {
			return array( self::GROUP );
		}

		/**
		 * @return string[]
		 */
		public function get_categories() {
			return array( \Elementor\Modules\DynamicTags\Module::TEXT_CATEGORY );
		}

		/**
		 * Elementor asks for the panel shape of a tag; the defaults are enough here.
		 *
		 * @return void
		 */
		protected function register_controls() { // phpcs:ignore PSR1.Methods.CamelCapsMethodName.NotCamelCaps -- Elementor's API name.
		}

		/**
		 * Prints the value. Every subclass escapes what it prints itself: the value
		 * goes into the page as-is, so a `text` tag must never emit markup.
		 *
		 * @return void
		 */
		protected function render() {
			echo esc_html( $this->value() );
		}

		/**
		 * The plain value, for reuse by the URL tags.
		 *
		 * @return string
		 */
		abstract protected function value(): string;
	}
} else {
	/**
	 * Inert stand-in, only used outside Elementor.
	 */
	abstract class BaseTag {

		/** Group the tags appear in. */
		const GROUP = 'cafecore';

		/**
		 * @return string[]
		 */
		public function get_group() {
			return array( self::GROUP );
		}

		/**
		 * @return string[]
		 */
		public function get_categories() {
			return array( 'text' );
		}
	}
}
