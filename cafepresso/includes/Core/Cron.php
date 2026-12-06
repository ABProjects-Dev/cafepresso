<?php
/**
 * WP-Cron schedule registry.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Declares the recurring jobs once, so activation, deactivation and the
 * scheduler all agree on the same hook names.
 */
final class Cron {

	const CLEANUP_LOGS = 'cafecore_cleanup_logs';
	const RETRY_NOTIFICATIONS = 'cafecore_notification_retry';
	const PURGE_SLOTS  = 'cafecore_purge_slot_cache';

	/**
	 * Hook => [recurrence, callback].
	 *
	 * @return array<string,array{0:string,1:callable}>
	 */
	public static function registry(): array {
		return array(
			self::CLEANUP_LOGS => array( 'daily', array( __CLASS__, 'cleanup_logs' ) ),
			// Grabbing the five-minute slot rather than a custom interval: a failed
			// confirmation is worth retrying within minutes, not within the hour,
			// and the schedule already exists for exactly this kind of job.
			self::RETRY_NOTIFICATIONS => array( 'cafecore_five_minutes', array( \CafePresso\CafeCore\Notifications\Retry::class, 'run' ) ),
			self::PURGE_SLOTS  => array( 'daily', array( __CLASS__, 'purge_slot_cache' ) ),
		);
	}

	/**
	 * @return string[]
	 */
	public static function events(): array {
		return array_keys( self::registry() );
	}

	/**
	 * Schedules every job that is not scheduled yet.
	 *
	 * @return void
	 */
	public static function schedule(): void {
		foreach ( self::registry() as $hook => $config ) {
			if ( ! wp_next_scheduled( $hook ) ) {
				wp_schedule_event( time() + HOUR_IN_SECONDS, $config[0], $hook );
			}
		}
	}

	/**
	 * Binds the callbacks to their hooks. Called on every request (cheap).
	 *
	 * @return void
	 */
	public static function register_hooks(): void {
		foreach ( self::registry() as $hook => $config ) {
			add_action( $hook, $config[1] );
		}

		add_filter(
			'cron_schedules',
			static function ( array $schedules ): array {
				if ( ! isset( $schedules['cafecore_five_minutes'] ) ) {
					$schedules['cafecore_five_minutes'] = array(
						'interval' => 5 * MINUTE_IN_SECONDS,
						'display'  => __( 'Every five minutes (CafePresso)', 'cafepresso' ),
					);
				}
				return $schedules;
			}
		);
	}

	/**
	 * Deletes notification log rows older than 90 days.
	 *
	 * @return void
	 */
	public static function cleanup_logs(): void {
		global $wpdb;

		$table  = \CafePresso\CafeCore\Database\Tables::name( \CafePresso\CafeCore\Database\Tables::NOTIFICATIONS_LOG );
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - ( 90 * DAY_IN_SECONDS ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE created_at < %s", $cutoff ) );
	}

	/**
	 * Drops the derived availability cache; it is rebuilt on demand.
	 *
	 * @return void
	 */
	public static function purge_slot_cache(): void {
		global $wpdb;

		$table = \CafePresso\CafeCore\Database\Tables::name( \CafePresso\CafeCore\Database\Tables::RESERVATION_SLOTS );

		// Table name only; no user input, so no prepare() is possible or needed.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( "DELETE FROM {$table} WHERE slot_date < CURDATE()" );
	}
}
