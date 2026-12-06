<?php
/**
 * Product duplication.
 *
 * Creating a new product from an existing one is a daily task in a cafe (three
 * sizes, two milk versions…). Done with a dedicated handler instead of a JS hack,
 * so meta, categories, options and the featured image are copied in one place.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\Products;

use CafePresso\CafeCore\Core\Capabilities;
use CafePresso\CafeCore\Helpers\Input;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles ?cafecore_duplicate={id} on post-new.php.
 */
final class ProductDuplicator {

	/**
	 * @return void
	 */
	public function register(): void {
		add_action( 'load-post-new.php', array( $this, 'maybe_duplicate' ) );
		add_action( 'admin_notices', array( $this, 'notice' ) );
	}

	/**
	 * @return void
	 */
	public function maybe_duplicate(): void {
		$source_id = Input::get_int( 'cafecore_duplicate', 0, PHP_INT_MAX, 0 );

		if ( 0 === $source_id ) {
			return;
		}

		if ( ! Capabilities::current_user_can( Capabilities::MANAGE_MENU ) ) {
			wp_die( esc_html__( 'You are not allowed to duplicate this product.', 'cafepresso' ), '', array( 'response' => 403 ) );
		}

		check_admin_referer( 'cafecore_duplicate_product_' . $source_id );

		$source = get_post( $source_id );

		if ( ! $source instanceof \WP_Post || ProductPostType::POST_TYPE !== $source->post_type ) {
			return;
		}

		$new_id = self::duplicate( $source );

		if ( 0 === $new_id ) {
			return;
		}

		/**
		 * Fires after a product was duplicated.
		 *
		 * @param int $new_id    New product id.
		 * @param int $source_id Source product id.
		 */
		do_action( 'cafecore/product/duplicated', $new_id, $source_id );

		wp_safe_redirect( admin_url( 'post.php?post=' . $new_id . '&action=edit&cafecore_duplicated=1' ) );
		exit;
	}

	/**
	 * Copies a product into a new draft and returns its id, or 0 on failure.
	 *
	 * @param \WP_Post $source Product to copy.
	 * @return int
	 */
	public static function duplicate( \WP_Post $source ): int {
		$source_id = (int) $source->ID;

		$new_id = wp_insert_post(
			array(
				'post_type'    => ProductPostType::POST_TYPE,
				'post_status'  => 'draft',
				'post_title'   => sprintf(
					/* translators: %s: original product title. */
					__( '%s (copy)', 'cafepresso' ),
					(string) $source->post_title
				),
				'post_content' => (string) $source->post_content,
				'post_excerpt' => (string) $source->post_excerpt,
				'menu_order'   => (int) $source->menu_order,
				'post_author'  => get_current_user_id(),
			),
			true
		);

		if ( is_wp_error( $new_id ) ) {
			return 0;
		}

		$new_id = (int) $new_id;

		// Copy every registered field, sanitized through ProductMeta::save(). The
		// link to the hidden shop product is not a field of the dish: two menu
		// items sharing one mirror made the next save of either one overwrite
		// the other's title and price in the shop, and made the copy "sold out"
		// whenever the original was. The copy is a draft, so its mirror is
		// created when it is first published.
		$fields = ProductMeta::all( $source_id );
		unset( $fields[ ProductMeta::WC_PRODUCT_ID ] );

		ProductMeta::save( $new_id, $fields );

		$thumbnail = (int) get_post_thumbnail_id( $source_id );
		if ( $thumbnail > 0 ) {
			set_post_thumbnail( $new_id, $thumbnail );
		}

		$terms = wp_get_object_terms( $source_id, array( 'cp_menu_category', 'cp_menu_tag' ), array( 'fields' => 'ids' ) );

		if ( ! is_wp_error( $terms ) && $terms ) {
			wp_set_object_terms( $new_id, array_map( 'intval', $terms ), array( 'cp_menu_category', 'cp_menu_tag' ) );
		}

		return $new_id;
	}

	/**
	 * Confirms the duplication.
	 *
	 * @return void
	 */
	public function notice(): void {
		if ( '1' !== Input::get_key( 'cafecore_duplicated' ) ) {
			return;
		}

		printf(
			'<div class="notice notice-success is-dismissible"><p>%s</p></div>',
			esc_html__( 'The product was duplicated as a draft. Check the price and the options, then publish it.', 'cafepresso' )
		);
	}
}
