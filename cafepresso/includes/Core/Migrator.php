<?php
/**
 * Database migrations.
 *
 * Rules (see docs/database.md §6):
 *  - steps are append-only, a released step is never edited;
 *  - the stored cafecore_db_version decides which steps still have to run;
 *  - every step is idempotent so a crash halfway through is recoverable by
 *    running the migration again.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\Core;

use CafePresso\CafeCore\Database\Tables;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Creates and upgrades the custom tables.
 */
final class Migrator {

	const VERSION = '1.1.1';

	const DB_VERSION_OPTION = 'cafecore_db_version';

	/**
	 * Runs every pending step.
	 *
	 * @return string[] Versions that were applied during this call.
	 */
	public static function migrate(): array {
		$applied   = array();
		$installed = (string) get_option( self::DB_VERSION_OPTION, '0' );

		foreach ( self::steps() as $version => $callback ) {
			if ( version_compare( $installed, $version, '>=' ) ) {
				continue;
			}

			$callback();
			update_option( self::DB_VERSION_OPTION, $version, true );
			$applied[] = $version;
		}

		if ( $applied ) {
			self::store_last_error();
		}

		return $applied;
	}

	/**
	 * Whether the schema is behind the code.
	 *
	 * @return bool
	 */
	public static function needs_migration(): bool {
		return version_compare( (string) get_option( self::DB_VERSION_OPTION, '0' ), self::VERSION, '<' );
	}

	/**
	 * Ordered migration steps.
	 *
	 * @return array<string,callable>
	 */
	private static function steps(): array {
		return array(
			'1.0.0' => array( __CLASS__, 'step_1_0_0' ),
			'1.1.0' => array( __CLASS__, 'step_1_1_0' ),
			'1.1.1' => array( __CLASS__, 'step_1_1_1' ),
		);
	}

	/**
	 * Version 1.0.0 – initial schema.
	 *
	 * @return void
	 */
	public static function step_1_0_0(): void {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset   = $wpdb->get_charset_collate();
		$tables    = Tables::name( Tables::TABLES );
		$reserv    = Tables::name( Tables::RESERVATIONS );
		$qr        = Tables::name( Tables::QR_CODES );
		$log       = Tables::name( Tables::NOTIFICATIONS_LOG );
		$hours     = Tables::name( Tables::SPECIAL_HOURS );
		$slots     = Tables::name( Tables::RESERVATION_SLOTS );

		$sql = array();

		$sql[] = "CREATE TABLE {$tables} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			name varchar(120) NOT NULL,
			code varchar(32) NOT NULL,
			capacity smallint(5) unsigned NOT NULL DEFAULT 2,
			zone varchar(60) DEFAULT NULL,
			sort_order int(11) NOT NULL DEFAULT 0,
			is_active tinyint(1) NOT NULL DEFAULT 1,
			created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			updated_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			PRIMARY KEY  (id),
			UNIQUE KEY code (code),
			KEY active_order (is_active,sort_order)
		) {$charset};";

