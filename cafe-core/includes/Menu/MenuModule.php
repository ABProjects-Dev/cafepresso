<?php
/**
 * Menu module: categories and tags.
 *
 * @package CafePress\CafeCore
 */

declare(strict_types=1);

namespace CafePress\CafeCore\Menu;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Wires the taxonomy layer.
 */
final class MenuModule {

	/**
	 * @return void
	 */
	public function register(): void {
		( new CategoryTaxonomy() )->register();
		( new MenuTagTaxonomy() )->register();
	}
}
