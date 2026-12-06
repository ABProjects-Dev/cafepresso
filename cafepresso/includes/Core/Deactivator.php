<?php
/**
 * Plugin deactivation.
 *
 * Deactivation is NOT uninstall: capabilities, settings and every piece of data
 * stay exactly where they are. Only volatile bookkeeping is cleared.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Clears scheduled work and caches.
 */
final class Deactivator {

	/**
	 * @return void
	 */
	public static function deactivate(): void {
		foreach ( Cron::events() as $hook ) {
			$timestamp = wp_next_scheduled( $hook );
			while ( false !== $timestamp ) {
				wp_unschedule_event( $timestamp, $hook );
				$timestamp = wp_next_scheduled( $hook );
			}
		}

		delete_transient( 'cafecore_activation_redirect' );
		flush_rewrite_rules();

		/**
		 * Fires after deactivation finished.
		 */
		do_action( 'cafecore/deactivated' );
	}
}
