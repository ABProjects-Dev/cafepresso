<?php
/**
 * Admin menu tree.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\Admin;

use CafePresso\CafeCore\Core\Capabilities;
use CafePresso\CafeCore\Helpers\Input;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the "CafePresso" top-level menu and its 14 sub-screens.
 *
 * Screens that belong to a later phase are registered but render a "planned"
 * panel, so the menu never contains a link that 404s. Their callbacks are
 * replaced as the phases ship.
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
				'slug'       => 'gallery',
				'title'      => __( 'Gallery', 'cafepresso' ),
				'callback'   => array( $this, 'render_planned' ),
				'capability' => Capabilities::MANAGE_MENU,
			),
			array(
				'slug'       => 'notifications',
				'title'      => __( 'Notifications', 'cafepresso' ),
				'callback'   => array( new NotificationsPage(), 'render' ),
				'capability' => Capabilities::MANAGE_SETTINGS,
			),
			array(
				'slug'       => 'demo',
				'title'      => __( 'Demo content', 'cafepresso' ),
				'callback'   => array( new DemoPage(), 'render' ),
				'capability' => Capabilities::MANAGE_MENU,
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

			$callback = $item['callback'];

			// Planned screens are rendered by one method that must not escalate the
			// capability of the item it stands in for (a reservations manager must
			// not be denied because the placeholder asked for settings access).
			if ( is_array( $callback ) && isset( $callback[0], $callback[1] ) && $this === $callback[0] && 'render_planned' === $callback[1] ) {
				$callback = function () use ( $item ): void {
					$this->render_planned( $item['capability'] );
				};
			}

			add_submenu_page(
				self::SLUG_PREFIX . 'dashboard',
				$item['title'],
				$item['title'],
				$item['capability'],
				self::SLUG_PREFIX . $item['slug'],
				$callback
			);
		}

		add_submenu_page(
			self::SLUG_PREFIX . 'dashboard',
			__( 'Setup wizard', 'cafepresso' ),
			__( 'Setup wizard', 'cafepresso' ),
			$capability,
			self::SLUG_PREFIX . 'wizard',
			array( new Wizard(), 'render' )
		);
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

	/**
	 * Placeholder panel for screens that ship in a later phase. It states exactly
	 * what is missing instead of pretending to work.
	 *
	 * @return void
	 */
	public function render_planned( string $capability = Capabilities::MANAGE_SETTINGS ): void {
		Admin::guard( $capability );

		$slug = str_replace( self::SLUG_PREFIX, '', Input::get_key( 'page' ) );

		// Everything that has shipped is removed from this list as it lands, so a
		// reachable "scheduled for phase-3" screen cannot lie about the build.
		$labels = array(
			'orders'       => array( __( 'Orders', 'cafepresso' ), 'phase-4' ),
			'reservations' => array( __( 'Reservations', 'cafepresso' ), 'phase-5' ),
			'tables'       => array( __( 'Tables', 'cafepresso' ), 'phase-5' ),
		);

		$label = isset( $labels[ $slug ] ) ? $labels[ $slug ][0] : __( 'CafePresso', 'cafepresso' );
		$phase = isset( $labels[ $slug ] ) ? $labels[ $slug ][1] : '';

		echo '<div class="wrap cafecore-admin">';
		echo '<h1>' . esc_html( $label ) . '</h1>';
		echo '<div class="notice notice-info"><p>';
		printf(
			/* translators: %s: phase identifier such as "phase-3". */
			esc_html__( 'This screen is scheduled for %s and is not implemented yet. The data layer for it is already part of the plugin so nothing needs to be migrated later.', 'cafepresso' ),
			esc_html( $phase )
		);
		echo '</p></div>';
		echo '</div>';
	}
}
