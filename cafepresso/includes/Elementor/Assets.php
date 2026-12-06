<?php
/**
 * Elementor asset handles.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\Elementor;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handle names, in one place so a widget file, the registrar and the tests agree.
 */
final class Assets {

	/** Public stylesheet (also used by the shortcodes). */
	const STYLE_HANDLE = 'cafecore-elementor';

	/** Widget behaviour: the menu card's dialog and the gallery lightbox. */
	const SCRIPT_HANDLE = 'cafecore-elementor';
}
