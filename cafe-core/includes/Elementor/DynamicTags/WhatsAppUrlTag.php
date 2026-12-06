<?php
/**
 * WhatsApp link dynamic tag.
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
 * A wa.me link, only when a number is configured — never a half-built one.
 */
final class WhatsAppUrlTag extends UrlTag {

	/**
	 * @return string
	 */
	public function get_name() {
		return 'cafecore-whatsapp-url';
	}

	/**
	 * @return string
	 */
	public function get_title() {
		return __( 'CafePress: WhatsApp link', 'cafe-core' );
	}

	/**
	 * @return string
	 */
	protected function value(): string {
		$business = Data::business();

		return (string) $business['whatsapp'];
	}
}
