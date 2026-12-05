<?php
/**
 * Free-form menu tags (vegan, sugar-free, seasonal…).
 *
 * @package CafePress\CafeCore
 */

declare(strict_types=1);

namespace CafePress\CafeCore\Menu;

use CafePress\CafeCore\Core\PostTypeCaps;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers cp_menu_tag.
 */
final class MenuTagTaxonomy {

	const TAXONOMY = 'cp_menu_tag';

	/**
	 * @return void
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'register_taxonomy' ), 5 );
	}

	/**
	 * @return void
	 */
	public function register_taxonomy(): void {
		register_taxonomy(
			self::TAXONOMY,
			array( 'cp_menu_item' ),
			array(
				'labels'            => array(
					'name'          => _x( 'Menu tags', 'taxonomy general name', 'cafe-core' ),
					'singular_name' => _x( 'Menu tag', 'taxonomy singular name', 'cafe-core' ),
					'search_items'  => __( 'Search tags', 'cafe-core' ),
					'all_items'     => __( 'All tags', 'cafe-core' ),
					'edit_item'     => __( 'Edit tag', 'cafe-core' ),
					'update_item'   => __( 'Update tag', 'cafe-core' ),
					'add_new_item'  => __( 'Add new tag', 'cafe-core' ),
					'new_item_name' => __( 'New tag name', 'cafe-core' ),
					'menu_name'     => __( 'Tags', 'cafe-core' ),
					'not_found'     => __( 'No tags yet.', 'cafe-core' ),
				),
				'public'            => true,
				'hierarchical'      => false,
				'show_ui'           => true,
				'show_in_menu'      => false,
				'show_in_rest'      => true,
				'show_admin_column' => false,
				'query_var'         => true,
				'rewrite'           => array(
					'slug'       => (string) apply_filters( 'cafecore/menu/tag_slug', 'menu-tag' ),
					'with_front' => false,
				),
				'capabilities'      => PostTypeCaps::term_capabilities(),
			)
		);
	}
}
