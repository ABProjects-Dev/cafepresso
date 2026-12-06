<?php
/**
 * Admin menu tree.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\Admin;

use CafePresso\CafeCore\Core\Capabilities;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the "CafePresso" top-level menu and its sub-screens.
 *
 * Every entry here renders a real screen: there is no placeholder panel, so the
 * menu never contains a link that leads to "not implemented yet".
 */
final class Menu {

	const SLUG_PREFIX = 'cafecore-';

	/**
	 * Sub-menu definitions.
	 *
	 * @return array<int,array{slug:string,title:string,callback:callable,capability:string}>
	 */
	public function items(): array {
		return array(
			array(
				'slug'       => 'dashboard',
				'title'      => __( 'Dashboard', 'cafepresso' ),
				'callback'   => array( new Dashboard(), 'render' ),
				'capability' => Capabilities::MANAGE_SETTINGS,
			),
			array(
				'slug'       => 'business',
				'title'      => __( 'Business info', 'cafepresso' ),
				'callback'   => array( new SettingsPage( 'general', array( 'contact' ), false ), 'render' ),
				'capability' => Capabilities::MANAGE_SETTINGS,
			),
			array(
				'slug'       => 'menu',
				'title'      => __( 'Digital menu', 'cafepresso' ),
				'callback'   => array( new SettingsPage( 'menu' ), 'render' ),
				'capability' => Capabilities::MANAGE_MENU,
			),
			array(
				'slug'       => 'categories',
				'title'      => __( 'Categories', 'cafepresso' ),
				'callback'   => array( $this, 'render_taxonomy_redirect' ),
				'capability' => Capabilities::MANAGE_MENU,
			),
			array(
				'slug'       => 'products',
				'title'      => __( 'Menu products', 'cafepresso' ),
				'callback'   => array( $this, 'render_edit_redirect' ),
				'capability' => Capabilities::MANAGE_MENU,
			),
			array(
				'slug'       => 'options',
				'title'      => __( 'Add-ons & options', 'cafepresso' ),
				'callback'   => array( new OptionGroupsPage(), 'render' ),
				'capability' => Capabilities::MANAGE_MENU,
			),
			array(
				'slug'       => 'qr',
				'title'      => __( 'QR codes', 'cafepresso' ),
				'callback'   => array( new QrPage(), 'render' ),
				'capability' => Capabilities::MANAGE_MENU,
			),
			array(
				'slug'       => 'orders',
				'title'      => __( 'Orders', 'cafepresso' ),
				'callback'   => array( new OrdersPage(), 'render' ),
				'capability' => Capabilities::MANAGE_ORDERS,
			),
			array(
				'slug'       => 'reservations',
				'title'      => __( 'Reservations', 'cafepresso' ),
				'callback'   => array( new ReservationsPage(), 'render' ),
				'capability' => Capabilities::MANAGE_RESERVATIONS,
			),
			array(
				'slug'       => 'tables',
				'title'      => __( 'Tables', 'cafepresso' ),
				'callback'   => array( new TablesPage(), 'render' ),
				'capability' => Capabilities::MANAGE_TABLES,
			),
			array(
				'slug'       => 'hours',
				'title'      => __( 'Opening hours', 'cafepresso' ),
				'callback'   => array( new HoursPage(), 'render' ),
				'capability' => Capabilities::MANAGE_SETTINGS,
			),
			array(
				'slug'       => 'notifications',
				'title'      => __( 'Notifications', 'cafepresso' ),
				'callback'   => array( new NotificationsPage(), 'render' ),
				'capability' => Capabilities::MANAGE_SETTINGS,
			),
			array(
				'slug'       => 'settings',
				'title'      => __( 'Settings', 'cafepresso' ),
				'callback'   => array( new SettingsPage(), 'render' ),
				'capability' => Capabilities::MANAGE_SETTINGS,
			),
		);
	}

	/**
	 * Registers the menu. Runs on admin_menu.
	 *
	 * @return void
	 */
	public function register(): void {
		$capability = Capabilities::MANAGE_SETTINGS;

		add_menu_page(
			__( 'CafePresso', 'cafepresso' ),
			__( 'CafePresso', 'cafepresso' ),
			$capability,
			self::SLUG_PREFIX . 'dashboard',
			array( new Dashboard(), 'render' ),
			'dashicons-coffee',
			26
		);

		// The first sub-menu duplicates the parent on purpose so the label reads
		// "Dashboard" instead of "CafePresso".
		add_submenu_page(
			self::SLUG_PREFIX . 'dashboard',
			__( 'Dashboard', 'cafepresso' ),
			__( 'Dashboard', 'cafepresso' ),
			$capability,
			self::SLUG_PREFIX . 'dashboard',
			array( new Dashboard(), 'render' )
		);

		foreach ( $this->items() as $item ) {
			if ( 'dashboard' === $item['slug'] ) {
				continue;
			}

			add_submenu_page(
				self::SLUG_PREFIX . 'dashboard',
				$item['title'],
				$item['title'],
				$item['capability'],
				self::SLUG_PREFIX . $item['slug'],
				$item['callback']
			);
		}
	}

	/**
	 * Categories and products are managed through the WordPress list tables so
	 * users get search, bulk actions and pagination for free.
	 *
	 * @return void
	 */
	public function render_taxonomy_redirect(): void {
		Admin::guard( Capabilities::MANAGE_MENU );

		printf(
			'<div class="wrap cafecore-admin"><h1>%s</h1><p>%s</p><p><a class="button button-primary" href="%s">%s</a></p></div>',
			esc_html__( 'Menu categories', 'cafepresso' ),
			esc_html__( 'Categories and products are edited with the native WordPress screens, so search, sorting, bulk editing and SEO plugins keep working.', 'cafepresso' ),
			esc_url( admin_url( 'edit-tags.php?taxonomy=cp_menu_category&post_type=cp_menu_item' ) ),
			esc_html__( 'Open categories', 'cafepresso' )
		);
	}

	/**
	 * @return void
	 */
	public function render_edit_redirect(): void {
		Admin::guard( Capabilities::MANAGE_MENU );

		printf(
			'<div class="wrap cafecore-admin"><h1>%s</h1><p>%s</p><p><a class="button button-primary" href="%s">%s</a></p></div>',
			esc_html__( 'Menu products', 'cafepresso' ),
			esc_html__( 'Products are managed with the native WordPress list table.', 'cafepresso' ),
			esc_url( admin_url( 'edit.php?post_type=cp_menu_item' ) ),
			esc_html__( 'Open products', 'cafepresso' )
		);
	}

}
