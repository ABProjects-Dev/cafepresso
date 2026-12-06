<?php
/**
 * WhatsApp link dynamic tag.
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
		return __( 'CafePresso: WhatsApp link', 'cafepresso' );
	}

	/**
	 * @return string
	 */
	protected function value(): string {
		$business = Data::business();

		return (string) $business['whatsapp'];
	}
}
