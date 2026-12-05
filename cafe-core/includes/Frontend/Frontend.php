<?php
/**
 * Front-end module.
 *
 * @package CafePress\CafeCore
 */

declare(strict_types=1);

namespace CafePress\CafeCore\Frontend;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Public site behaviour: assets and (from Phase 3) shortcodes.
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
	}
}