		$sql[] = "CREATE TABLE {$reserv} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			customer_name varchar(120) NOT NULL,
			customer_phone varchar(32) NOT NULL,
			customer_email varchar(190) DEFAULT NULL,
			party_size smallint(5) unsigned NOT NULL DEFAULT 2,
			reserved_for datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			slot_minute smallint(5) unsigned NOT NULL DEFAULT 0,
			table_id bigint(20) unsigned DEFAULT NULL,
			status varchar(20) NOT NULL DEFAULT 'pending',
			notes text,
			source varchar(20) NOT NULL DEFAULT 'web',
			token char(32) NOT NULL DEFAULT '',
			created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			updated_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			PRIMARY KEY  (id),
			UNIQUE KEY slot_table (reserved_for,table_id),
			KEY slot_minute (slot_minute),
			KEY status_date (status,reserved_for),
			KEY phone (customer_phone),
			KEY token (token)
		) {$charset};";

		$sql[] = "CREATE TABLE {$qr} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			label varchar(120) NOT NULL DEFAULT '',
			token char(16) NOT NULL DEFAULT '',
			target_type varchar(16) NOT NULL DEFAULT 'menu',
			target_ref varchar(190) NOT NULL DEFAULT '',
			downloads int(10) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			updated_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			PRIMARY KEY  (id),
			UNIQUE KEY token (token),
			KEY target_type (target_type)
		) {$charset};";

		$sql[] = "CREATE TABLE {$log} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			event varchar(40) NOT NULL DEFAULT '',
			channel varchar(20) NOT NULL DEFAULT '',
			recipient varchar(190) NOT NULL DEFAULT '',
			status varchar(12) NOT NULL DEFAULT 'queued',
			attempts tinyint(3) unsigned NOT NULL DEFAULT 0,
			last_error text,
			payload_hash char(40) NOT NULL DEFAULT '',
			created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			updated_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			PRIMARY KEY  (id),
			KEY event_created (event,created_at),
			KEY status (status)
		) {$charset};";

		$sql[] = "CREATE TABLE {$hours} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			date date NOT NULL DEFAULT '0000-00-00',
			is_closed tinyint(1) NOT NULL DEFAULT 0,
			open_time time DEFAULT NULL,
			close_time time DEFAULT NULL,
			note varchar(190) NOT NULL DEFAULT '',
			created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			updated_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			PRIMARY KEY  (id),
			UNIQUE KEY date (date)
		) {$charset};";

		$sql[] = "CREATE TABLE {$slots} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			slot_date date NOT NULL DEFAULT '0000-00-00',
			slot_minute smallint(5) unsigned NOT NULL DEFAULT 0,
			capacity_total smallint(5) unsigned NOT NULL DEFAULT 0,
			capacity_used smallint(5) unsigned NOT NULL DEFAULT 0,
			updated_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			PRIMARY KEY  (id),
			UNIQUE KEY slot (slot_date,slot_minute)
		) {$charset};";

		foreach ( $sql as $statement ) {
			dbDelta( $statement );
		}
	}

	/**
	 * Version 1.1.0 – QR codes count scans.
	 *
	 * `downloads` has always counted the owner fetching a PNG or SVG, which is
	 * not what a printed code is for: the number that matters is how often a
	 * guest scans it. The column is added to the existing table; dbDelta leaves
	 * it alone when it is already there, so the step is safe to run twice.
	 *
	 * @return void
	 */
	public static function step_1_1_0(): void {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset = $wpdb->get_charset_collate();
		$qr      = Tables::name( Tables::QR_CODES );

		dbDelta(
			"CREATE TABLE {$qr} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			label varchar(120) NOT NULL DEFAULT '',
			token char(16) NOT NULL DEFAULT '',
			target_type varchar(16) NOT NULL DEFAULT 'menu',
			target_ref varchar(190) NOT NULL DEFAULT '',
			downloads int(10) unsigned NOT NULL DEFAULT 0,
			scans int(10) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			updated_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			PRIMARY KEY  (id),
			UNIQUE KEY token (token),
			KEY target_type (target_type)
		) {$charset};"
		);
	}

	/**
	 * Version 1.1.1 – a cancelled booking lets go of its table.
	 *
	 * The unique key on (reserved_for, table_id) does not know what a status is:
	 * a cancelled row kept the table locked for its time, so the next guest to
	 * pick that table was told it "was just taken". Cancelling now releases the
	 * table (see ReservationRepository::set_status()); this releases the rows
	 * that were cancelled before that. Running it again changes nothing.
	 *
	 * @return void
	 */
	public static function step_1_1_1(): void {
		global $wpdb;

		$reserv = Tables::name( Tables::RESERVATIONS );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
		$wpdb->query( "UPDATE {$reserv} SET table_id = NULL WHERE status = 'cancelled' AND table_id IS NOT NULL" );
	}

	/**
	 * Keeps the last DB error visible instead of failing silently.
	 *
	 * @return void
	 */
	private static function store_last_error(): void {
		global $wpdb;

		if ( ! empty( $wpdb->last_error ) ) {
			update_option( 'cafecore_db_error', wp_strip_all_tags( $wpdb->last_error ), false );
			return;
		}

		delete_option( 'cafecore_db_error' );
	}
}
