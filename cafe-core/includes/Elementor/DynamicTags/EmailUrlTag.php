<?php
/**
 * Email link dynamic tag.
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
 * The email address as a `mailto:` link, for a button's URL field.
 */
final class EmailUrlTag extends UrlTag {

	/**
	 * @return string
	 */
	public function get_name() {
		return 'cafecore-email-url';
	}

	/**
	 * @return string
	 */
	public function get_title() {
		return __( 'CafePress: email link', 'cafe-core' );
	}

	/**
	 * @return string
	 */
	protected function value(): string {
		$business = Data::business();
		$email    = trim( (string) $business['email'] );

		return '' === $email ? '' : 'mailto:' . $email;
	}
}
