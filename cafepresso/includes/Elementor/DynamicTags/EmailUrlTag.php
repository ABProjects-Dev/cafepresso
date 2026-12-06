<?php
/**
 * Email link dynamic tag.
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
		return __( 'CafePresso: email link', 'cafepresso' );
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
