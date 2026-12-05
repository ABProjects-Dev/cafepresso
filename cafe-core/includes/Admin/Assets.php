<?php
/**
 * Admin assets.
 *
 * @package CafePress\CafeCore
 */

declare(strict_types=1);

namespace CafePress\CafeCore\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Loads CSS/JS only on CafePress screens.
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
		if ( false === strpos( $hook, 'cafecore' ) ) {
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

		wp_localize_script(
			self::HANDLE,
			'cafecoreAdmin',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'cafecore_admin' ),
				'i18n'    => array(
					'chooseImage' => __( 'Choose image', 'cafe-core' ),
					'useImage'    => __( 'Use this image', 'cafe-core' ),
					'removeImage' => __( 'Remove', 'cafe-core' ),
					'copied'      => __( 'Copied', 'cafe-core' ),
					'saving'      => __( 'Saving…', 'cafe-core' ),
					'saved'       => __( 'Saved', 'cafe-core' ),
					'error'       => __( 'Something went wrong. Please try again.', 'cafe-core' ),
				),
			)
		);
	}
}
