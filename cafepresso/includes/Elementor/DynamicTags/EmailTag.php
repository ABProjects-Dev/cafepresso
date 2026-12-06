<?php
/**
 * Email dynamic tag.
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
 * The email address as text. The `mailto:` form is a separate tag, because a tag
 * cannot know which control is asking for it: Elementor hands a tag a value, not the
 * field it will be printed in. Guessing produced `mailto:mailto:…` links.
 */
final class EmailTag extends BaseTag {

	/**
	 * @return string
	 */
	public function get_name() {
		return 'cafecore-email';
	}

	/**
	 * @return string
	 */
	public function get_title() {
		return __( 'CafePresso: email', 'cafepresso' );
	}

	/**
	 * @return string
	 */
	protected function value(): string {
		$business = Data::business();

		return trim( (string) $business['email'] );
	}
}
