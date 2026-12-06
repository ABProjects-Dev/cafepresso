<?php
/**
 * Menu product post type.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\Products;

use CafePresso\CafeCore\Core\PostTypeCaps;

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
			'name'                  => _x( 'Menu products', 'post type general name', 'cafepresso' ),
			'singular_name'         => _x( 'Menu product', 'post type singular name', 'cafepresso' ),
			'menu_name'             => __( 'Menu products', 'cafepresso' ),
			'add_new'               => __( 'Add product', 'cafepresso' ),
			'add_new_item'          => __( 'Add new product', 'cafepresso' ),
			'edit_item'             => __( 'Edit product', 'cafepresso' ),
			'new_item'              => __( 'New product', 'cafepresso' ),
			'view_item'             => __( 'View product', 'cafepresso' ),
			'view_items'            => __( 'View products', 'cafepresso' ),
			'search_items'          => __( 'Search products', 'cafepresso' ),
			'not_found'             => __( 'No products yet.', 'cafepresso' ),
			'not_found_in_trash'    => __( 'No products in the bin.', 'cafepresso' ),
			'all_items'             => __( 'All products', 'cafepresso' ),
			'archives'              => __( 'Product archives', 'cafepresso' ),
			'attributes'            => __( 'Product attributes', 'cafepresso' ),
			'insert_into_item'      => __( 'Insert into product', 'cafepresso' ),
			'uploaded_to_this_item' => __( 'Uploaded to this product', 'cafepresso' ),
			'featured_image'        => __( 'Main image', 'cafepresso' ),
			'set_featured_image'    => __( 'Set main image', 'cafepresso' ),
			'remove_featured_image' => __( 'Remove main image', 'cafepresso' ),
			'use_featured_image'    => __( 'Use as main image', 'cafepresso' ),
			'item_published'        => __( 'Product published.', 'cafepresso' ),
			'item_updated'          => __( 'Product updated.', 'cafepresso' ),
		);

		register_post_type(
			self::POST_TYPE,
			array(
				'labels'              => $labels,
				'description'         => __( 'Items sold in the cafe menu.', 'cafepresso' ),
				'public'              => true,
				'publicly_queryable'  => true,
				'show_ui'             => true,
				'show_in_menu'        => false, // The CafePresso menu is the entry point.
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
			return __( 'Product name (e.g. Cardamom latte)', 'cafepresso' );
		}

		return $text;
	}
}
