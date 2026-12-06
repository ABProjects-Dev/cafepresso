<?php
/**
 * Admin assets.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Loads CSS/JS only on CafePresso screens.
 */
final class Assets {

	const HANDLE = 'cafecore-admin';

	/**
	 * Enqueues on admin screens that belong to the plugin.
	 *
	 * @param string $hook Current admin page hook.
	 * @return void
	 */
	public function enqueue( string $hook ): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$is_cafecore_page = false !== strpos( $hook, 'cafecore' );
		$is_product_screen = $screen && in_array(
			$screen->id,
			array( 'cp_menu_item', 'edit-cp_menu_item', 'cp_menu_category', 'edit-cp_menu_category' ),
			true
		);

		// Product/taxonomy screens are native WordPress pages, so the hook check
		// has to look at the screen id as well.
		if ( ! $is_cafecore_page && ! $is_product_screen ) {
			return;
		}

		wp_enqueue_style(
			self::HANDLE,
			CAFECORE_URL . 'assets/css/admin.css',
			array(),
			CAFECORE_VERSION
		);

		wp_enqueue_media();

		wp_enqueue_script(
			self::HANDLE,
			CAFECORE_URL . 'assets/js/admin.js',
			array( 'media-editor' ),
			CAFECORE_VERSION,
			true
		);

		if ( $is_product_screen ) {
			wp_enqueue_script(
				'cafecore-product-editor',
				CAFECORE_URL . 'assets/js/product-editor.js',
				array( self::HANDLE ),
				CAFECORE_VERSION,
				true
			);
		}

		wp_localize_script(
			self::HANDLE,
			'cafecoreAdmin',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'cafecore_admin' ),
				'i18n'    => array(
					'chooseImage' => __( 'Choose image', 'cafepresso' ),
					'useImage'    => __( 'Use this image', 'cafepresso' ),
					'removeImage' => __( 'Remove', 'cafepresso' ),
					'copied'      => __( 'Copied', 'cafepresso' ),
					'saving'      => __( 'Saving…', 'cafepresso' ),
					'saved'       => __( 'Saved', 'cafepresso' ),
					'error'       => __( 'Something went wrong. Please try again.', 'cafepresso' ),
					'remove'      => __( 'Remove', 'cafepresso' ),
					'tooManyGroups' => __( 'A product can have at most 12 option groups.', 'cafepresso' ),
					'addImages'   => __( 'Add images', 'cafepresso' ),
					'useImages'   => __( 'Add to gallery', 'cafepresso' ),
					'removeImage' => __( 'Remove image', 'cafepresso' ),
				),
			)
		);
	}
}
