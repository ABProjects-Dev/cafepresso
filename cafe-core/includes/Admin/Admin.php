<?php
/**
 * Admin module.
 *
 * @package CafePress\CafeCore
 */

declare(strict_types=1);

namespace CafePress\CafeCore\Admin;

use CafePress\CafeCore\Core\Capabilities;
use CafePress\CafeCore\Core\Plugin;
use CafePress\CafeCore\Helpers\Input;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Wires the admin screens, assets and notices.
 */
final class Admin {

	/**
	 * Registers hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_menu', array( new Menu(), 'register' ) );
		add_action( 'admin_enqueue_scripts', array( new Assets(), 'enqueue' ) );
		add_action( 'admin_notices', array( Plugin::class, 'render_db_error_notice' ) );
		add_action( 'admin_head', array( $this, 'print_rtl_styles' ) );
		add_filter( 'plugin_action_links_' . CAFECORE_BASENAME, array( $this, 'action_links' ) );
		add_filter( 'admin_body_class', array( $this, 'body_class' ) );

		$settings_page = new SettingsPage();
		$settings_page->register();

		$dashboard = new Dashboard();
		$dashboard->register();

		$wizard = new Wizard();
		$wizard->register();
	}

	/**
	 * Bails out when the current request is not for an admin screen the user may
	 * see. Keeps every screen's render method free of permission checks.
	 *
	 * @param string $capability Capability constant.
	 * @return bool
	 */
	public static function guard( string $capability ): bool {
		if ( ! Capabilities::current_user_can( $capability ) ) {
			wp_die(
				esc_html__( 'You are not allowed to access this page.', 'cafe-core' ),
				esc_html__( 'Access denied', 'cafe-core' ),
				array( 'response' => 403 )
			);
		}

		return true;
	}

	/**
	 * Forces RTL on CafePress screens when the setting says so, even if the site
	 * language is English (a very common setup for Iranian shops).
	 *
	 * @return void
	 */
	public function print_rtl_styles(): void {
		if ( ! self::is_cafecore_screen() ) {
			return;
		}

		if ( ! is_rtl() ) {
			echo '<style id="cafecore-force-rtl">#wpcontent,#wpbody,#wpbody-content,.cafecore-admin{direction:rtl;text-align:right}.cafecore-admin .form-table th{text-align:right}</style>';
		}
	}

	/**
	 * Adds a marker class so our CSS is scoped.
	 *
	 * @param string $classes Existing classes.
	 * @return string
	 */
	public function body_class( string $classes ): string {
		if ( self::is_cafecore_screen() ) {
			$classes .= ' cafecore-admin';
		}

		return $classes;
	}

	/**
	 * Whether the current admin page belongs to the plugin.
	 *
	 * @return bool
	 */
	public static function is_cafecore_screen(): bool {
		if ( ! is_admin() ) {
			return false;
		}

		return 0 === strpos( Input::get_key( 'page' ), 'cafecore' );
	}

	/**
	 * Adds quick links on the Plugins screen.
	 *
	 * @param string[] $links Existing links.
	 * @return string[]
	 */
	public function action_links( array $links ): array {
		if ( ! Capabilities::current_user_can( Capabilities::MANAGE_SETTINGS ) ) {
			return $links;
		}

		$extra = array(
			'<a href="' . esc_url( admin_url( 'admin.php?page=cafecore-settings' ) ) . '">' . esc_html__( 'Settings', 'cafe-core' ) . '</a>',
			'<a href="' . esc_url( admin_url( 'admin.php?page=cafecore-dashboard' ) ) . '">' . esc_html__( 'Dashboard', 'cafe-core' ) . '</a>',
		);

		return array_merge( $extra, $links );
	}
}
