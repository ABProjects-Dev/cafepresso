<?php
/**
 * Admin menu tree.
 *
 * @package CafePress\CafeCore
 */

declare(strict_types=1);

namespace CafePress\CafeCore\Admin;

use CafePress\CafeCore\Core\Capabilities;
use CafePress\CafeCore\Helpers\Input;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the "CafePress" top-level menu and its 14 sub-screens.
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
				'title'      => __( 'Dashboard', 'cafe-core' ),
				'callback'   => array( new Dashboard(), 'render' ),
				'capability' => Capabilities::MANAGE_SETTINGS,
			),
			array(
				'slug'       => 'business',
				'title'      => __( 'Business info', 'cafe-core' ),
				'callback'   => array( new SettingsPage( 'general', array( 'contact' ), false ), 'render' ),
				'capability' => Capabilities::MANAGE_SETTINGS,
			),
			array(
				'slug'       => 'menu',
				'title'      => __( 'Digital menu', 'cafe-core' ),
				'callback'   => array( new SettingsPage( 'menu' ), 'render' ),
				'capability' => Capabilities::MANAGE_MENU,
			),
			array(
				'slug'       => 'categories',
				'title'      => __( 'Categories', 'cafe-core' ),
				'callback'   => array( $this, 'render_taxonomy_redirect' ),
				'capability' => Capabilities::MANAGE_MENU,
			),
			array(
				'slug'       => 'products',
				'title'      => __( 'Menu products', 'cafe-core' ),
				'callback'   => array( $this, 'render_edit_redirect' ),
				'capability' => Capabilities::MANAGE_MENU,
			),
			array(
				'slug'       => 'options',
				'title'      => __( 'Add-ons & options', 'cafe-core' ),
				'callback'   => array( new OptionGroupsPage(), 'render' ),
				'capability' => Capabilities::MANAGE_MENU,
			),
			array(
				'slug'       => 'qr',
				'title'      => __( 'QR codes', 'cafe-core' ),
				'callback'   => array( new QrPage(), 'render' ),
				'capability' => Capabilities::MANAGE_MENU,
			),
			array(
				'slug'       => 'orders',
				'title'      => __( 'Orders', 'cafe-core' ),
				'callback'   => array( new OrdersPage(), 'render' ),
				'capability' => Capabilities::MANAGE_ORDERS,
			),
			array(
				'slug'       => 'reservations',
				'title'      => __( 'Reservations', 'cafe-core' ),
				'callback'   => array( new ReservationsPage(), 'render' ),
				'capability' => Capabilities::MANAGE_RESERVATIONS,
			),
			array(
				'slug'       => 'tables',
				'title'      => __( 'Tables', 'cafe-core' ),
				'callback'   => array( new TablesPage(), 'render' ),
				'capability' => Capabilities::MANAGE_TABLES,
			),
			array(
				'slug'       => 'hours',
				'title'      => __( 'Opening hours', 'cafe-core' ),
				'callback'   => array( new HoursPage(), 'render' ),
				'capability' => Capabilities::MANAGE_SETTINGS,
			),
			array(
				'slug'       => 'gallery',
				'title'      => __( 'Gallery', 'cafe-core' ),
				'callback'   => array( $this, 'render_planned' ),
				'capability' => Capabilities::MANAGE_MENU,
			),
			array(
				'slug'       => 'notifications',
				'title'      => __( 'Notifications', 'cafe-core' ),
				'callback'   => array( new NotificationsPage(), 'render' ),
				'capability' => Capabilities::MANAGE_SETTINGS,
			),
			array(
				'slug'       => 'demo',
				'title'      => __( 'Demo content', 'cafe-core' ),
				'callback'   => array( new DemoPage(), 'render' ),
				'capability' => Capabilities::MANAGE_MENU,
			),
			array(
				'slug'       => 'settings',
				'title'      => __( 'Settings', 'cafe-core' ),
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
			__( 'CafePress', 'cafe-core' ),
			__( 'CafePress', 'cafe-core' ),
			$capability,
			self::SLUG_PREFIX . 'dashboard',
			array( new Dashboard(), 'render' ),
			'dashicons-coffee',
			26
		);

		// The first sub-menu duplicates the parent on purpose so the label reads
		// "Dashboard" instead of "CafePress".
		add_submenu_page(
			self::SLUG_PREFIX . 'dashboard',
			__( 'Dashboard', 'cafe-core' ),
			__( 'Dashboard', 'cafe-core' ),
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
			__( 'Setup wizard', 'cafe-core' ),
			__( 'Setup wizard', 'cafe-core' ),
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
			esc_html__( 'Menu categories', 'cafe-core' ),
			esc_html__( 'Categories and products are edited with the native WordPress screens, so search, sorting, bulk editing and SEO plugins keep working.', 'cafe-core' ),
			esc_url( admin_url( 'edit-tags.php?taxonomy=cp_menu_category&post_type=cp_menu_item' ) ),
			esc_html__( 'Open categories', 'cafe-core' )
		);
	}

	/**
	 * @return void
	 */
	public function render_edit_redirect(): void {
		Admin::guard( Capabilities::MANAGE_MENU );

		printf(
			'<div class="wrap cafecore-admin"><h1>%s</h1><p>%s</p><p><a class="button button-primary" href="%s">%s</a></p></div>',
			esc_html__( 'Menu products', 'cafe-core' ),
			esc_html__( 'Products are managed with the native WordPress list table.', 'cafe-core' ),
			esc_url( admin_url( 'edit.php?post_type=cp_menu_item' ) ),
			esc_html__( 'Open products', 'cafe-core' )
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
			'orders'       => array( __( 'Orders', 'cafe-core' ), 'phase-4' ),
			'reservations' => array( __( 'Reservations', 'cafe-core' ), 'phase-5' ),
			'tables'       => array( __( 'Tables', 'cafe-core' ), 'phase-5' ),
		);

		$label = isset( $labels[ $slug ] ) ? $labels[ $slug ][0] : __( 'CafePress', 'cafe-core' );
		$phase = isset( $labels[ $slug ] ) ? $labels[ $slug ][1] : '';

		echo '<div class="wrap cafecore-admin">';
		echo '<h1>' . esc_html( $label ) . '</h1>';
		echo '<div class="notice notice-info"><p>';
		printf(
			/* translators: %s: phase identifier such as "phase-3". */
			esc_html__( 'This screen is scheduled for %s and is not implemented yet. The data layer for it is already part of the plugin so nothing needs to be migrated later.', 'cafe-core' ),
			esc_html( $phase )
		);
		echo '</p></div>';
		echo '</div>';
	}
}
