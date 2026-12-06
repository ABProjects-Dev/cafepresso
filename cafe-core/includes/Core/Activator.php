<?php
/**
 * Plugin activation.
 *
 * @package CafePress\CafeCore
 */

declare(strict_types=1);

namespace CafePress\CafeCore\Core;

use CafePress\CafeCore\Helpers\Pages;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Runs once when the plugin is activated from the Plugins screen.
 */
final class Activator {

	/**
	 * @return void
	 */
	public static function activate(): void {
		if ( ! Requirements::is_satisfied() ) {
			deactivate_plugins( CAFECORE_BASENAME );
			wp_die(
				esc_html( implode( ' ', Requirements::problems() ) ),
				esc_html__( 'Cafe Core cannot be activated', 'cafe-core' ),
				array( 'back_link' => true )
			);
		}

		Migrator::migrate();
		Capabilities::install();
		Settings::install_defaults();
		Pages::install();

		add_option( 'cafecore_flush_rewrite', '1', '', false );
		delete_option( 'cafecore_db_error' );

		/**
		 * Fires after activation finished, for modules that need to seed data.
		 *
		 * @param string $version Plugin version.
		 */
		do_action( 'cafecore/activated', CAFECORE_VERSION );

		if ( ! get_option( 'cafecore_wizard_completed' ) ) {
			set_transient( 'cafecore_activation_redirect', 1, 60 );
		}
	}
}
