<?php
/**
 * Free-form menu tags (vegan, sugar-free, seasonal…).
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\Menu;

use CafePresso\CafeCore\Core\PostTypeCaps;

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
					'name'          => _x( 'Menu tags', 'taxonomy general name', 'cafepresso' ),
					'singular_name' => _x( 'Menu tag', 'taxonomy singular name', 'cafepresso' ),
					'search_items'  => __( 'Search tags', 'cafepresso' ),
					'all_items'     => __( 'All tags', 'cafepresso' ),
					'edit_item'     => __( 'Edit tag', 'cafepresso' ),
					'update_item'   => __( 'Update tag', 'cafepresso' ),
					'add_new_item'  => __( 'Add new tag', 'cafepresso' ),
					'new_item_name' => __( 'New tag name', 'cafepresso' ),
					'menu_name'     => __( 'Tags', 'cafepresso' ),
					'not_found'     => __( 'No tags yet.', 'cafepresso' ),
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
