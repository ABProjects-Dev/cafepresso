<?php
/**
 * Menu product post type.
 *
 * @package CafePress\CafeCore
 */

declare(strict_types=1);

namespace CafePress\CafeCore\Products;

use CafePress\CafeCore\Core\PostTypeCaps;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers cp_menu_item with the capabilities of the plugin, not WordPress' own.
 */
final class ProductPostType {

	const POST_TYPE = 'cp_menu_item';

	/**
	 * @return void
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'register_post_type' ), 4 );
		add_filter( 'enter_title_here', array( $this, 'title_placeholder' ), 10, 2 );
	}

	/**
	 * @return void
	 */
	public function register_post_type(): void {
		$labels = array(
			'name'                  => _x( 'Menu products', 'post type general name', 'cafe-core' ),
			'singular_name'         => _x( 'Menu product', 'post type singular name', 'cafe-core' ),
			'menu_name'             => __( 'Menu products', 'cafe-core' ),
			'add_new'               => __( 'Add product', 'cafe-core' ),
			'add_new_item'          => __( 'Add new product', 'cafe-core' ),
			'edit_item'             => __( 'Edit product', 'cafe-core' ),
			'new_item'              => __( 'New product', 'cafe-core' ),
			'view_item'             => __( 'View product', 'cafe-core' ),
			'view_items'            => __( 'View products', 'cafe-core' ),
			'search_items'          => __( 'Search products', 'cafe-core' ),
			'not_found'             => __( 'No products yet.', 'cafe-core' ),
			'not_found_in_trash'    => __( 'No products in the bin.', 'cafe-core' ),
			'all_items'             => __( 'All products', 'cafe-core' ),
			'archives'              => __( 'Product archives', 'cafe-core' ),
			'attributes'            => __( 'Product attributes', 'cafe-core' ),
			'insert_into_item'      => __( 'Insert into product', 'cafe-core' ),
			'uploaded_to_this_item' => __( 'Uploaded to this product', 'cafe-core' ),
			'featured_image'        => __( 'Main image', 'cafe-core' ),
			'set_featured_image'    => __( 'Set main image', 'cafe-core' ),
			'remove_featured_image' => __( 'Remove main image', 'cafe-core' ),
			'use_featured_image'    => __( 'Use as main image', 'cafe-core' ),
			'item_published'        => __( 'Product published.', 'cafe-core' ),
			'item_updated'          => __( 'Product updated.', 'cafe-core' ),
		);

		register_post_type(
			self::POST_TYPE,
			array(
				'labels'              => $labels,
				'description'         => __( 'Items sold in the cafe menu.', 'cafe-core' ),
				'public'              => true,
				'publicly_queryable'  => true,
				'show_ui'             => true,
				'show_in_menu'        => false, // The CafePress menu is the entry point.
				'show_in_nav_menus'   => false,
				'show_in_admin_bar'   => true,
				'show_in_rest'        => true,
				'rest_base'           => 'menu-items',
				'menu_icon'           => 'dashicons-coffee',
				'hierarchical'        => false,
				'has_archive'         => false,
				'exclude_from_search' => false,
				'capability_type'     => array( 'cp_menu_item', 'cp_menu_items' ),
				'map_meta_cap'        => true,
				'supports'            => array( 'title', 'editor', 'excerpt', 'thumbnail', 'page-attributes', 'revisions' ),
				'taxonomies'          => array( 'cp_menu_category', 'cp_menu_tag' ),
				'rewrite'             => array(
					'slug'       => (string) apply_filters( 'cafecore/menu/item_slug', 'menu-item' ),
					'with_front' => false,
					'feeds'      => false,
					'pages'      => false,
				),
				'query_var'           => true,
				'delete_with_user'    => false,
			)
		);
	}

	/**
	 * Friendlier placeholder in the title field.
	 *
	 * @param string       $text Existing placeholder.
	 * @param \WP_Post|null $post Current post.
	 * @return string
	 */
	public function title_placeholder( string $text, $post ): string {
		if ( $post instanceof \WP_Post && self::POST_TYPE === $post->post_type ) {
			return __( 'Product name (e.g. Cardamom latte)', 'cafe-core' );
		}

		return $text;
	}
}
