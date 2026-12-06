<?php
/**
 * Front-end module.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\Frontend;

use CafePresso\CafeCore\QR\Redirect;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Public site behaviour: assets, shortcodes and the printed-QR redirect.
 *
 * Shortcodes are registered here rather than in the theme so the content keeps
 * working if the visitor's theme is switched to a default one.
 */
final class Frontend {

	/**
	 * @return void
	 */
	public function register(): void {
		( new Assets() )->register();
		( new Menu() )->register();
		( new Checkout() )->register();
		( new Gallery() )->register();
		( new Contact() )->register();
		( new Tracking() )->register();
		( new Redirect() )->register();
	}
}
