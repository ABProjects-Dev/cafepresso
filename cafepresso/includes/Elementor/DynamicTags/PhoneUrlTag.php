<?php
/**
 * Phone link dynamic tag.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\Elementor\DynamicTags;

use CafePresso\CafeCore\Elementor\Data;
use CafePresso\CafeCore\Helpers\Sanitizer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * `tel:` with the formatting stripped and a leading `+` kept, which is the only form
 * every phone dials.
 */
final class PhoneUrlTag extends UrlTag {

	/**
	 * @return string
	 */
	public function get_name() {
		return 'cafecore-phone-url';
	}

	/**
	 * @return string
	 */
	public function get_title() {
		return __( 'CafePresso: phone link', 'cafepresso' );
	}

	/**
	 * @return string
	 */
	protected function value(): string {
		$business = Data::business();
		$digits   = Sanitizer::phone( (string) $business['phone'] );

		return '' === $digits ? '' : 'tel:' . $digits;
	}
}
