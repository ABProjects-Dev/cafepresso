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
	 * Whether integration errors are written to the PHP error log.
	 *
	 * The General → Debug mode setting is what turns this on for an owner whose
	 * site does not run with WP_DEBUG; a developer gets it from WP_DEBUG.
	 *
	 * @return bool
	 */
	public static function debug_enabled(): bool {
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			return true;
		}

		return Settings::is_enabled( 'general.debug_mode' );
	}

	/**
	 * Writes one line to the PHP error log, when the site asked for it.
	 *
	 * The errors this is for — a notification channel that throws, an order that
	 * a payment gateway breaks — are caught on purpose so that a booking still
	 * goes through. Without this the owner never learns they happened.
	 *
	 * Nothing written here carries a credential: {@see redact()} removes
	 * anything that looks like one from the error's own message and location.
	 *
	 * @param string          $message What happened.
	 * @param \Throwable|null $error   The error that caused it, if any.
	 * @return void
	 */
	public static function log( string $message, ?\Throwable $error = null ): void {
		if ( ! self::debug_enabled() ) {
			return;
		}

		$line = self::one_line( $message );

		if ( null !== $error ) {
			$line .= ' ' . get_class( $error ) . ': ' . self::redact( $error->getMessage() )
				. ' in ' . self::redact( $error->getFile() ) . ':' . (int) $error->getLine();
		}

		/**
		 * Filters a line about to be written to the error log. Return '' to drop
		 * it, or anything else to send diagnostics somewhere of your own.
		 *
		 * @param string $line The line, on one line.
		 */
		$line = (string) apply_filters( 'cafecore/diagnostics/log', $line );

		if ( '' === $line ) {
			return;
		}

		error_log( 'CafePresso: ' . $line ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
	}

	/**
	 * Removes anything that looks like a credential from a piece of text.
	 *
	 * An error message is written by code CafePresso does not control: an SMS
	 * gateway or an SMTP library can echo back the key it was given. The log is
	 * a file the owner is told is safe to share with support, so it is not.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function redact( string $text ): string {
		// "Bearer <token>" and "Basic <token>".
		$text = (string) preg_replace( '/\b(Bearer|Basic)\s+\S+/i', '$1 [redacted]', $text );

		// key=value, key: value and "key":"value" for anything that names a secret.
		$text = (string) preg_replace(
			'/\b(api[_-]?key|apikey|token|secret|password|passwd|pwd|authorization|auth[_-]?key)\b(\s*["\']?\s*[=:]\s*["\']?)(?!bearer\b|basic\b)([^\s"\',;]+)/i',
			'$1$2[redacted]',
			$text
		);

		// user:password@host inside a URL.
		return (string) preg_replace( '#(://)[^\s/:@]+:[^\s/@]+@#', '$1[redacted]@', $text );
	}

	/**
	 * Collapses a message to one line of bounded length.
	 *
	 * @param string $message Message.
	 * @return string
	 */
	private static function one_line( string $message ): string {
		$flat = trim( (string) preg_replace( '/\s+/', ' ', $message ) );

		return strlen( $flat ) > 1000 ? substr( $flat, 0, 997 ) . '...' : $flat;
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
