<?php
/**
 * Uninstall routine.
 *
 * Default behaviour: KEEP all data. Deleting a plugin should never silently
 * destroy a shop's menu, reservations and settings.
 *
 * Data is only removed when the site owner explicitly enabled
 *   Settings → Advanced → "Delete all data on uninstall"
 * or a host/agency forced it with the filter below.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Removes transient/cron leftovers that are safe to drop in every case.
 *
 * @return void
 */
function cafecore_uninstall_cleanup_bookkeeping(): void {
	foreach ( array( 'cafecore_flush_rewrite', 'cafecore_notification_retry', 'cafecore_notification_test', 'cafecore_wizard_completed', 'cafecore_demo_report' ) as $option ) {
		delete_option( $option );
		delete_transient( $option );
	}

	// Every cron hook the plugin schedules. A hook left scheduled after uninstall
	// is a fatal callback waiting for the next request.
	foreach ( array( 'cafecore_cleanup_logs', 'cafecore_purge_slot_cache', 'cafecore_notification_retry' ) as $hook ) {
		$timestamp = wp_next_scheduled( $hook );
		while ( false !== $timestamp ) {
			wp_unschedule_event( $timestamp, $hook );
			$timestamp = wp_next_scheduled( $hook );
		}
	}
}

/**
 * Deletes every piece of data the plugin owns. Irreversible.
 *
 * @return void
 */
function cafecore_uninstall_delete_data(): void {
	global $wpdb;

	// 1) Posts and their meta. Only post types the plugin still registers: an
	// entry for a type that never existed would be a query per uninstall for
	// nothing.
	$post_types = array( 'cp_menu_item', 'cp_option_group' );

	foreach ( $post_types as $post_type ) {
		$ids = get_posts(
			array(
				'post_type'        => $post_type,
				'post_status'      => 'any',
				'numberposts'      => -1,
				'fields'           => 'ids',
				'suppress_filters' => true,
			)
		);

		foreach ( (array) $ids as $post_id ) {
			wp_delete_post( (int) $post_id, true );
		}
	}

	// 2) Taxonomy terms.
	foreach ( array( 'cp_menu_category', 'cp_menu_tag' ) as $taxonomy ) {
		if ( ! taxonomy_exists( $taxonomy ) ) {
			continue;
		}

		$terms = get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'hide_empty' => false,
				'fields'     => 'ids',
			)
		);

		if ( is_wp_error( $terms ) ) {
			continue;
		}

		foreach ( $terms as $term_id ) {
			wp_delete_term( (int) $term_id, $taxonomy );
		}
	}

	// 3) Custom tables.
	$tables = array(
		'tables',
		'reservations',
		'qr_codes',
		'notifications_log',
		'special_hours',
		'reservation_slots',
	);

	foreach ( $tables as $suffix ) {
		$table = $wpdb->prefix . 'cafecore_' . $suffix;
		// Table names cannot be prepared; $suffix comes from a hard-coded list above.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( "DROP TABLE IF EXISTS {$table}" );
	}

	// 4) Options.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
			$wpdb->esc_like( 'cafecore_' ) . '%',
			$wpdb->esc_like( '_transient_cafecore_' ) . '%'
		)
	);

	// 5) Capabilities.
	foreach ( wp_roles()->roles as $role_name => $role_data ) {
		$role = get_role( $role_name );
		if ( ! $role ) {
			continue;
		}

		foreach ( array( 'cafecore_manage_settings', 'cafecore_manage_menu', 'cafecore_manage_orders', 'cafecore_manage_reservations', 'cafecore_manage_tables', 'cafecore_manage_reports' ) as $cap ) {
			$role->remove_cap( $cap );
		}
	}
}

cafecore_uninstall_cleanup_bookkeeping();

$cafecore_settings = get_option( 'cafecore_settings', array() );
$cafecore_opt_in   = is_array( $cafecore_settings )
	&& isset( $cafecore_settings['general']['delete_data_on_uninstall'] )
	&& true === (bool) $cafecore_settings['general']['delete_data_on_uninstall'];

/**
 * Filters whether uninstall may destroy data. Hosts can force-keep data by
 * returning false here.
 *
 * @param bool $opt_in Value of the "delete on uninstall" setting.
 */
$cafecore_should_delete = (bool) apply_filters( 'cafecore/uninstall/should_delete_data', $cafecore_opt_in );

if ( $cafecore_should_delete ) {
	cafecore_uninstall_delete_data();
}

unset( $cafecore_settings, $cafecore_opt_in, $cafecore_should_delete );
