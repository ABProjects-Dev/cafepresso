<?php
/**
 * Capability definitions.
 *
 * Every admin screen checks one of these instead of "manage_options", so a shop
 * manager can be given reservations access without full site control.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Maps logical abilities to real WordPress capabilities.
 */
final class Capabilities {

	const MANAGE_SETTINGS     = 'cafecore_manage_settings';
	const MANAGE_MENU         = 'cafecore_manage_menu';
	const MANAGE_ORDERS       = 'cafecore_manage_orders';
	const MANAGE_RESERVATIONS = 'cafecore_manage_reservations';
	const MANAGE_TABLES       = 'cafecore_manage_tables';
	const MANAGE_REPORTS      = 'cafecore_manage_reports';

	/**
	 * All capabilities owned by the plugin.
	 *
	 * @return string[]
	 */
	public static function all(): array {
		return array(
			self::MANAGE_SETTINGS,
			self::MANAGE_MENU,
			self::MANAGE_ORDERS,
			self::MANAGE_RESERVATIONS,
			self::MANAGE_TABLES,
			self::MANAGE_REPORTS,
		);
	}

	/**
	 * Roles that receive the capabilities on activation.
	 *
	 * @return string[]
	 */
	public static function default_roles(): array {
		return (array) apply_filters( 'cafecore/capabilities/roles', array( 'administrator', 'shop_manager' ) );
	}

	/**
	 * Grants every capability to the default roles. Idempotent.
	 *
	 * @return void
	 */
	public static function install(): void {
		foreach ( self::default_roles() as $role_name ) {
			$role = get_role( $role_name );
			if ( ! $role ) {
				continue;
			}
			foreach ( self::all() as $cap ) {
				$role->add_cap( $cap );
			}
		}
	}

	/**
	 * Removes the capabilities from every role. Used on deactivation only when
	 * the site owner asked for a clean uninstall; normal deactivation keeps them
	 * so a temporary disable does not lock anyone out.
	 *
	 * @return void
	 */
	public static function remove(): void {
		foreach ( wp_roles()->roles as $role_name => $role_data ) { // phpcs:ignore WordPress.WP.GlobalVariablesOverride
			$role = get_role( $role_name );
			if ( ! $role ) {
				continue;
			}
			foreach ( self::all() as $cap ) {
				$role->remove_cap( $cap );
			}
		}
	}

	/**
	 * Checks a capability with a filter escape hatch for custom role plugins.
	 *
	 * @param string $capability Capability constant.
	 * @return bool
	 */
	public static function current_user_can( string $capability ): bool {
		$allowed = current_user_can( $capability );
		return (bool) apply_filters( 'cafecore/capabilities/allow', $allowed, $capability );
	}
}
