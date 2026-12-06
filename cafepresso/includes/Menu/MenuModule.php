<?php
/**
 * Menu module: categories and tags.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\Menu;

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
