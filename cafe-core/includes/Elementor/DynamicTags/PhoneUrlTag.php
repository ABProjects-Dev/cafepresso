<?php
/**
 * Phone link dynamic tag.
 *
 * @package CafePress\CafeCore
 */

declare(strict_types=1);

namespace CafePress\CafeCore\Elementor\DynamicTags;

use CafePress\CafeCore\Elementor\Data;
use CafePress\CafeCore\Helpers\Sanitizer;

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
		return __( 'CafePress: phone link', 'cafe-core' );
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
