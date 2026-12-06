<?php
/**
 * Products module.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\Products;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Wires the product post type, meta, editor screens and duplication.
 */
final class ProductsModule {

	/**
	 * @return void
	 */
	public function register(): void {
		( new ProductPostType() )->register();
		( new OptionGroup() )->register();

		add_action( 'init', array( ProductMeta::class, 'register' ), 7 );

		( new ProductMetaBoxes() )->register();
		( new ProductDuplicator() )->register();

		add_filter( 'cafecore/capabilities/post_type_map', array( $this, 'capability_map' ) );
	}

	/**
	 * Ensures option groups are covered by the capability map even if a child
	 * plugin replaced the filter.
	 *
	 * @param array<string,string> $map Map.
	 * @return array<string,string>
	 */
	public function capability_map( array $map ): array {
		$map['cp_option_group'] = \CafePresso\CafeCore\Core\Capabilities::MANAGE_MENU;

		return $map;
	}
}
