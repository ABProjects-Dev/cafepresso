<?php
/**
 * Table name registry.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\Database;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Single place that knows custom table names, so no module concatenates strings.
 */
final class Tables {

	const TABLES              = 'tables';
	const RESERVATIONS        = 'reservations';
	const QR_CODES            = 'qr_codes';
	const NOTIFICATIONS_LOG   = 'notifications_log';
	const SPECIAL_HOURS       = 'special_hours';
	const RESERVATION_SLOTS   = 'reservation_slots';

	/**
	 * Fully qualified table name.
	 *
	 * @param string $key One of the class constants.
	 * @return string
	 */
	public static function name( string $key ): string {
		global $wpdb;
		return $wpdb->prefix . 'cafecore_' . $key;
	}

	/**
	 * Declared table keys.
	 *
	 * @return string[]
	 */
	public static function keys(): array {
		return array(
			self::TABLES,
			self::RESERVATIONS,
			self::QR_CODES,
			self::NOTIFICATIONS_LOG,
			self::SPECIAL_HOURS,
			self::RESERVATION_SLOTS,
		);
	}

	/**
	 * Whether a custom table currently exists (used to keep the dashboard from
	 * shouting before the first migration ran).
	 *
	 * @param string $key Table key.
	 * @return bool
	 */
	public static function exists( string $key ): bool {
		global $wpdb;
		$name = self::name( $key );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $name ) );
		return $found === $name;
	}
}
