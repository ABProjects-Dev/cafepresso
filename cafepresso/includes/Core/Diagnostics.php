<?php
/**
 * Boot diagnostics.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Records the failures that would otherwise be invisible.
 *
 * A module that cannot be resolved is skipped by {@see Plugin::boot_modules()}
 * so that one broken area never takes the whole site down. That is the right
 * trade, but it used to be *silent*: in Phase 7 two module names resolved to
 * classes that did not exist, the admin screens and every front-end shortcode
 * were never registered, and the unit suite still passed because it had already
 * instantiated those classes by hand. Nothing was written anywhere, so the only
 * way to find it was to load a real site and read the HTML.
 *
 * This class makes such a skip loud: a filtered list for support, an admin
 * notice for the owner, a debug-log line for the developer, and — through
 * {@see problems()} — something a test and the smoke harness can assert on.
 */
final class Diagnostics {

	/**
	 * Option holding the module names that failed to resolve on this request.
	 *
	 * Written without autoload: it is read by one admin screen and by nothing on
	 * a normal page load.
	 */
	const OPTION = 'cafecore_boot_problems';

	/**
	 * Module names skipped during boot, for the current request.
	 *
	 * @var string[]
	 */
	private static $skipped = array();

	/**
	 * Notes a module that could not be instantiated.
	 *
	 * @param string $module Class name the module list asked for.
	 * @return void
	 */
	public static function missing_module( string $module ): void {
		$module = trim( $module );

		if ( '' === $module || in_array( $module, self::$skipped, true ) ) {
			return;
		}

		self::$skipped[] = $module;

		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			error_log( 'CafePresso: module "' . $module . '" does not exist and was not loaded. This disables its whole feature area.' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		}

		$stored = (array) get_option( self::OPTION, array() );
		$stored[ $module ] = gmdate( 'Y-m-d H:i:s' );

		update_option( self::OPTION, $stored, false );

		/**
		 * Filters the modules reported as missing.
		 *
		 * @param string[] $skipped Class names skipped during boot.
		 */
		apply_filters( 'cafecore/boot/missing_modules', self::$skipped );
	}

	/**
	 * Modules skipped on this request.
	 *
	 * @return string[]
	 */
	public static function skipped(): array {
		return self::$skipped;
	}

	/**
	 * Every stored problem, module => first-seen UTC timestamp.
	 *
	 * @return array<string,string>
	 */
	public static function problems(): array {
		return (array) get_option( self::OPTION, array() );
	}

	/**
	 * True when this install is missing a module.
	 *
	 * @return bool
	 */
	public static function has_problems(): bool {
		return array() !== self::problems();
	}

	/**
	 * Clears the record, for a clean test and for the owner after a fix.
	 *
	 * @return void
	 */
	public static function clear(): void {
		self::$skipped = array();

		delete_option( self::OPTION );
	}

	/**
	 * One sentence naming the missing modules, or '' when there are none.
	 *
	 * @return string
	 */
	public static function summary(): string {
		$modules = array_keys( self::problems() );

		if ( ! $modules ) {
			return '';
		}

		return sprintf(
			/* translators: %s: comma separated class names. */
			__( 'CafePresso could not load part of itself, so a feature is missing: %s. Reinstall the plugin; if it persists, the list of missing classes in the admin notice is what support needs.', 'cafepresso' ),
			implode( ', ', $modules )
		);
	}
}
