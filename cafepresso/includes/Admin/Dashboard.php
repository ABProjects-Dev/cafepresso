<?php
/**
 * CafePresso dashboard screen.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\Admin;

use CafePresso\CafeCore\Core\Capabilities;
use CafePresso\CafeCore\Core\Requirements;
use CafePresso\CafeCore\Core\Schema;
use CafePresso\CafeCore\Core\Settings;
use CafePresso\CafeCore\Database\Tables;
use CafePresso\CafeCore\Helpers\View;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Shows business status, setup progress and quick links.
 *
 * Every number comes from a real query that is safe to run before the related
 * phase ships (the table may simply not exist yet, which is reported honestly).
 */
final class Dashboard {

	/**
	 * @return void
	 */
	public function register(): void {
		add_action( 'wp_dashboard_setup', array( $this, 'register_widget' ) );
	}

	/**
	 * Adds a dashboard widget for people who never open our menu.
	 *
	 * @return void
	 */
	public function register_widget(): void {
		if ( ! Capabilities::current_user_can( Capabilities::MANAGE_SETTINGS ) ) {
			return;
		}

		wp_add_dashboard_widget(
			'cafecore_summary',
			__( 'CafePresso', 'cafepresso' ),
			array( $this, 'render_widget' )
		);
	}

	/**
	 * @return void
	 */
	public function render_widget(): void {
		$stats = $this->stats();

		echo '<ul class="cafecore-widget-list">';
		printf(
			'<li>%s</li>',
			esc_html(
				sprintf(
					/* translators: %d: number of menu items. */
					__( 'Menu items: %d', 'cafepresso' ),
					(int) $stats['menu_items']
				)
			)
		);
		printf(
			'<li>%s</li>',
			esc_html(
				sprintf(
					/* translators: %s: availability of reservation data. */
					__( 'Reservations today: %s', 'cafepresso' ),
					$stats['reservations_available'] ? (string) $stats['reservations_today'] : __( 'not installed yet', 'cafepresso' )
				)
			)
		);

		// Notifications that nobody has dealt with yet: the number the owner
		// actually acts on, so it belongs above the fold.
		$cafecore_pending = count( \CafePresso\CafeCore\Notifications\Channels\AdminChannel::pending() );

		printf(
			'<li>%s</li>',
			esc_html(
				sprintf(
					/* translators: %d: number of pending notifications. */
					_n( '%d notification waiting', '%d notifications waiting', $cafecore_pending, 'cafepresso' ),
					$cafecore_pending
				)
			)
		);

		echo '</ul>';
		echo '<p><a class="button" href="' . esc_url( admin_url( 'admin.php?page=cafecore-dashboard' ) ) . '">' . esc_html__( 'Open dashboard', 'cafepresso' ) . '</a></p>';
	}

	/**
	 * Renders the dashboard screen.
	 *
	 * @return void
	 */
	public function render(): void {
		Admin::guard( Capabilities::MANAGE_SETTINGS );

		$stats = $this->stats();

		View::output(
			'admin/dashboard.php',
			array(
				'stats'        => $stats,
				'report'       => Requirements::report(),
				'completeness' => Schema::completeness(),
				'urls'         => array(
					'settings'     => admin_url( 'admin.php?page=cafecore-settings' ),
					'business'     => admin_url( 'admin.php?page=cafecore-business' ),
					'products'     => admin_url( 'edit.php?post_type=cp_menu_item' ),
					'categories'   => admin_url( 'edit-tags.php?taxonomy=cp_menu_category&post_type=cp_menu_item' ),
					'menu_page'    => get_permalink( (int) Settings::get( 'menu.page_id', 0 ) ),
				),
			)
		);
	}

	/**
	 * Real counts. Custom-table queries are guarded by a table-existence check so
	 * a half-migrated install shows "not installed yet" instead of a DB error.
	 *
	 * @return array<string,mixed>
	 */
	public function stats(): array {
		$menu_items = (int) wp_count_posts( 'cp_menu_item' )->publish;

		$category_count = wp_count_terms( array( 'taxonomy' => 'cp_menu_category', 'hide_empty' => false ) );

		$stats = array(
			'menu_items'            => $menu_items,
			'categories'            => is_wp_error( $category_count ) ? 0 : (int) $category_count,
			'reservations_available' => false,
			'reservations_today'    => 0,
			'pending_reservations'  => 0,
			'tables'                => 0,
			'qr_codes'              => 0,
			'orders_available'      => Requirements::has_woocommerce(),
			'new_orders'            => 0,
		);

		global $wpdb;

		if ( Tables::exists( Tables::RESERVATIONS ) ) {
			$table = Tables::name( Tables::RESERVATIONS );

			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$stats['reservations_available'] = true;

			// `reserved_for` is written in the site's local time (see
			// ReservationRepository), so "today" has to be the site's today, not
			// UTC's: around midnight the two differ by a whole day.
			$stats['reservations_today'] = (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(*) FROM {$table} WHERE DATE(reserved_for) = %s AND status NOT IN ('cancelled')",
					(string) wp_date( 'Y-m-d' )
				)
			);
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name only, no user input.
			$stats['pending_reservations'] = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE status = 'pending'" );
			// phpcs:enable
		}

		if ( Tables::exists( Tables::TABLES ) ) {
			$tables_table    = Tables::name( Tables::TABLES );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name only.
			$stats['tables'] = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tables_table} WHERE is_active = 1" );
		}

		if ( Tables::exists( Tables::QR_CODES ) ) {
			$qr_table         = Tables::name( Tables::QR_CODES );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name only.
			$stats['qr_codes'] = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$qr_table}" );
		}

		if ( Requirements::has_woocommerce() && function_exists( 'wc_get_orders' ) ) {
			// "New" means the plugin's own open statuses: a cafe order sits in
			// `wc-cp-received` / `wc-cp-preparing`, never in WooCommerce's
			// `pending` / `processing`, which would have counted zero forever.
			// `paginate` asks WooCommerce for the total instead of loading the
			// orders, so the counter costs one COUNT query.
			$orders = wc_get_orders(
				array(
					'limit'    => 1,
					'paginate' => true,
					'status'   => array( 'wc-cp-received', 'wc-cp-preparing' ),
				)
			);

			$stats['new_orders'] = is_object( $orders ) && isset( $orders->total ) ? (int) $orders->total : 0;
		}

		return $stats;
	}
}
