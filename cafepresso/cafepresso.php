<?php
/**
 * Plugin Name:       CafePresso
 * Plugin URI:        https://cafepresso.example/
 * Description:       Independent cafe management: digital menu, QR codes, reservations, ordering, notifications and Elementor widgets.
 * Version:           2.0.1
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * Author:            CafePresso
 * Author URI:        https://cafepresso.example/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       cafepresso
 * Domain Path:       /languages
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'CAFECORE_VERSION', '2.0.1' );
define( 'CAFECORE_FILE', __FILE__ );
define( 'CAFECORE_DIR', plugin_dir_path( __FILE__ ) );
define( 'CAFECORE_URL', plugin_dir_url( __FILE__ ) );
define( 'CAFECORE_BASENAME', plugin_basename( __FILE__ ) );
define( 'CAFECORE_MIN_PHP', '7.4' );
define( 'CAFECORE_MIN_WP', '6.0' );
define( 'CAFECORE_OPTION', 'cafecore_settings' );

/*
 * Hard requirement: the plugin cannot run on an older interpreter. Show a notice
 * instead of throwing a parse/fatal error, and never touch the database.
 */
if ( version_compare( PHP_VERSION, CAFECORE_MIN_PHP, '<' ) ) {
	add_action(
		'admin_notices',
		static function () {
			echo '<div class="notice notice-error"><p>';
			echo esc_html(
				sprintf(
					/* translators: 1: required PHP version, 2: current PHP version. */
					__( 'CafePresso requires PHP %1$s or newer. This server runs PHP %2$s, so the plugin is inactive.', 'cafepresso' ),
					CAFECORE_MIN_PHP,
					PHP_VERSION
				)
			);
			echo '</p></div>';
		}
	);
	return;
}

require_once CAFECORE_DIR . 'includes/Autoloader.php';
CafePresso\CafeCore\Autoloader::register( CAFECORE_DIR . 'includes' );

register_activation_hook( __FILE__, array( 'CafePresso\\CafeCore\\Core\\Activator', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'CafePresso\\CafeCore\\Core\\Deactivator', 'deactivate' ) );

CafePresso\CafeCore\Core\Plugin::instance()->boot();
