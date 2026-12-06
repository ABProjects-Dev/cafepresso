<?php
/**
 * PSR-4 compatible autoloader.
 *
 * The shipped plugin intentionally avoids a runtime Composer dependency: many
 * customers install through the WordPress admin and never touch a shell. If a
 * Composer autoloader happens to exist (development checkout), it wins, because
 * its class map is authoritative.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Maps CafePresso\CafeCore\Foo\Bar to {base}/Foo/Bar.php.
 */
final class Autoloader {

	const PREFIX = 'CafePresso\\CafeCore\\';

	/**
	 * Registers the autoloader once.
	 *
	 * @param string $base_dir Absolute path of the "includes" directory.
	 * @return bool True when registered, false when already registered.
	 */
	public static function register( string $base_dir ): bool {
		$loaded = self::$base_dirs;
		if ( isset( $loaded[ $base_dir ] ) ) {
			return false;
		}

		self::$base_dirs[ $base_dir ] = true;
		spl_autoload_register(
			static function ( string $class ) use ( $base_dir ) {
				if ( 0 !== strncmp( $class, self::PREFIX, strlen( self::PREFIX ) ) ) {
					return;
				}

				$relative = substr( $class, strlen( self::PREFIX ) );
				$path     = $base_dir . '/' . str_replace( '\\', '/', $relative ) . '.php';

				if ( is_readable( $path ) ) {
					require_once $path;
				}
			}
		);

		return true;
	}

	/**
	 * Resolves a class name to its file path without loading it. Used by the
	 * static audit tool and by tests.
	 *
	 * @param string $class    Fully qualified class name.
	 * @param string $base_dir Autoloader base directory.
	 * @return string|null Absolute path or null when outside the namespace.
	 */
	public static function path_for( string $class, string $base_dir ): ?string {
		if ( 0 !== strncmp( $class, self::PREFIX, strlen( self::PREFIX ) ) ) {
			return null;
		}

		$relative = substr( $class, strlen( self::PREFIX ) );
		return $base_dir . '/' . str_replace( '\\', '/', $relative ) . '.php';
	}

	/**
	 * Registered base directories (idempotency guard).
	 *
	 * @var array<string,bool>
	 */
	private static $base_dirs = array();
}
