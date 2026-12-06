<?php
/**
 * Environment requirements.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Answers "is this install able to run?" without side effects.
 */
final class Requirements {

	/**
	 * Reasons why the plugin cannot work. Empty array means all good.
	 *
	 * @return string[] Human readable, already translated reasons.
	 */
	public static function problems(): array {
		$problems = array();

		if ( version_compare( PHP_VERSION, CAFECORE_MIN_PHP, '<' ) ) {
			$problems[] = sprintf(
				/* translators: 1: required version, 2: current version. */
				__( 'PHP %1$s or newer is required (current: %2$s).', 'cafepresso' ),
				CAFECORE_MIN_PHP,
				PHP_VERSION
			);
		}

		global $wp_version;
		if ( isset( $wp_version ) && version_compare( (string) $wp_version, CAFECORE_MIN_WP, '<' ) ) {
			$problems[] = sprintf(
				/* translators: 1: required version, 2: current version. */
				__( 'WordPress %1$s or newer is required (current: %2$s).', 'cafepresso' ),
				CAFECORE_MIN_WP,
				$wp_version
			);
		}

		if ( ! self::has_mbstring() ) {
			$problems[] = __( 'The PHP mbstring extension is required.', 'cafepresso' );
		}

		if ( ! self::has_woocommerce() ) {
			$problems[] = __( 'WooCommerce must be installed and active to use CafePresso.', 'cafepresso' );
		}

		return $problems;
	}

	/**
	 * @return bool
	 */
	public static function is_satisfied(): bool {
		return empty( self::problems() );
	}

	/**
	 * @return bool
	 */
	public static function has_mbstring(): bool {
		return function_exists( 'mb_strlen' ) && function_exists( 'mb_substr' );
	}

	/**
	 * True when WooCommerce is active and loaded.
	 *
	 * @return bool
	 */
	public static function has_woocommerce(): bool {
		if ( class_exists( 'WooCommerce' ) || defined( 'WC_VERSION' ) ) {
			return true;
		}

		// CafePresso loads before WooCommerce on many sites. Its active-plugin
		// record is authoritative during plugin bootstrap, before WC classes exist.
		$active = (array) get_option( 'active_plugins', array() );
		$slug   = 'woocommerce/woocommerce.php';
		$loaded = in_array( $slug, $active, true );

		if ( function_exists( 'get_site_option' ) ) {
			$network_active = (array) get_site_option( 'active_sitewide_plugins', array() );
			$loaded         = $loaded || isset( $network_active[ $slug ] );
		}

		if ( ! $loaded ) {
			return false;
		}

		return ! defined( 'WP_PLUGIN_DIR' ) || file_exists( WP_PLUGIN_DIR . '/' . $slug );
	}

	/**
	 * True when Elementor is active and loaded.
	 *
	 * @return bool
	 */
	public static function has_elementor(): bool {
		return did_action( 'elementor/loaded' ) > 0 || defined( 'ELEMENTOR_VERSION' );
	}

	/**
	 * Report row for the admin dashboard.
	 *
	 * @return array<int,array{label:string,value:string,ok:bool}>
	 */
	public static function report(): array {
		global $wp_version;

		$db_version = (string) get_option( 'cafecore_db_version', '0' );

		return array(
			array(
				'label' => __( 'PHP version', 'cafepresso' ),
				/* translators: %s: PHP version. */
				'value' => sprintf( __( '%s', 'cafepresso' ), PHP_VERSION ),
				'ok'    => version_compare( PHP_VERSION, CAFECORE_MIN_PHP, '>=' ),
			),
			array(
				'label' => __( 'WordPress version', 'cafepresso' ),
				'value' => (string) $wp_version,
				'ok'    => version_compare( (string) $wp_version, CAFECORE_MIN_WP, '>=' ),
			),
			array(
				'label' => __( 'CafePresso database version', 'cafepresso' ),
				'value' => $db_version,
				'ok'    => version_compare( $db_version, Migrator::VERSION, '>=' ),
			),
			array(
				'label' => __( 'WooCommerce', 'cafepresso' ),
				'value' => self::has_woocommerce() ? __( 'Active', 'cafepresso' ) : __( 'Not active (required)', 'cafepresso' ),
				'ok'    => self::has_woocommerce(),
			),
			array(
				'label' => __( 'Elementor', 'cafepresso' ),
				'value' => self::has_elementor() ? __( 'Active', 'cafepresso' ) : __( 'Not active (optional)', 'cafepresso' ),
				'ok'    => true,
			),
			array(
				'label' => __( 'Timezone', 'cafepresso' ),
				'value' => wp_timezone_string(),
				'ok'    => '' !== wp_timezone_string(),
			),
		);
	}
}
